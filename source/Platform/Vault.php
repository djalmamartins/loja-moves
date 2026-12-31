<?php

declare(strict_types=1);

namespace Source\Platform;

/** Cifra, no banco central, a senha do banco e a chave de cada loja. */
final class Vault
{
    public static function seal(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function open(string $sealed): string
    {
        $raw = (string)base64_decode($sealed, true);
        $plain = strlen($raw) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
            ? sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key())
            : false;
        if ($plain === false) {
            throw new PlatformException('Não foi possível abrir os dados da loja. A PLATFORM_KEY mudou?');
        }
        return $plain;
    }

    private static function key(): string
    {
        $key = Env::get('PLATFORM_KEY');
        if (strlen($key) < 32) {
            throw new PlatformException('Defina PLATFORM_KEY no .env com pelo menos 32 caracteres. Gere com: openssl rand -hex 32');
        }
        return hash('sha256', 'moveshop-platform|' . $key, true);
    }
}
