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
    private static ?PDO $signup = null;
    private static ?PDO $account = null;
    private static ?PDO $showcase = null;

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

    /** Conexão do painel da Moves: lê o cadastro e põe pedidos na fila, sem alcançar banco, senha ou chave de loja. */
    public static function console(): PDO
    {
        return self::$console ??= self::connect(self::roleUser('painel'), self::rolePassword('painel'), self::name());
    }

    /** Conexão da página pública de cadastro: só anota cadastros e vê se um endereço está livre. */
    public static function signup(): PDO
    {
        return self::$signup ??= self::connect(self::roleUser('cadastro'), self::rolePassword('cadastro'), self::name());
    }

    /** Conexão da página da mensalidade: vê a situação da loja e anota o que o lojista pediu. */
    public static function account(): PDO
    {
        return self::$account ??= self::connect(self::roleUser('conta'), self::rolePassword('conta'), self::name());
    }

    /** Conexão do site de vendas: lê textos e planos e anota quem deixou contato, sem conseguir ler os contatos. */
    public static function showcase(): PDO
    {
        return self::$showcase ??= self::connect(self::roleUser('site'), self::rolePassword('site'), self::name());
    }

    /** Os usuários de cada tela são criados por "preparar"; a senha sai da PLATFORM_KEY, então não há mais uma para guardar. */
    public static function roleUser(string $role): string
    {
        return substr(Env::get('PLATFORM_DB_USER'), 0, 23) . "_{$role}";
    }

    public static function rolePassword(string $role): string
    {
        return hash_hmac('sha256', "{$role}-da-moves", Env::get('PLATFORM_KEY'));
    }

    /** Endereço do painel da Moves. Vazio, o painel não existe. */
    public static function consoleHost(): string
    {
        return Tenants::host(Env::get('PLATFORM_HOST'));
    }

    /** Endereço da página em que o lojista cria a própria loja. Vazio, a página não existe. */
    public static function signupHost(): string
    {
        return Tenants::host(Env::get('PLATFORM_SIGNUP_HOST'));
    }

    /** Endereço do site de vendas. Vazio, o site não existe. */
    public static function siteHost(): string
    {
        return Tenants::host(Env::get('PLATFORM_SITE_HOST'));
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
        $pdo = new PDO('mysql:host=' . self::host() . ';port=' . self::port() . ($database ? ";dbname={$database}" : '') . ';charset=utf8mb4', $user, $pass, self::OPTIONS);
        // Telas e comandos contam os dias pelo mesmo relógio.
        $pdo->exec("SET time_zone='-03:00'");
        return $pdo;
    }
}
