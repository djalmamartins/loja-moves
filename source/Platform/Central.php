<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * Banco central: quem são as lojas e em que endereço cada uma atende. Nunca guarda produto, pedido nem cliente.
 *
 * O site entra com um usuário que só lê. Criar loja e mudar situação exige o usuário de administração, dos comandos.
 */
final class Central
{
    private const OPTIONS = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ];

    private static ?PDO $reader = null;
    private static ?PDO $admin = null;
    private static ?PDO $console = null;

    /** Sem PLATFORM_DB_NAME, a instalação é de uma loja só e nada daqui entra em ação. */
    public static function enabled(): bool
    {
        return Env::get('PLATFORM_DB_NAME') !== '' && getenv('MOVESOS_ENV') !== 'testing';
    }

    public static function name(): string
    {
        $name = Env::get('PLATFORM_DB_NAME');
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new PlatformException('Defina PLATFORM_DB_NAME no .env, só com letras, números e sublinhado.');
        }
        return $name;
    }

    public static function host(): string
    {
        return Env::get('PLATFORM_DB_HOST', Env::get('DB_HOST', '127.0.0.1'));
    }

    public static function port(): int
    {
        return (int)Env::get('PLATFORM_DB_PORT', Env::get('DB_PORT', '3306'));
    }

    public static function reader(): PDO
    {
        return self::$reader ??= self::connect(Env::get('PLATFORM_DB_USER'), Env::get('PLATFORM_DB_PASS'), self::name());
    }

    /**
     * Conexão do painel da Moves: lê o cadastro e põe pedidos na fila, sem alcançar banco, senha ou chave de loja.
     * O usuário é criado por "preparar"; a senha sai da PLATFORM_KEY, então não há mais uma para guardar.
     */
    public static function console(): PDO
    {
        return self::$console ??= self::connect(self::consoleUser(), self::consolePassword(), self::name());
    }

    public static function consoleUser(): string
    {
        return substr(Env::get('PLATFORM_DB_USER'), 0, 25) . '_painel';
    }

    public static function consolePassword(): string
    {
        return hash_hmac('sha256', 'painel-da-moves', Env::get('PLATFORM_KEY'));
    }

    /** Endereço do painel da Moves. Vazio, o painel não existe. */
    public static function consoleHost(): string
    {
        return Tenants::host(Env::get('PLATFORM_HOST'));
    }

    /** Conexão com poder de criar bancos e usuários. Só pela linha de comando. */
    public static function admin(): PDO
    {
        if (PHP_SAPI !== 'cli') {
            throw new PlatformException('Administração do banco só pela linha de comando.');
        }
        $user = Env::admin('PLATFORM_ADMIN_USER');
        if ($user === '') {
            throw new PlatformException('Defina PLATFORM_ADMIN_USER e PLATFORM_ADMIN_PASS em .env.plataforma.');
        }
        return self::$admin ??= self::connect($user, Env::admin('PLATFORM_ADMIN_PASS'));
    }

    private static function connect(string $user, string $pass, ?string $database = null): PDO
    {
        return new PDO('mysql:host=' . self::host() . ';port=' . self::port() . ($database ? ";dbname={$database}" : '') . ';charset=utf8mb4', $user, $pass, self::OPTIONS);
    }
}
