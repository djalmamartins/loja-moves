<?php

declare(strict_types=1);

namespace Source\Support;

/** Código do aplicativo autenticador (TOTP, RFC 6238). Só a conta; quem guarda a chave decide o resto. */
final class Totp
{
    public const PERIOD = 30;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function key(): string
    {
        return self::encode(random_bytes(20));
    }

    public static function uri(string $issuer, string $account, string $key): string
    {
        return 'otpauth://totp/' . rawurlencode("{$issuer}:{$account}") . '?' . http_build_query(['secret' => $key, 'issuer' => $issuer], '', '&', PHP_QUERY_RFC3986);
    }

    public static function code(string $key, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($key), true);
        $offset = ord($hash[19]) & 0x0f;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
        return str_pad((string)($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Aceita o código anterior e o seguinte, para relógios um pouco fora de hora. */
    public static function match(string $key, string $code): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        $now = intdiv(time(), self::PERIOD);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (hash_equals(self::code($key, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    public static function encode(string $bytes): string
    {
        $bits = implode('', array_map(static fn(string $b): string => str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT), str_split($bytes)));
        return implode('', array_map(static fn(string $five): string => self::ALPHABET[bindec(str_pad($five, 5, '0'))], str_split($bits, 5)));
    }

    private static function decode(string $key): string
    {
        $bits = implode('', array_map(static fn(string $c): string => str_pad(decbin((int)strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT), str_split($key)));
        return implode('', array_map(static fn(string $byte): string => chr(bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    }
}
