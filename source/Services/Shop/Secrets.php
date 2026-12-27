<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Credenciais dos conectores, cifradas em repouso com a APP_KEY da instalação. */
final class Secrets
{
    public static function get(string $provider): array
    {
        return self::open(Db::value('SELECT payload FROM shop_credentials WHERE provider=:p', ['p' => $provider]));
    }

    public static function put(string $provider, array $credentials): void
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = sodium_crypto_secretbox(json_encode($credentials, JSON_THROW_ON_ERROR), $nonce, self::key());
        Db::run(
            'INSERT INTO shop_credentials (provider, payload) VALUES (:p, :v) ON DUPLICATE KEY UPDATE payload=VALUES(payload)',
            ['p' => $provider, 'v' => base64_encode($nonce . $sealed)]
        );
    }

    /** Troca as credenciais com a linha travada, para dois processos não usarem o mesmo refresh token. */
    public static function exchange(string $provider, callable $work): array
    {
        return Db::transaction(static function () use ($provider, $work): array {
            $current = self::open(Db::value('SELECT payload FROM shop_credentials WHERE provider=:p FOR UPDATE', ['p' => $provider]));
            $next = $work($current);
            if ($next !== $current) {
                self::put($provider, $next);
            }
            return $next;
        });
    }

    private static function open(?string $payload): array
    {
        if (!$payload) {
            return [];
        }
        $raw = (string)base64_decode($payload, true);
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            self::key()
        );
        if ($plain === false) {
            throw new \RuntimeException('Não foi possível abrir as credenciais. A APP_KEY mudou desde que foram salvas?');
        }
        return json_decode($plain, true, 16, JSON_THROW_ON_ERROR);
    }

    private static function key(): string
    {
        $key = (string)getenv('APP_KEY');
        if (strlen($key) < 32) {
            throw new \RuntimeException('Defina APP_KEY no .env com pelo menos 32 caracteres.');
        }
        return hash('sha256', 'shop-credentials|' . $key, true);
    }
}
