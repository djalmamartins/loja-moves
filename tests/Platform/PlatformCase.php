<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use PDO;
use PHPUnit\Framework\TestCase;

/** Monta uma plataforma de verdade, com bancos, usuários e servidor próprios, e apaga tudo no fim. */
abstract class PlatformCase extends TestCase
{
    protected const CPF = ['ana' => '52998224725', 'beto' => '11144477735'];

    protected const SHOPS = [];

    protected static string $root;
    protected static string $tag;
    protected static string $prefix;
    protected static array $env;
    protected static ?PDO $pdo = null;
    /** @var resource|null */
    protected static $server = null;
    protected static int $port;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        date_default_timezone_set('America/Sao_Paulo');
        self::$tag = bin2hex(random_bytes(3));
        self::$prefix = 'mst' . self::$tag . '_';
        $pdo = new PDO('mysql:host=' . CONF_DB_HOST . ';port=' . CONF_DB_PORT, CONF_DB_USER, CONF_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ]);
        $pdo->exec("SET time_zone='-03:00'");
        if (!preg_grep('/^GRANT (ALL PRIVILEGES|.*CREATE USER.*) ON \*\.\*.*WITH GRANT OPTION/', $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN))) {
            self::markTestSkipped('O usuário de testes não pode criar bancos e usuários.');
        }
        self::$pdo = $pdo;
        self::$env = [
            'MOVESOS_ENV' => 'local', 'PLATFORM_DB_NAME' => self::$prefix . 'central', 'PLATFORM_DB_PREFIX' => self::$prefix, 'PLATFORM_DB_USER' => self::$prefix . 'leitura',
            'PLATFORM_DB_PASS' => bin2hex(random_bytes(12)), 'PLATFORM_KEY' => bin2hex(random_bytes(32)), 'PLATFORM_SCHEME' => 'http', 'PLATFORM_HOST' => 'painel-' . self::$tag . '.lab', 'PLATFORM_SITE_HOST' => 'site-' . self::$tag . '.lab', 'PLATFORM_SIGNUP_HOST' => 'criar-' . self::$tag . '.lab', 'PLATFORM_STORES_DOMAIN' => self::$tag . '.lab', 'PLATFORM_DB_HOST' => CONF_DB_HOST, 'PLATFORM_DB_PORT' => (string)CONF_DB_PORT,
        ] + array_diff_key(getenv(), ['LOJA' => 1, 'APP_KEY' => 1, 'APP_URL' => 1, 'STORE_PROFILE' => 1]);
        self::ok(self::platform('preparar'));
        foreach (static::SHOPS as $who => $model) {
            self::ok(self::create($who, ["--modelo={$model}"]));
        }
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int)substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$server = proc_open([PHP_BINARY, '-d', self::elsewhere(), '-S', '127.0.0.1:' . self::$port, '-t', self::$root, self::$root . '/service/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, self::$root, self::$env);
        // Se a preparação de um teste falhar, o servidor não pode ficar aberto.
        register_shutdown_function(static fn(): bool => is_resource(self::$server) && proc_terminate(self::$server));
        for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', self::$port); $i++) {
            usleep(50000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        if (!self::$pdo) {
            return;
        }
        $like = str_replace('_', '\\_', self::$prefix) . '%';
        foreach (self::$pdo->query("SELECT schema_name name FROM information_schema.schemata WHERE schema_name LIKE '{$like}'")->fetchAll() as $database) {
            self::$pdo->exec("DROP DATABASE `{$database->name}`");
        }
        foreach (self::$pdo->query("SELECT User name FROM mysql.user WHERE User LIKE '{$like}'")->fetchAll() as $user) {
            self::$pdo->exec("DROP USER '{$user->name}'@'%'");
        }
        foreach (glob(self::$root . '/storage/lojas/*-' . self::$tag) ?: [] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($folder);
        }
    }

    /** Um servidor num fuso em que agora é outro dia. O dia que vale é o de São Paulo, então nada pode mudar por isso. */
    private static function elsewhere(): string
    {
        return 'date.timezone=' . ((int)date('G') < 8 ? 'Pacific/Pago_Pago' : 'Pacific/Kiritimati');
    }

    protected static function slug(string $who): string
    {
        return "loja-{$who}-" . self::$tag;
    }

    protected static function domain(string $who): string
    {
        return "{$who}-" . self::$tag . '.lab';
    }

    /** @return array{0:int,1:string} */
    protected static function create(string $who, array $more = []): array
    {
        return self::command([PHP_BINARY, 'service/commands/moveshop.php', 'criar', '--loja=' . self::slug($who), "--nome=Loja de {$who}", '--endereco=' . self::domain($who), "--email={$who}@example.com", '--cpf=' . self::CPF[$who], ...$more], ['ADMIN_PASSWORD' => "senha-de-{$who}-1"]);
    }

    protected static function central(string $sql): mixed
    {
        self::$pdo->exec('USE `' . self::$env['PLATFORM_DB_NAME'] . '`');
        return self::$pdo->query($sql)->fetchColumn();
    }

    /** Conexão de uma das telas da Moveshop, como o servidor web a usa. */
    protected static function screen(string $role): PDO
    {
        return new PDO('mysql:host=' . CONF_DB_HOST . ';port=' . CONF_DB_PORT . ';dbname=' . self::$env['PLATFORM_DB_NAME'], self::$env['PLATFORM_DB_USER'] . "_{$role}", hash_hmac('sha256', "{$role}-da-moves", self::$env['PLATFORM_KEY']), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @param list<string> $commands */
    protected static function denies(PDO $pdo, array $commands): void
    {
        foreach ($commands as $sql) {
            try {
                $pdo->query($sql);
                self::fail("Devia ser negado: {$sql}");
            } catch (\PDOException $exception) {
                self::assertContains((int)$exception->errorInfo[1], [1044, 1142, 1143], $sql);
            }
        }
    }

    /** @return array{0:int,1:string} */
    protected static function platform(string ...$arguments): array
    {
        return self::command([PHP_BINARY, 'service/commands/moveshop.php', ...$arguments]);
    }

    /** @return array{0:int,1:string} código de saída e tudo o que foi escrito */
    protected static function command(array $command, array $env = []): array
    {
        array_splice($command, 1, 0, ['-d', self::elsewhere()]);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, self::$root, $env + ['PLATFORM_ADMIN_USER' => CONF_DB_USER, 'PLATFORM_ADMIN_PASS' => CONF_DB_PASS] + self::$env);
        $output = stream_get_contents($pipes[1]);
        return [proc_close($process), $output];
    }

    protected static function ok(array $result): void
    {
        self::assertSame(0, $result[0], $result[1]);
    }

    protected static function tenant(string $who): object
    {
        $row = self::$pdo->query('SELECT * FROM `' . self::$env['PLATFORM_DB_NAME'] . "`.tenants WHERE slug='" . self::slug($who) . "'")->fetch();
        self::assertNotFalse($row);
        return $row;
    }

    protected static function openVault(string $sealed): string
    {
        return self::command([PHP_BINARY, '-r', 'require "source/Platform/load.php"; echo \Source\Platform\Vault::open($argv[1]);', $sealed])[1];
    }

    protected static function get(string $who, string $path, string $cookie = ''): array
    {
        return self::http(self::domain($who), $path, $cookie !== '' ? ["Cookie: {$cookie}"] : []);
    }

    /** @return array{0:int,1:list<string>,2:string} */
    protected static function http(string $host, string $path, array $headers = [], ?array $form = null): array
    {
        $body = file_get_contents('http://127.0.0.1:' . self::$port . $path, false, stream_context_create(['http' => [
            'method' => $form === null ? 'GET' : 'POST', 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20,
            'header' => ["Host: {$host}:" . self::$port, ...($form === null ? [] : ['Content-Type: application/x-www-form-urlencoded']), ...$headers],
            'content' => $form === null ? '' : http_build_query($form),
        ]]));
        return [(int)explode(' ', $http_response_header[0])[1], $http_response_header, (string)$body];
    }

    protected static function cookie(array $headers): string
    {
        $found = '';
        foreach ($headers as $header) {
            if (preg_match('/^Set-Cookie: ((?:loja|painel)=[^;]+)/i', $header, $match)) {
                $found = $match[1];
            }
        }
        return $found;
    }

    protected static function fields(string $page): array
    {
        preg_match_all('/<input[^>]*type=["\']hidden["\'][^>]*>/', $page, $inputs);
        $fields = [];
        foreach ($inputs[0] as $input) {
            if (preg_match('/name=["\']([^"\']+)/', $input, $name) && preg_match('/value=["\']([^"\']*)/', $input, $value)) {
                $fields[$name[1]] = $value[1];
            }
        }
        return $fields;
    }
}
