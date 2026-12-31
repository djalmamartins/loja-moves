<?php

declare(strict_types=1);

namespace Source\Support;

/** Confere o HMAC do cabeçalho x-signature. O segredo fica em "Suas integrações > Webhooks". */
final class MercadoPagoSignature
{
    public static function valid(string $secret, string $signature, string $requestId, string $dataId, int $tolerance = 600): bool
    {
        $parts = [];
        foreach (explode(',', $signature) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $parts[strtolower(trim($key))] = trim($value);
        }
        $time = $parts['ts'] ?? '';
        if ($secret === '' || !ctype_digit($time) || empty($parts['v1'])) {
            return false;
        }
        $seconds = strlen($time) > 11 ? intdiv((int)$time, 1000) : (int)$time;
        if (abs(time() - $seconds) > $tolerance) {
            return false;
        }
        // O id chega em maiúsculas e a documentação pede minúsculas no cálculo; as duas formas são aceitas.
        foreach (array_unique([$dataId, strtolower($dataId)]) as $id) {
            $manifest = ($id !== '' ? "id:{$id};" : '') . ($requestId !== '' ? "request-id:{$requestId};" : '') . "ts:{$time};";
            if (hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1'])) {
                return true;
            }
        }
        return false;
    }
}
