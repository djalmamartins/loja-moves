<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Cliente HTTP dos conectores. Os testes trocam o transporte por um simulado. */
final class Http
{
    /** @var null|callable(string,string,array<string,string>,?string,int):array{0:int,1:string} */
    private static $transport = null;

    public static function fake(?callable $transport): void
    {
        self::$transport = $transport;
    }

    /**
     * @param array<string,string> $headers
     * @return object{status:int,json:array,body:string}
     */
    public static function send(string $method, string $url, array $headers = [], array|string|null $body = null, int $timeout = 15): object
    {
        $headers += ['Accept' => 'application/json'];
        if (is_array($body)) {
            $body = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers += ['Content-Type' => 'application/json'];
        }
        [$status, $response] = (self::$transport ?? self::curl(...))($method, $url, $headers, $body, $timeout);
        $json = json_decode($response, true);
        return (object)['status' => $status, 'json' => is_array($json) ? $json : [], 'body' => $response];
    }

    private static function curl(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => array_map(static fn(string $k, string $v): string => "{$k}: {$v}", array_keys($headers), $headers),
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($handle);
        if ($response === false) {
            throw new \RuntimeException('Sem resposta de ' . parse_url($url, PHP_URL_HOST) . ': ' . curl_error($handle));
        }
        return [(int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE), (string)$response];
    }
}
