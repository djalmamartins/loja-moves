<?php

declare(strict_types=1);

namespace Source\Services\Shop\Erp;

use Source\Services\Shop\Http;
use Source\Services\Shop\Money;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/**
 * Bling, API v3, com aplicativo privado criado pelo próprio lojista na conta dele.
 *
 * Contrato conferido na referência oficial em developer.bling.com.br em 31/12/2026.
 */
final class Bling implements Erp
{
    private const API = 'https://api.bling.com.br/Api/v3';
    private const LOGIN = 'https://www.bling.com.br/Api/v3/oauth/authorize';
    /** Situações que toda conta do Bling traz de fábrica. */
    private const CANCELLED = 12;
    private const DRAFTING = 21;
    private const PAYMENT_TYPES = ['pix' => 17, 'boleto' => 15, 'credit' => 3];

    /** O Bling aceita três chamadas por segundo. Os testes zeram a pausa. */
    public static float $interval = 0.35;
    private static float $last = 0.0;

    public function connected(): bool
    {
        return !empty(Secrets::get('bling')['refresh_token']);
    }

    public static function redirectUri(): string
    {
        return url('/painel/loja/integracoes/bling/retorno');
    }

    public static function authorizationUrl(string $state): string
    {
        $id = Secrets::get('bling')['client_id'] ?? '';
        if ($id === '' || empty(Secrets::get('bling')['client_secret'])) {
            throw new ShopException('Informe primeiro o Client ID e o Client Secret do aplicativo criado no Bling.');
        }
        return self::LOGIN . '?' . http_build_query(['response_type' => 'code', 'client_id' => $id, 'state' => $state]);
    }

    public function connect(string $code): void
    {
        Secrets::exchange('bling', static fn(array $current): array => self::grant($current, ['grant_type' => 'authorization_code', 'code' => $code]));
        $this->describe();
    }

    /** Guarda o nome da empresa e as listas que a tela oferece. */
    public function describe(): void
    {
        $company = $this->call('GET', '/empresas/me/dados-basicos')['data'] ?? [];
        $types = [];
        $pick = static fn(array $rows, callable $keep): array => array_column(array_map(static fn(array $row): array => ['id' => (string)$row['id'], 'name' => (string)($row['descricao'] ?? '')], array_values(array_filter($rows, $keep))), 'name', 'id');
        $rows = $this->call('GET', '/depositos?limite=100')['data'] ?? [];
        $deposits = $pick($rows, static fn(array $row): bool => (int)($row['situacao'] ?? 1) === 1);
        $default = '';
        foreach ($rows as $row) {
            $default = !empty($row['padrao']) ? (string)$row['id'] : $default;
        }
        try {
            $rows = $this->call('GET', '/canais-venda?limite=100')['data'] ?? [];
            $types = array_column(array_map(static fn(array $row): array => ['id' => (string)$row['id'], 'type' => (string)($row['tipo'] ?? '')], $rows), 'type', 'id');
            $channels = $pick($rows, static fn(array $row): bool => (int)($row['situacao'] ?? 1) === 1);
        } catch (ErpException) {
            // Sem esse acesso no aplicativo, os pedidos entram sem canal de venda.
            $channels = [];
        }
        Secrets::exchange('bling', static fn(array $current): array => ['company' => (string)($company['nome'] ?? ''), 'deposits' => $deposits, 'deposit' => $default ?: (string)array_key_first($deposits), 'channels' => $channels, 'channel_types' => $types] + $current);
    }

    /** Apaga o acesso. O aplicativo fica salvo, para reconectar sem digitar de novo. */
    public static function disconnect(): void
    {
        Secrets::exchange('bling', static fn(array $current): array => array_intersect_key($current, ['client_id' => 1, 'client_secret' => 1]));
    }

    /** O acesso cai se ficar 30 dias sem renovar; com a sincronização desligada ninguém mais o renovaria. */
    public function keepAlive(): void
    {
        if ((Secrets::get('bling')['expires_at'] ?? 0) < time() - 5 * 86400) {
            $this->token();
        }
    }

    public static function validSignature(string $raw, string $signature): bool
    {
        $secret = Secrets::get('bling')['client_secret'] ?? '';
        return $secret !== '' && hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $signature);
    }

    public function customer(object $order): string
    {
        $document = preg_replace('/[^0-9A-Z]/', '', strtoupper((string)$order->customer_document));
        if ($document !== '') {
            foreach ($this->call('GET', '/contatos?' . http_build_query(['numeroDocumento' => $document, 'limite' => 10]))['data'] ?? [] as $row) {
                if (preg_replace('/[^0-9A-Z]/', '', strtoupper((string)($row['numeroDocumento'] ?? ''))) === $document && ($row['situacao'] ?? 'A') !== 'E') {
                    return (string)$row['id'];
                }
            }
        }
        $address = self::address($order);
        return $this->created('POST', '/contatos', array_filter([
            'nome' => mb_substr((string)$order->customer_name, 0, 120), 'situacao' => 'A', 'tipo' => strlen($document) > 11 ? 'J' : 'F',
            'numeroDocumento' => $document, 'indicadorIe' => 9, 'email' => (string)$order->customer_email, 'celular' => (string)$order->customer_phone,
            'endereco' => $address ? ['geral' => $address] : null,
        ]));
    }

    public function findOrder(object $order): ?string
    {
        foreach ($this->call('GET', '/pedidos/vendas?' . self::query(['numerosLojas' => [$order->number], 'limite' => 100]))['data'] ?? [] as $row) {
            if ((string)($row['numeroLoja'] ?? '') !== $order->number || (int)($row['situacao']['valor'] ?? 0) === 2) {
                continue;
            }
            // Outra loja na mesma conta pode usar a mesma numeração: o valor diz se é este pedido.
            if (abs(Money::cents($row['total'] ?? 0) - Money::cents($order->total)) > 1) {
                throw new ErpException("O Bling já tem outro pedido com o número {$order->number} e valor diferente. Confira lá antes de enviar de novo.");
            }
            return (string)$row['id'];
        }
        return null;
    }

    public function createOrder(object $order, string $customerId, array $lines): string
    {
        $items = [];
        $sum = 0;
        foreach ($lines as $line) {
            $sum += $line['unit'] * $line['quantity'];
            $items[] = ['codigo' => $line['sku'], 'descricao' => mb_substr($line['name'], 0, 120), 'unidade' => 'UN', 'quantidade' => $line['quantity'], 'valor' => $line['unit'] / 100] + ($line['id'] ? ['produto' => ['id' => (int)$line['id']]] : []);
        }
        $total = Money::cents($order->total);
        $shipping = Money::cents($order->shipping);
        $day = date('Y-m-d', strtotime((string)($order->paid_at ?: $order->created_at)));
        $address = self::address($order);
        $channel = (int)Store::setting('erp.bling.channel');
        $method = $this->paymentMethod((string)($order->payment_method ?? ''));
        return $this->created('POST', '/pedidos/vendas', array_filter([
            'numeroLoja' => $order->number, 'data' => $day, 'dataSaida' => $day,
            'dataPrevista' => date('Y-m-d', strtotime($day . ' +' . max(1, (int)$order->shipping_days) . ' weekdays')),
            'contato' => ['id' => (int)$customerId], 'loja' => $channel ? ['id' => $channel] : null, 'itens' => $items,
            // O desconto sai da conta final, então o total do Bling é sempre o que o cliente pagou.
            'desconto' => ['valor' => max(0, $sum + $shipping - $total) / 100, 'unidade' => 'REAL'],
            'parcelas' => [['dataVencimento' => $day, 'valor' => $total / 100] + ($method ? ['formaPagamento' => ['id' => $method]] : [])],
            'transporte' => ['fretePorConta' => 0, 'frete' => $shipping / 100] + ($address ? ['etiqueta' => ['nome' => mb_substr((string)$order->customer_name, 0, 120)] + $address] : []),
            'observacoesInternas' => "Pedido {$order->number} da loja " . CONF_SITE_NAME . ($order->shipping_label ? ". Entrega: {$order->shipping_label}" : ''),
        ], static fn(mixed $value): bool => $value !== null));
    }

    public function takeStock(string $orderId): void
    {
        try {
            $this->call('POST', "/pedidos/vendas/{$orderId}/lancar-estoque" . (($deposit = (string)Store::setting('erp.bling.deposit')) !== '' ? "/{$deposit}" : ''));
        } catch (ErpException $exception) {
            // A resposta anterior se perdeu, mas a baixa foi feita: o Bling não lança o mesmo pedido duas vezes.
            if (!preg_match('/j[áa]\b.*lan[çc]ad/iu', $exception->getMessage())) {
                throw $exception;
            }
        }
    }

    public function cancelOrder(string $orderId, bool $restock): void
    {
        $order = $this->call('GET', "/pedidos/vendas/{$orderId}")['data'] ?? [];
        if ((int)($order['situacao']['valor'] ?? 0) === 2) {
            return;
        }
        if ($restock) {
            try {
                $this->call('POST', "/pedidos/vendas/{$orderId}/estornar-estoque");
            } catch (ErpException $exception) {
                if (!preg_match('/(n[ãa]o|sem)\b.*lan[çc]|j[áa]\b.*estorn/iu', $exception->getMessage())) {
                    throw $exception;
                }
            }
        }
        $this->call('PATCH', "/pedidos/vendas/{$orderId}/situacoes/" . self::CANCELLED);
    }

    public function order(string $orderId): object
    {
        $order = $this->call('GET', "/pedidos/vendas/{$orderId}")['data'] ?? [];
        $state = self::state($order);
        return (object)['invoice' => self::invoiceOf($order), 'shipped' => $state === 'done', 'cancelled' => $state === 'cancelled', 'tracking' => self::tracking($order)];
    }

    public function sales(string $channelId, string $from, int $page): object
    {
        $rows = $this->call('GET', '/pedidos/vendas?' . http_build_query(['pagina' => $page, 'limite' => 100, 'idLoja' => $channelId, 'dataAlteracaoInicial' => $from . ' 00:00:00']))['data'] ?? [];
        return (object)['more' => count($rows) >= 100, 'items' => array_map(static fn(array $row): object => (object)[
            'id' => (string)$row['id'], 'number' => self::number($row), 'day' => (string)($row['data'] ?? ''), 'state' => self::state($row),
        ], $rows)];
    }

    public function sale(string $orderId): object
    {
        $order = $this->call('GET', "/pedidos/vendas/{$orderId}")['data'] ?? [];
        $place = $order['transporte']['etiqueta'] ?? [];
        $cut = static fn(string $field, int $size): ?string => mb_substr(trim((string)($place[$field] ?? '')), 0, $size) ?: null;
        $zipcode = preg_replace('/\D/', '', (string)($place['cep'] ?? ''));
        return (object)[
            'id' => $orderId, 'number' => self::number($order), 'day' => (string)($order['data'] ?? ''), 'state' => self::state($order), 'channel' => (string)($order['loja']['id'] ?? ''),
            'items' => array_map(static fn(array $item): array => [
                'id' => !empty($item['produto']['id']) ? (string)$item['produto']['id'] : null, 'sku' => trim((string)($item['codigo'] ?? '')), 'name' => trim((string)($item['descricao'] ?? '')) ?: 'Item sem nome',
                'quantity' => max(1, (int)round((float)($item['quantidade'] ?? 1))), 'unit' => (int)Money::cents($item['valor'] ?? 0),
            ], $order['itens'] ?? []),
            'shipping' => (int)Money::cents($order['transporte']['frete'] ?? 0), 'total' => (int)Money::cents($order['total'] ?? 0), 'invoice' => self::invoiceOf($order), 'tracking' => self::tracking($order),
            // Só o que serve para separar e achar o pedido. Documento, e-mail e telefone ficam no Bling, e a loja não fala com cliente de canal.
            'customer' => [
                'customer_name' => $cut('nome', 200) ?? (mb_substr(trim((string)($order['contato']['nome'] ?? '')), 0, 200) ?: 'Cliente do canal'),
                'ship_zipcode' => strlen($zipcode) === 8 ? $zipcode : null, 'ship_street' => $cut('endereco', 255), 'ship_number' => $cut('numero', 30), 'ship_complement' => $cut('complemento', 120),
                'ship_district' => $cut('bairro', 120), 'ship_city' => $cut('municipio', 120), 'ship_state' => $cut('uf', 2),
            ],
        ];
    }

    /**
     * Situações criadas pelo lojista herdam o valor de uma de fábrica. Em aberto e em digitação ainda não contam como venda paga:
     * é assim que o Bling recebe o pedido da Shopee que aguarda pagamento.
     */
    private static function state(array $order): string
    {
        $status = $order['situacao'] ?? [];
        return match (true) {
            (int)($status['valor'] ?? 0) === 2 || (int)($status['id'] ?? 0) === self::CANCELLED => 'cancelled',
            (int)($status['valor'] ?? 0) === 0 || (int)($status['id'] ?? 0) === self::DRAFTING => 'waiting',
            (int)$status['valor'] === 1 => 'done',
            default => 'open',
        };
    }

    private static function number(array $order): string
    {
        return mb_substr(trim((string)($order['numeroLoja'] ?? '')), 0, 80);
    }

    private static function invoiceOf(array $order): ?string
    {
        return !empty($order['notaFiscal']['id']) ? (string)$order['notaFiscal']['id'] : null;
    }

    private static function tracking(array $order): ?string
    {
        foreach ($order['transporte']['volumes'] ?? [] as $volume) {
            if ($code = trim((string)($volume['codigoRastreamento'] ?? ''))) {
                return mb_substr($code, 0, 80);
            }
        }
        return null;
    }

    public function draftInvoice(string $orderId): string
    {
        $answer = $this->call('POST', "/pedidos/vendas/{$orderId}/gerar-nfe");
        $id = $answer['idNotaFiscal'] ?? $answer['data']['idNotaFiscal'] ?? null;
        return $id ? (string)$id : throw new \RuntimeException('O Bling não informou a nota criada.');
    }

    public function sendInvoice(string $invoiceId): void
    {
        // A Sefaz pode demorar mais que uma chamada comum.
        $this->call('POST', "/nfe/{$invoiceId}/enviar", null, 40);
    }

    public function invoice(string $invoiceId): object
    {
        $invoice = $this->call('GET', "/nfe/{$invoiceId}")['data'] ?? [];
        $status = match ((int)($invoice['situacao'] ?? 0)) {
            1, 4 => 'draft',
            5, 6 => 'issued',
            2 => 'cancelled',
            9, 11 => 'refused',
            default => 'waiting',
        };
        return (object)['status' => $status, 'number' => (string)($invoice['numero'] ?? ''), 'key' => (string)($invoice['chaveAcesso'] ?? ''), 'url' => ($invoice['linkPDF'] ?? '') ?: ($invoice['linkDanfe'] ?? null), 'order' => (string)($invoice['numeroPedidoLoja'] ?? '')];
    }

    public function products(array $skus): array
    {
        $found = [];
        foreach ($skus ? $this->call('GET', '/produtos?' . self::query(['codigos' => array_values($skus), 'criterio' => 5, 'limite' => 100]))['data'] ?? [] : [] as $row) {
            $sku = mb_strtoupper(trim((string)($row['codigo'] ?? '')));
            // O produto pai das variações não tem estoque próprio, e um excluído não recebe nada.
            if ($sku === '' || ($row['formato'] ?? 'S') === 'V' || !in_array($row['situacao'] ?? 'A', ['A', 'I'], true)) {
                continue;
            }
            if (!isset($found[$sku]) || ($found[$sku]->active === false && ($row['situacao'] ?? 'A') === 'A')) {
                $found[$sku] = (object)['id' => (string)$row['id'], 'price' => (int)Money::cents($row['preco'] ?? 0), 'active' => ($row['situacao'] ?? 'A') === 'A'];
            }
        }
        return $found;
    }

    public function createProduct(object $variant): string
    {
        $weight = round((int)$variant->weight_g / 1000, 3);
        return $this->created('POST', '/produtos', array_filter([
            'nome' => mb_substr(trim($variant->product_name . ' ' . $variant->label), 0, 120), 'codigo' => $variant->sku, 'preco' => (float)$variant->price,
            'tipo' => 'P', 'situacao' => 'A', 'formato' => 'S', 'unidade' => 'UN', 'pesoLiquido' => $weight, 'pesoBruto' => $weight, 'gtin' => (string)$variant->gtin, 'marca' => (string)$variant->brand,
            'dimensoes' => ['largura' => (float)$variant->width_cm, 'altura' => (float)$variant->height_cm, 'profundidade' => (float)$variant->length_cm, 'unidadeMedida' => 1],
            'tributacao' => $variant->ncm ? ['ncm' => substr($variant->ncm, 0, 4) . '.' . substr($variant->ncm, 4, 2) . '.' . substr($variant->ncm, 6, 2)] : null,
        ]));
    }

    public function setPrice(string $productId, int $cents): void
    {
        $this->call('PATCH', "/produtos/{$productId}", ['preco' => $cents / 100]);
    }

    public function balances(array $productIds): array
    {
        $deposit = (string)Store::setting('erp.bling.deposit');
        $balances = [];
        foreach ($productIds ? $this->call('GET', '/estoques/saldos?' . self::query(['idsProdutos' => array_values($productIds)]))['data'] ?? [] : [] as $row) {
            [$physical, $available] = [$row['saldoFisicoTotal'] ?? 0, $row['saldoVirtualTotal'] ?? 0];
            if ($deposit !== '') {
                [$physical, $available] = [0, 0];
                foreach ($row['depositos'] ?? [] as $place) {
                    if ((string)$place['id'] === $deposit) {
                        [$physical, $available] = [$place['saldoFisico'] ?? 0, $place['saldoVirtual'] ?? 0];
                    }
                }
            }
            $balances[(string)$row['produto']['id']] = (object)['physical' => (int)floor((float)$physical), 'available' => (int)floor((float)$available)];
        }
        return $balances;
    }

    public function setBalance(string $productId, int $quantity): void
    {
        $deposit = (string)Store::setting('erp.bling.deposit') ?: (string)(Secrets::get('bling')['deposit'] ?? '');
        if ($deposit === '') {
            throw new ErpException('Escolha o depósito do Bling que guarda o estoque da loja.');
        }
        $this->call('POST', '/estoques', ['produto' => ['id' => (int)$productId], 'deposito' => ['id' => (int)$deposit], 'operacao' => 'B', 'quantidade' => $quantity, 'observacoes' => 'Saldo enviado pela loja ' . CONF_SITE_NAME]);
    }

    public function catalog(int $page): object
    {
        $rows = $this->call('GET', '/produtos?' . http_build_query(['pagina' => $page, 'limite' => 100, 'criterio' => 2, 'tipo' => 'P']))['data'] ?? [];
        return (object)['more' => count($rows) >= 100, 'items' => array_map(static fn(array $row): object => (object)[
            'sku' => mb_strtoupper(trim((string)($row['codigo'] ?? ''))), 'name' => trim((string)($row['nome'] ?? '')), 'price' => (int)Money::cents($row['preco'] ?? 0), 'gtin' => preg_replace('/\D/', '', (string)($row['gtin'] ?? '')),
            'simple' => ($row['formato'] ?? 'S') === 'S' && empty($row['idProdutoPai']),
        ], $rows)];
    }

    /** Forma de pagamento da conta que combina com a da loja. Sem nenhuma parecida, vale a padrão. */
    private function paymentMethod(string $method): ?int
    {
        static $methods = [];
        $company = (string)(Secrets::get('bling')['refresh_token'] ?? '');
        $rows = $methods[$company] ??= $this->call('GET', '/formas-pagamentos?situacao=1&limite=100')['data'] ?? [];
        $fallback = null;
        foreach ($rows as $row) {
            if (isset(self::PAYMENT_TYPES[$method]) && (int)($row['tipoPagamento'] ?? 0) === self::PAYMENT_TYPES[$method]) {
                return (int)$row['id'];
            }
            $fallback = (int)($row['padrao'] ?? 0) === 1 ? (int)$row['id'] : ($fallback ?? (int)$row['id']);
        }
        return $fallback;
    }

    private static function address(object $order): array
    {
        return $order->ship_street ? array_filter([
            'endereco' => (string)$order->ship_street, 'numero' => (string)$order->ship_number, 'complemento' => (string)$order->ship_complement, 'bairro' => (string)$order->ship_district,
            'municipio' => (string)$order->ship_city, 'uf' => (string)$order->ship_state, 'cep' => preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', (string)$order->ship_zipcode),
        ]) : [];
    }

    private static function grant(array $current, array $body): array
    {
        $response = Http::send('POST', self::API . '/oauth/token', [
            'Content-Type' => 'application/x-www-form-urlencoded', 'enable-jwt' => '1', 'Authorization' => 'Basic ' . base64_encode(($current['client_id'] ?? '') . ':' . ($current['client_secret'] ?? '')),
        ], http_build_query($body));
        if ($response->status >= 500 || $response->status === 429) {
            throw new \RuntimeException("O Bling não respondeu ao pedido de acesso ({$response->status}).");
        }
        if ($response->status >= 400 || empty($response->json['access_token'])) {
            throw new ErpException('O Bling recusou o acesso: ' . (self::detail($response->json) ?: $response->status) . '.');
        }
        return ['access_token' => $response->json['access_token'], 'refresh_token' => $response->json['refresh_token'] ?? '', 'expires_at' => time() + (int)($response->json['expires_in'] ?? 21600)] + $current;
    }

    private function token(): string
    {
        $credentials = Secrets::get('bling');
        if (($credentials['expires_at'] ?? 0) < time() + 300) {
            try {
                $credentials = Secrets::exchange('bling', static function (array $current): array {
                    if (($current['expires_at'] ?? 0) >= time() + 300) {
                        return $current;
                    }
                    if (empty($current['refresh_token'])) {
                        throw new \RuntimeException('Conecte a conta do Bling no painel.');
                    }
                    return self::grant($current, ['grant_type' => 'refresh_token', 'refresh_token' => $current['refresh_token']]);
                });
            } catch (ErpException $exception) {
                // Acesso encerrado no Bling: insistir só gastaria chamadas. A tela volta a pedir a conexão.
                Secrets::exchange('bling', static fn(array $current): array => ['refresh_token' => '', 'access_token' => ''] + $current);
                throw new \RuntimeException('O acesso ao Bling terminou. Conecte a conta de novo. ' . $exception->getMessage());
            }
        }
        return $credentials['access_token'];
    }

    private function created(string $method, string $path, array $body): string
    {
        $id = $this->call($method, $path, $body)['data']['id'] ?? null;
        return $id ? (string)$id : throw new \RuntimeException('O Bling não informou o registro criado.');
    }

    private function call(string $method, string $path, ?array $body = null, int $timeout = 15): array
    {
        $headers = ['Authorization' => 'Bearer ' . $this->token(), 'enable-jwt' => '1'];
        $wait = self::$last + self::$interval - microtime(true);
        if ($wait > 0) {
            usleep((int)($wait * 1e6));
        }
        self::$last = microtime(true);
        // Um POST sem corpo precisa dizer o tamanho dele.
        $response = Http::send($method, self::API . $path, $headers, $body ?? ($method === 'GET' ? null : ''), $timeout);
        if ($response->status < 400) {
            return $response->json;
        }
        $detail = self::detail($response->json);
        if ($response->status === 401 || $response->status === 408 || $response->status === 429 || $response->status >= 500) {
            throw new \RuntimeException(match (true) {
                $response->status === 401 => 'O Bling recusou o acesso. Se continuar, reconecte a conta.',
                $response->status === 429 => 'O Bling pediu para esperar: muitas chamadas seguidas.',
                default => "O Bling está fora do ar agora ({$response->status}).",
            });
        }
        throw new ErpException($response->status === 403 ? 'O aplicativo no Bling não tem permissão para isso. Marque os escopos indicados na tela da integração e reconecte. ' . $detail : 'Bling: ' . ($detail ?: "erro {$response->status}"));
    }

    /** Listas no formato da documentação: nome[]=a&nome[]=b. */
    private static function query(array $fields): string
    {
        return preg_replace('/%5B\d+%5D=/', '%5B%5D=', http_build_query($fields));
    }

    private static function detail(array $json): string
    {
        $error = is_array($json['error'] ?? null) ? $json['error'] : ['message' => $json['error_description'] ?? $json['error'] ?? ''];
        $fields = array_map(static fn(mixed $field): string => is_array($field) ? trim((string)($field['msg'] ?? '')) : '', array_values((array)($error['fields'] ?? [])));
        return mb_substr(trim(strip_tags(implode(' ', array_unique(array_filter($fields))) ?: (string)(($error['description'] ?? '') ?: ($error['message'] ?? '')))), 0, 400);
    }
}
