<?php

declare(strict_types=1);

namespace Source\Platform;

/**
 * Configuração da plataforma. Ambiente do servidor primeiro, depois o .env.
 *
 * Os valores ficam aqui e não vão para putenv(): o código da loja não tem por que enxergar a chave da plataforma.
 */
final class Env
{
    private static ?array $file = null;

    public static function get(string $key, string $default = ''): string
    {
        $value = getenv($key);
        if ($value === false) {
            self::$file ??= self::read('.env');
            $value = self::$file[$key] ?? '';
        }
        return (string)$value !== '' ? (string)$value : $default;
    }

    /** Senhas de administração do banco e do e-mail: só os comandos leem, de um arquivo que o servidor web não precisa abrir. */
    public static function admin(string $key): string
    {
        $value = getenv($key);
        return $value !== false && $value !== '' ? $value : (string)(self::read('.env.plataforma')[$key] ?? '');
    }

    private static function read(string $name): array
    {
        $file = dirname(__DIR__, 2) . "/{$name}";
        return is_file($file) && is_readable($file) ? (parse_ini_file($file, false, INI_SCANNER_RAW) ?: []) : [];
    }
}
