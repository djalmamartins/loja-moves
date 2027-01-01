<?php

declare(strict_types=1);

namespace Source\Services\Shop\Import;

use Source\Services\Shop\PlanLimits;
use Source\Support\Upload;

/**
 * Baixa fotos de endereços que vieram numa planilha.
 *
 * O endereço é de quem enviou o arquivo, então só vale um servidor público: nada da rede interna, de outra porta nem com senha
 * no endereço. O IP conferido é o mesmo da conexão, e cada redirecionamento passa de novo pela conferência.
 */
final class Photos
{
    private const MAX_BYTES = 12 * 1024 * 1024;
    private const MAX_PIXELS = 40_000_000;
    private const HOPS = 3;

    /** @var null|callable(string,string):array{0:int,1:string,2:string} Os testes trocam a rede por respostas prontas. */
    private static $transport = null;
    /** @var null|callable(string):list<string> */
    private static $resolver = null;

    public static function fake(?callable $transport, ?callable $resolver = null): void
    {
        self::$transport = $transport;
        self::$resolver = $resolver;
    }

    /** Guarda a foto na loja e devolve o caminho. A mensagem da exceção é para a pessoa; o código 1 diz que vale tentar de novo. */
    public static function bring(string $url): string
    {
        if ($full = PlanLimits::full()) {
            throw new \RuntimeException($full);
        }
        $body = self::fetch($url);
        $size = @getimagesizefromstring($body);
        if (!$size || !in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            throw new \RuntimeException('O endereço não abre uma foto JPG, PNG, WebP ou GIF.');
        }
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new \RuntimeException('A foto passa de 40 megapixels.');
        }
        $file = (string)tempnam(sys_get_temp_dir(), 'foto');
        try {
            file_put_contents($file, $body);
            $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$size['mime']];
            $upload = new Upload();
            $path = $upload->image(['name' => "foto.{$extension}", 'type' => $size['mime'], 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => strlen($body)], 'produto-' . bin2hex(random_bytes(6)), 1600);
        } finally {
            is_file($file) && unlink($file);
        }
        return $path ?? throw new \RuntimeException($upload->full ?? 'A foto está estragada.');
    }

    private static function fetch(string $url): string
    {
        for ($hop = 0; $hop <= self::HOPS; $hop++) {
            $ip = self::publicAddress($url);
            [$status, $body, $next] = (self::$transport ?? self::curl(...))($url, $ip);
            if ($status >= 300 && $status < 400 && $next !== '') {
                $url = $next;
                continue;
            }
            if ($status === 200) {
                return $body;
            }
            throw new \RuntimeException(match (true) {
                $status === 404 || $status === 410 => 'A foto não existe mais neste endereço.',
                $status === 401 || $status === 403 => 'A loja antiga não deixou baixar a foto.',
                default => "A loja antiga respondeu com erro {$status}.",
            }, (int)($status === 429 || $status >= 500));
        }
        throw new \RuntimeException('O endereço da foto redireciona demais.');
    }

    /** O IP público do endereço. Recusa tudo o que não é um site comum na internet. */
    public static function publicAddress(string $url): string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $port = $parts['port'] ?? null;
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || ($port !== null && $port !== ($scheme === 'https' ? 443 : 80)) || !preg_match('/^[a-z0-9._-]+$/i', $parts['host']) || preg_match('/[\\\\\s\x00-\x1f]/', $url)) {
            throw new \RuntimeException('O endereço da foto não é de um site público.');
        }
        $ips = (self::$resolver ?? static fn(string $host): array => gethostbynamel($host) ?: [])($parts['host']);
        if (!$ips) {
            throw new \RuntimeException('O site da foto não foi encontrado.', 1);
        }
        foreach ($ips as $ip) {
            // Um nome com um IP público e outro interno também é recusado.
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) || (int)explode('.', $ip)[0] >= 224) {
                throw new \RuntimeException('O endereço da foto não é de um site público.');
            }
        }
        return $ips[0];
    }

    /** @return array{0:int,1:string,2:string} situação, conteúdo e para onde redireciona */
    private static function curl(string $url, string $ip): array
    {
        $parts = parse_url($url);
        $port = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);
        $body = '';
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RESOLVE => ["{$parts['host']}:{$port}:{$ip}"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_PROXY => '', CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'Moveshop', CURLOPT_HTTPHEADER => ['Accept: image/webp,image/jpeg,image/png,image/gif'],
            CURLOPT_WRITEFUNCTION => static function ($handle, string $piece) use (&$body): int {
                $body .= $piece;
                return strlen($body) > self::MAX_BYTES ? 0 : strlen($piece);
            },
        ]);
        $fine = curl_exec($handle);
        if (strlen($body) > self::MAX_BYTES) {
            throw new \RuntimeException('A foto passa de 12 MB.');
        }
        if ($fine === false) {
            throw new \RuntimeException('O site da foto não respondeu.', 1);
        }
        return [(int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $body, (string)curl_getinfo($handle, CURLINFO_REDIRECT_URL)];
    }
}
