<?php

declare(strict_types=1);

namespace Source\Support;

use Source\Core\Session;
use Source\Services\Shop\Db;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** Segunda etapa do login do painel: código do aplicativo autenticador (TOTP, RFC 6238). */
final class TwoStep
{
    public const REQUIRED = 'panel.two_step';
    private const PERIOD = 30;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function on(int $userId): bool
    {
        return (bool)Db::value('SELECT 1 FROM user_two_step WHERE user_id=:u AND confirmed_at IS NOT NULL', ['u' => $userId]);
    }

    public static function required(): bool
    {
        return Store::enabled(self::REQUIRED);
    }

    /** Esta sessão já passou pela segunda etapa, ou esta pessoa não usa. */
    public static function passed(int $userId): bool
    {
        return (int)((new Session())->authSecond ?? 0) === $userId || !self::on($userId);
    }

    /** Cria a chave que a pessoa lê com o aplicativo. Só vale depois de confirmada com um código. @return array{key:string,uri:string} */
    public static function prepare(int $userId, string $account, string $issuer): array
    {
        $row = Db::one('SELECT * FROM user_two_step WHERE user_id=:u', ['u' => $userId]);
        if ($row?->confirmed_at) {
            throw new ShopException('A segunda etapa já está ligada.');
        }
        $key = $row ? Secrets::unseal($row->secret) : self::encode(random_bytes(20));
        if (!$row) {
            Db::insert('user_two_step', ['user_id' => $userId, 'secret' => Secrets::seal($key)]);
        }
        return ['key' => $key, 'uri' => 'otpauth://totp/' . rawurlencode("{$issuer}:{$account}") . '?' . http_build_query(['secret' => $key, 'issuer' => $issuer], '', '&', PHP_QUERY_RFC3986)];
    }

    /** @return list<string> códigos de reserva, mostrados uma vez só */
    public static function confirm(int $userId, string $code): array
    {
        self::limit($userId);
        $row = Db::one('SELECT * FROM user_two_step WHERE user_id=:u AND confirmed_at IS NULL', ['u' => $userId]);
        $step = $row ? self::match(Secrets::unseal($row->secret), $code) : null;
        if (!$step) {
            throw new ShopException('O código não confere. Veja se o relógio do celular está certo.');
        }
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = substr($raw = strtolower(self::encode(random_bytes(7))), 0, 5) . '-' . substr($raw, 5, 5);
        }
        Db::run('UPDATE user_two_step SET confirmed_at=NOW(), last_step=:s, recovery_json=:r WHERE user_id=:u', ['s' => $step, 'r' => json_encode(array_map(self::hash(...), $codes)), 'u' => $userId]);
        self::pass($userId);
        return $codes;
    }

    /** Confere o código do aplicativo ou um de reserva. Cada código vale uma vez. */
    public static function check(int $userId, string $code): void
    {
        self::limit($userId);
        $valid = Db::transaction(static function () use ($userId, $code): bool {
            $row = Db::one('SELECT * FROM user_two_step WHERE user_id=:u AND confirmed_at IS NOT NULL FOR UPDATE', ['u' => $userId]);
            if (!$row) {
                return false;
            }
            $step = self::match(Secrets::unseal($row->secret), $code);
            if ($step) {
                return Db::run('UPDATE user_two_step SET last_step=:s WHERE user_id=:u AND last_step<:s', ['s' => $step, 'u' => $userId])->rowCount() === 1;
            }
            $saved = json_decode((string)$row->recovery_json, true) ?: [];
            $left = array_values(array_diff($saved, [self::hash($code)]));
            if (count($left) === count($saved)) {
                return false;
            }
            Db::run('UPDATE user_two_step SET recovery_json=:r WHERE user_id=:u', ['r' => json_encode($left), 'u' => $userId]);
            return true;
        });
        if (!$valid) {
            throw new ShopException('O código não confere ou já foi usado. Espere o próximo código do aplicativo.');
        }
        self::pass($userId);
    }

    public static function turnOff(int $userId): void
    {
        Db::run('DELETE FROM user_two_step WHERE user_id=:u', ['u' => $userId]);
    }

    public static function recoveryLeft(int $userId): int
    {
        return count(json_decode((string)Db::value('SELECT recovery_json FROM user_two_step WHERE user_id=:u', ['u' => $userId]), true) ?: []);
    }

    public static function code(string $key, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($key), true);
        $offset = ord($hash[19]) & 0x0f;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
        return str_pad((string)($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Aceita o código anterior e o seguinte, para relógios um pouco fora de hora. */
    private static function match(string $key, string $code): ?int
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

    private static function limit(int $userId): void
    {
        if (RateLimit::exceeded('two-step', 6, 600, (string)$userId)) {
            throw new ShopException('Muitas tentativas. Aguarde 10 minutos.');
        }
    }

    private static function pass(int $userId): void
    {
        (new Session())->regenerate()->set('authSecond', $userId);
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', 'two-step|' . preg_replace('/[^a-z0-9]/', '', strtolower($code)), (string)getenv('APP_KEY'));
    }

    private static function encode(string $bytes): string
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
