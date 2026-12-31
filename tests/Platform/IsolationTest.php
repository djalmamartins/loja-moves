<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Várias lojas na mesma instalação: uma nunca alcança a outra.
 *
 * Cria duas lojas de verdade, pelo comando da plataforma, e tenta passar de uma para a outra por endereço, sessão,
 * banco, chave e arquivo. Precisa de um usuário de banco que possa criar bancos e usuários; sem ele, é pulado.
 */
final class IsolationTest extends TestCase
{
    private const CPF = ['ana' => '52998224725', 'beto' => '11144477735'];

    private static string $root;
    private static string $tag;
    private static string $prefix;
    private static array $env;
    private static ?PDO $pdo = null;
    /** @var resource|null */
    private static $server = null;
    private static int $port;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        self::$tag = bin2hex(random_bytes(3));
        self::$prefix = 'mst' . self::$tag . '_';
        $pdo = new PDO('mysql:host=' . CONF_DB_HOST . ';port=' . CONF_DB_PORT, CONF_DB_USER, CONF_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ]);
        if (!preg_grep('/^GRANT (ALL PRIVILEGES|.*CREATE USER.*) ON \*\.\*.*WITH GRANT OPTION/', $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN))) {
            self::markTestSkipped('O usuário de testes não pode criar bancos e usuários.');
        }
        self::$pdo = $pdo;
        self::$env = [
            'MOVESOS_ENV' => 'local', 'PLATFORM_DB_NAME' => self::$prefix . 'central', 'PLATFORM_DB_PREFIX' => self::$prefix, 'PLATFORM_DB_USER' => self::$prefix . 'leitura',
            'PLATFORM_DB_PASS' => bin2hex(random_bytes(12)), 'PLATFORM_KEY' => bin2hex(random_bytes(32)), 'PLATFORM_SCHEME' => 'http', 'PLATFORM_DB_HOST' => CONF_DB_HOST, 'PLATFORM_DB_PORT' => (string)CONF_DB_PORT,
        ] + array_diff_key(getenv(), ['LOJA' => 1, 'APP_KEY' => 1, 'APP_URL' => 1, 'STORE_PROFILE' => 1]);
        self::ok(self::platform('preparar'));
        foreach (['ana' => 'pet-shop', 'beto' => 'tecnologia'] as $who => $model) {
            self::ok(self::create($who, ["--modelo={$model}"]));
        }
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int)substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, '-t', self::$root, self::$root . '/service/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, self::$root, self::$env);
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

    public function testEachAddressOpensOnlyItsOwnStore(): void
    {
        [$status, , $ana] = self::get('ana', '/');
        self::assertSame(200, $status);
        self::assertStringContainsString('<title>Loja de ana', $ana);
        self::assertStringContainsString('Loja de beto', self::get('beto', '/')[2]);
        self::assertStringNotContainsString('Loja de beto', $ana);
    }

    public function testAnUnknownAddressOpensNoStore(): void
    {
        foreach (['ninguem.lab', '127.0.0.1', 'localhost', self::domain('ana') . '.evil.lab', '../' . self::domain('ana')] as $host) {
            [$status, , $body] = self::http($host, '/');
            self::assertSame(404, $status, $host);
            self::assertStringNotContainsString('Loja de', $body, $host);
        }
    }

    public function testASessionFromOneStoreIsWorthNothingInAnother(): void
    {
        [, $headers, $page] = self::get('ana', '/painel/login');
        $cookie = self::cookie($headers);
        [, $headers] = self::http(self::domain('ana'), '/painel/login', ['Cookie: ' . $cookie, 'X-Requested-With: XMLHttpRequest'], self::fields($page) + ['email' => 'ana@example.com', 'password' => 'senha-de-ana-1']);
        $cookie = self::cookie($headers) ?: $cookie;
        self::assertSame(200, self::get('ana', '/painel/dash', $cookie)[0], 'A dona entra na própria loja.');

        // As duas donas têm o mesmo número de usuário, cada uma no seu banco. É o caso em que uma sessão comum vazaria.
        [$status, $headers] = self::get('beto', '/painel/dash', $cookie);
        self::assertSame(302, $status);
        self::assertStringContainsString('/painel/login', implode("\n", $headers));
    }

    public function testTheDatabaseUserOfOneStoreCannotReachAnother(): void
    {
        [$ana, $beto] = [self::tenant('ana'), self::tenant('beto')];
        // Um banco que só o curinga do GRANT confundiria com o da Ana.
        $neighbour = str_replace('loja_ana', 'lojaXana', $ana->db_name);
        self::assertNotSame($ana->db_name, $neighbour);
        self::$pdo->exec("CREATE DATABASE `{$neighbour}`");
        $own = new PDO('mysql:host=' . CONF_DB_HOST . ';port=' . CONF_DB_PORT . ";dbname={$ana->db_name}", $ana->db_user, self::openVault($ana->db_pass), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        self::assertSame('1', (string)$own->query('SELECT COUNT(*) FROM users')->fetchColumn());
        foreach (["SELECT * FROM `{$beto->db_name}`.users", 'SELECT * FROM `' . self::$env['PLATFORM_DB_NAME'] . '`.tenants', "CREATE TABLE `{$neighbour}`.x (id INT)", 'SELECT * FROM mysql.user'] as $sql) {
            try {
                $own->query($sql);
                self::fail("Devia ser negado: {$sql}");
            } catch (\PDOException $exception) {
                self::assertContains((int)$exception->errorInfo[1], [1044, 1142], $sql);
            }
        }
    }

    public function testTheSiteUserOnlyReadsTheRegister(): void
    {
        $reader = new PDO('mysql:host=' . CONF_DB_HOST . ';port=' . CONF_DB_PORT . ';dbname=' . self::$env['PLATFORM_DB_NAME'], self::$env['PLATFORM_DB_USER'], self::$env['PLATFORM_DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        self::assertGreaterThanOrEqual(2, (int)$reader->query('SELECT COUNT(*) FROM tenants')->fetchColumn());
        $this->expectException(\PDOException::class);
        $reader->exec("UPDATE tenants SET status='active'");
    }

    public function testEachStoreHasItsOwnSealedKeyAndPassword(): void
    {
        [$ana, $beto] = [self::tenant('ana'), self::tenant('beto')];
        self::assertNotSame(self::openVault($ana->app_key), self::openVault($beto->app_key));
        self::assertNotSame(self::openVault($ana->db_pass), self::openVault($beto->db_pass));
        self::assertStringNotContainsString(self::openVault($ana->db_pass), json_encode($ana));
        self::assertNotSame($ana->db_user, $beto->db_user);

        $seal = 'require "vendor/autoload.php"; echo \Source\Services\Shop\Secrets::seal("token-da-ana");';
        [, $sealed] = self::command([PHP_BINARY, '-r', $seal], ['LOJA' => self::slug('ana')]);
        $open = 'require "vendor/autoload.php"; try { echo \Source\Services\Shop\Secrets::unseal($argv[1]); } catch (RuntimeException) { echo "fechado"; }';
        self::assertSame('token-da-ana', self::command([PHP_BINARY, '-r', $open, $sealed], ['LOJA' => self::slug('ana')])[1]);
        self::assertSame('fechado', self::command([PHP_BINARY, '-r', $open, $sealed], ['LOJA' => self::slug('beto')])[1]);
    }

    public function testFilesLeaveOnlyByTheAddressOfTheirStore(): void
    {
        $folder = '/storage/lojas/' . self::slug('ana');
        self::assertSame(200, self::get('ana', "{$folder}/images/marca/logo.svg")[0]);
        self::assertSame(404, self::get('beto', "{$folder}/images/marca/logo.svg")[0]);
        file_put_contents(self::$root . "{$folder}/sessions/sess_teste", 'segredo-da-sessao');
        self::assertStringNotContainsString('segredo-da-sessao', self::get('ana', "{$folder}/sessions/sess_teste")[2]);
        [, $where] = self::command([PHP_BINARY, '-r', 'require "vendor/autoload.php"; echo CONF_UPLOAD_DIR, " ", CONF_IMAGE_CACHE;'], ['LOJA' => self::slug('ana')]);
        self::assertSame(ltrim($folder, '/') . ' ' . ltrim($folder, '/') . '/images/cache', $where);
    }

    public function testACommandWithoutAStoreStops(): void
    {
        foreach (['service/commands/database-migrate.php', 'service/workers/shop.php', 'service/commands/two-step-off.php'] as $script) {
            [$code, $output] = self::command([PHP_BINARY, $script]);
            self::assertNotSame(0, $code, $script);
            self::assertStringContainsString('LOJA=', $output, $script);
        }
    }

    public function testASuspendedStoreClosesAloneAndComesBack(): void
    {
        self::ok(self::platform('suspender', '--loja=' . self::slug('beto')));
        try {
            foreach (['/', '/painel/login', '/carrinho'] as $path) {
                self::assertSame(503, self::get('beto', $path)[0], $path);
            }
            self::assertSame(200, self::get('ana', '/')[0]);
            // O aviso de pagamento chega à loja, que recusa este por não ter assinatura.
            self::assertSame(401, self::http(self::domain('beto'), '/webhooks/mercadopago', [], ['x' => '1'])[0]);
            self::ok(self::command([PHP_BINARY, 'service/workers/plataforma.php']));
        } finally {
            self::ok(self::platform('reativar', '--loja=' . self::slug('beto')));
        }
        self::assertSame(200, self::get('beto', '/')[0]);
    }

    public function testASecondAddressLeadsToTheMainOne(): void
    {
        $other = 'www.' . self::domain('ana');
        self::ok(self::platform('endereco', '--loja=' . self::slug('ana'), "--endereco={$other}"));
        [$status, $headers] = self::http($other, '/ofertas?pagina=2');
        self::assertSame(301, $status);
        self::assertContains('Location: http://' . self::domain('ana') . ':' . self::$port . '/ofertas?pagina=2', $headers);
        self::assertNotSame(0, self::platform('endereco', '--loja=' . self::slug('beto'), "--endereco={$other}")[0], 'Um endereço é de uma loja só.');
    }

    public function testCreationRefusesWhatIsTakenOrReserved(): void
    {
        self::assertNotSame(0, self::create('ana')[0]);
        foreach (['--loja=painel', '--loja=Com_Erro', "--loja=x'y"] as $slug) {
            self::assertNotSame(0, self::platform('criar', $slug, '--nome=X', '--endereco=livre-' . self::$tag . '.lab', '--email=x@example.com', '--cpf=52998224725')[0], $slug);
        }
        // Um banco que já existia nunca é aproveitado.
        self::$pdo->exec('CREATE DATABASE `' . self::$prefix . 'antigo`');
        [$code, $output] = self::platform('criar', '--loja=antigo', '--nome=X', '--endereco=livre-' . self::$tag . '.lab', '--email=x@example.com', '--cpf=52998224725');
        self::assertSame(1, $code);
        self::assertStringContainsString('já existe', $output);
        self::assertSame(404, self::http('livre-' . self::$tag . '.lab', '/')[0]);
    }

    public function testAHalfCreatedStoreStaysClosedUntilItIsFinished(): void
    {
        [$slug, $host] = ['loja-meio-' . self::$tag, "meio-" . self::$tag . '.lab'];
        $arguments = ["--loja={$slug}", '--nome=Meio', "--endereco={$host}", '--email=meio@example.com', '--cpf=52998224725'];
        [$code] = self::platform('criar', ...[...$arguments, '--modelo=nao-existe']);
        self::assertSame(1, $code);
        self::assertSame(503, self::http($host, '/')[0]);
        self::ok(self::platform('criar', ...$arguments));
        self::assertSame(200, self::http($host, '/')[0]);
        self::ok(self::platform('atualizar'));
    }

    private static function slug(string $who): string
    {
        return "loja-{$who}-" . self::$tag;
    }

    private static function domain(string $who): string
    {
        return "{$who}-" . self::$tag . '.lab';
    }

    /** @return array{0:int,1:string} */
    private static function create(string $who, array $more = []): array
    {
        return self::command([PHP_BINARY, 'service/commands/moveshop.php', 'criar', '--loja=' . self::slug($who), "--nome=Loja de {$who}", '--endereco=' . self::domain($who), "--email={$who}@example.com", '--cpf=' . self::CPF[$who], ...$more], ['ADMIN_PASSWORD' => "senha-de-{$who}-1"]);
    }

    /** @return array{0:int,1:string} */
    private static function platform(string ...$arguments): array
    {
        return self::command([PHP_BINARY, 'service/commands/moveshop.php', ...$arguments]);
    }

    /** @return array{0:int,1:string} código de saída e tudo o que foi escrito */
    private static function command(array $command, array $env = []): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, self::$root, $env + ['PLATFORM_ADMIN_USER' => CONF_DB_USER, 'PLATFORM_ADMIN_PASS' => CONF_DB_PASS] + self::$env);
        $output = stream_get_contents($pipes[1]);
        return [proc_close($process), $output];
    }

    private static function ok(array $result): void
    {
        self::assertSame(0, $result[0], $result[1]);
    }

    private static function tenant(string $who): object
    {
        $row = self::$pdo->query('SELECT * FROM `' . self::$env['PLATFORM_DB_NAME'] . "`.tenants WHERE slug='" . self::slug($who) . "'")->fetch();
        self::assertNotFalse($row);
        return $row;
    }

    private static function openVault(string $sealed): string
    {
        return self::command([PHP_BINARY, '-r', 'require "source/Platform/load.php"; echo \Source\Platform\Vault::open($argv[1]);', $sealed])[1];
    }

    private static function get(string $who, string $path, string $cookie = ''): array
    {
        return self::http(self::domain($who), $path, $cookie !== '' ? ["Cookie: {$cookie}"] : []);
    }

    /** @return array{0:int,1:list<string>,2:string} */
    private static function http(string $host, string $path, array $headers = [], ?array $form = null): array
    {
        $body = file_get_contents('http://127.0.0.1:' . self::$port . $path, false, stream_context_create(['http' => [
            'method' => $form === null ? 'GET' : 'POST', 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20,
            'header' => ["Host: {$host}:" . self::$port, ...($form === null ? [] : ['Content-Type: application/x-www-form-urlencoded']), ...$headers],
            'content' => $form === null ? '' : http_build_query($form),
        ]]));
        return [(int)explode(' ', $http_response_header[0])[1], $http_response_header, (string)$body];
    }

    private static function cookie(array $headers): string
    {
        $found = '';
        foreach ($headers as $header) {
            if (preg_match('/^Set-Cookie: (loja=[^;]+)/i', $header, $match)) {
                $found = $match[1];
            }
        }
        return $found;
    }

    private static function fields(string $page): array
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
