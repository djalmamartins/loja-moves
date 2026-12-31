<?php

declare(strict_types=1);

/** Mercado Pago simulado, carregado antes do comando. Guarda assinaturas e cobranças em FAKE_BANK; "refuse" responde com erro. */
require_once dirname(__DIR__, 2) . '/source/Services/Shop/Http.php';

\Source\Services\Shop\Http::fake(static function (string $method, string $url, array $headers, ?string $body): array {
    $file = getenv('FAKE_BANK');
    $bank = json_decode((string)file_get_contents($file), true);
    $path = (string)parse_url($url, PHP_URL_PATH);
    parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
    $sent = json_decode((string)$body, true) ?? [];
    $bank['log'][] = ['method' => $method, 'path' => $path, 'body' => $sent, 'auth' => $headers['Authorization'] ?? ''];
    $answer = [404, []];
    if ($bank['refuse'] ?? 0) {
        $answer = [$bank['refuse'], ['message' => 'recusado no teste']];
    } elseif ($method === 'POST' && $path === '/preapproval') {
        $id = 'pre' . (count($bank['subs'] ?? []) + 1);
        $bank['subs'][$id] = ['id' => $id, 'init_point' => "https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id={$id}"] + $sent;
        $answer = [201, $bank['subs'][$id]];
    } elseif (preg_match('~^/preapproval/(\w+)$~', $path, $match) && isset($bank['subs'][$match[1]])) {
        if ($method === 'PUT') {
            $bank['subs'][$match[1]] = array_replace_recursive($bank['subs'][$match[1]], $sent);
        }
        $answer = [200, $bank['subs'][$match[1]]];
    } elseif ($path === '/authorized_payments/search') {
        $answer = [200, ['results' => array_values(array_filter($bank['charges'] ?? [], static fn(array $charge): bool => $charge['preapproval_id'] === $query['preapproval_id']))]];
    } elseif (preg_match('~^/authorized_payments/(\w+)$~', $path, $match) && isset($bank['charges'][$match[1]])) {
        $answer = [200, $bank['charges'][$match[1]]];
    }
    file_put_contents($file, json_encode($bank));
    return [$answer[0], (string)json_encode($answer[1])];
});
