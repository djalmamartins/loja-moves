<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Nota fiscal do pedido. A loja não emite: registra a que o lojista fez no emissor dele ou recebe a do ERP conectado. */
final class Invoices
{
    private const MAX_BYTES = 3145728;
    public const TYPES = ['pdf' => 'application/pdf', 'xml' => 'application/xml'];

    /** A nota com os tipos de arquivo guardados, sem o conteúdo deles. */
    public static function find(int $orderId): ?object
    {
        $invoice = Db::one('SELECT * FROM shop_invoices WHERE order_id=:o', ['o' => $orderId]);
        if ($invoice) {
            $invoice->files = array_column(Db::all('SELECT kind FROM shop_invoice_files WHERE order_id=:o ORDER BY kind', ['o' => $orderId]), 'kind');
        }
        return $invoice;
    }

    /**
     * Registro feito por uma pessoa. Com a chave ou o XML, número e série saem de lá.
     *
     * @param array<string,string> $files conteúdo por tipo, pdf ou xml
     */
    public static function save(int $orderId, string $number, string $key, array $files, int $userId): void
    {
        $order = Orders::find($orderId);
        if (!$order || !in_array($order->status, ['paid', 'processing', 'shipped', 'delivered'], true)) {
            throw new ShopException('A nota fiscal entra depois do pagamento confirmado.');
        }
        foreach ($files as $kind => $content) {
            if (!isset(self::TYPES[$kind]) || strlen($content) > self::MAX_BYTES) {
                throw new ShopException('Cada arquivo da nota pode ter até 3 MB.');
            }
        }
        if (isset($files['pdf']) && !str_starts_with($files['pdf'], '%PDF-')) {
            throw new ShopException('O arquivo do DANFE precisa ser um PDF.');
        }
        $key = self::cleanKey($key);
        if (isset($files['xml'])) {
            if (!preg_match('~<infNFe[^>]*\bId=["\']NFe([0-9A-Z]{44})["\']~', $files['xml'], $match)) {
                throw new ShopException('Este XML não é de uma nota fiscal de produto (NF-e).');
            }
            if ($key !== null && $key !== $match[1]) {
                throw new ShopException('A chave digitada é diferente da chave do XML.');
            }
            $key = $match[1];
        }
        if ($key !== null && !self::validKey($key)) {
            throw new ShopException('A chave da nota fiscal tem 44 posições. Confira se copiou inteira.');
        }
        $number = $key !== null ? self::numberFrom($key) : (ltrim(preg_replace('/\D/', '', $number), '0') ?: null);
        $current = self::find($orderId);
        if ($number === null && !$files) {
            throw new ShopException('Informe o número, a chave ou o arquivo da nota.');
        }
        Db::transaction(static function () use ($orderId, $number, $key, $files, $current): void {
            // Outra nota no lugar: os arquivos da anterior não podem ficar junto dela.
            if ($current && ($key !== null ? $current->access_key !== $key : $current->number !== $number)) {
                Db::run('DELETE FROM shop_invoices WHERE order_id=:o', ['o' => $orderId]);
                $current = null;
            }
            self::write($orderId, ['source' => $current->source ?? 'manual', 'number' => $number, 'series' => $key !== null ? self::seriesFrom($key) : null, 'access_key' => $key, 'url' => $current->url ?? null]);
            foreach ($files as $kind => $content) {
                Db::run('INSERT INTO shop_invoice_files (order_id, kind, content) VALUES (:o, :k, :c) ON DUPLICATE KEY UPDATE content=VALUES(content)', ['o' => $orderId, 'k' => $kind, 'c' => $content]);
            }
        });
        Orders::event($orderId, 'invoice', $number ? "Nota fiscal {$number} registrada." : 'Arquivo da nota fiscal guardado.', $userId, false);
    }

    /** Nota autorizada no ERP. Repetir com a mesma chave não faz nada. */
    public static function receive(int $orderId, string $source, string $number, string $key, ?string $url): void
    {
        $key = self::cleanKey($key);
        $current = self::find($orderId);
        if ($current && $key !== null && $current->access_key === $key && $current->source === $source) {
            return;
        }
        Db::transaction(static function () use ($orderId, $source, $number, $key, $url): void {
            Db::run('DELETE FROM shop_invoices WHERE order_id=:o', ['o' => $orderId]);
            self::write($orderId, [
                'source' => $source, 'number' => ltrim($number, '0') ?: null, 'series' => $key !== null && self::validKey($key) ? self::seriesFrom($key) : null, 'access_key' => $key,
                'url' => $url !== null && preg_match('~^https://[^\s"<>]{1,480}$~', $url) ? $url : null,
            ]);
        });
        Orders::event($orderId, 'invoice', 'Nota fiscal ' . ltrim($number, '0') . ' emitida.', null, false);
    }

    public static function remove(int $orderId, ?int $userId, string $message = 'Nota fiscal retirada do pedido.'): void
    {
        if (Db::run('DELETE FROM shop_invoices WHERE order_id=:o', ['o' => $orderId])->rowCount()) {
            Orders::event($orderId, 'invoice', $message, $userId, false);
        }
    }

    /** Entrega o arquivo para baixar. False quando ele não existe. */
    public static function send(object $order, string $kind): bool
    {
        $content = isset(self::TYPES[$kind]) ? Db::value('SELECT content FROM shop_invoice_files WHERE order_id=:o AND kind=:k', ['o' => $order->id, 'k' => $kind]) : null;
        if ($content === null) {
            return false;
        }
        header('Content-Type: ' . self::TYPES[$kind]);
        // Sempre como anexo: um arquivo enviado nunca abre como página no endereço da loja.
        header('Content-Disposition: attachment; filename="nota-' . preg_replace('/[^A-Za-z0-9]/', '', (string)$order->number) . '.' . $kind . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $content;
        return true;
    }

    /** Tira os espaços e pontos que vêm junto na cópia. O CNPJ dentro da chave pode ter letras. */
    public static function cleanKey(?string $key): ?string
    {
        return preg_replace('/[^0-9A-Z]/', '', mb_strtoupper((string)$key)) ?: null;
    }

    public static function validKey(string $key): bool
    {
        if (!preg_match('/^\d{6}[0-9A-Z]{12}\d{26}$/', $key)) {
            return false;
        }
        $sum = 0;
        for ($i = 42, $weight = 2; $i >= 0; $i--, $weight = $weight === 9 ? 2 : $weight + 1) {
            $sum += (ord($key[$i]) - 48) * $weight;
        }
        $digit = 11 - $sum % 11;
        return (int)$key[43] === ($digit > 9 ? 0 : $digit);
    }

    private static function numberFrom(string $key): string
    {
        return ltrim(substr($key, 25, 9), '0');
    }

    private static function seriesFrom(string $key): string
    {
        return ltrim(substr($key, 22, 3), '0') ?: '0';
    }

    private static function write(int $orderId, array $row): void
    {
        Db::run(
            'INSERT INTO shop_invoices (order_id, source, number, series, access_key, url) VALUES (:order_id, :source, :number, :series, :access_key, :url)
             ON DUPLICATE KEY UPDATE source=VALUES(source), number=VALUES(number), series=VALUES(series), access_key=VALUES(access_key), url=VALUES(url)',
            ['order_id' => $orderId] + $row
        );
    }
}
