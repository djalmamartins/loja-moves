<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use PDO;

/**
 * Várias lojas na mesma instalação: uma nunca alcança a outra.
 *
 * Cria duas lojas de verdade, pelo comando da plataforma, e tenta passar de uma para a outra por endereço, sessão,
 * banco, chave e arquivo. Precisa de um usuário de banco que possa criar bancos e usuários; sem ele, é pulado.
 */
final class IsolationTest extends PlatformCase
{
    protected const SHOPS = ['ana' => 'pet-shop', 'beto' => 'tecnologia'];

    public function testEachAddressOpensOnlyItsOwnStore(): void
    {
        [$status, , $ana] = self::get('ana', '/');
        self::assertSame(200, $status);
        self::assertStringContainsString('<title>Loja de ana', $ana);
        self::assertStringContainsString('Loja de beto', self::get('beto', '/')[2]);
        self::assertStringNotContainsString('Loja de beto', $ana);
    }

    public function testEachStoreDrawsAndKeepsItsOwnPhotoSizes(): void
    {
        $ana = self::tenant('ana')->db_name;
        self::$pdo->exec("INSERT INTO `{$ana}`.shop_products (id, name, slug, status) VALUES (900, 'Com foto', 'com-foto', 'active')");
        self::$pdo->exec("INSERT INTO `{$ana}`.shop_variants (product_id, sku, price, stock) VALUES (900, 'FOTO-1', 10, 5)");
        self::$pdo->exec("INSERT INTO `{$ana}`.shop_product_images (product_id, path) VALUES (900, 'images/foto.jpg')");
        imagejpeg(imagecreatetruecolor(1200, 1200), self::$root . '/storage/lojas/' . self::slug('ana') . '/images/foto.jpg');

        self::assertSame(1, preg_match('~/foto/\d+x\d+/[a-f0-9]{24}/[\w-]+\.webp~', self::get('ana', '/produto/com-foto')[2], $found), 'A página oferece tamanhos a desenhar.');
        $made = static fn (string $who): int => count(glob(self::$root . '/storage/lojas/' . self::slug($who) . '/images/cache/*.webp') ?: []);
        [$ana, $beto] = [$made('ana'), $made('beto')];

        [$status, , $photo] = self::get('ana', $found[0]);
        self::assertSame(200, $status);
        self::assertSame('image/webp', getimagesizefromstring($photo)['mime'] ?? '');
        self::assertSame($ana + 1, $made('ana'));

        // A assinatura é da chave de cada loja: o endereço de uma não serve na outra.
        self::assertSame(404, self::get('beto', $found[0])[0]);
        self::assertSame($beto, $made('beto'));
    }

    public function testAnUnknownAddressOpensNoStore(): void
    {
        foreach (['ninguem.lab', '127.0.0.1', 'localhost', self::domain('ana') . '.evil.lab', '../' . self::domain('ana')] as $host) {
            [$status, , $body] = self::http($host, '/');
            self::assertSame(404, $status, $host);
            self::assertStringNotContainsString('Loja de', $body, $host);
        }
    }

    public function testStoresStayOpenBetweenTheNewCodeAndTheDatabaseUpdate(): void
    {
        // As colunas da última migração da plataforma ainda não existem nesse intervalo.
        self::central('SELECT 1');
        $extra = ['extra_space', 'gift_space', 'space_used'];
        try {
            self::$pdo->exec('ALTER TABLE plans RENAME COLUMN max_space TO later_max_space');
            foreach ($extra as $column) {
                self::$pdo->exec("ALTER TABLE tenants RENAME COLUMN {$column} TO later_{$column}");
            }
            self::assertStringContainsString('<title>Loja de ana', self::get('ana', '/')[2]);
            self::assertSame(200, self::get('beto', '/painel/login')[0]);
        } finally {
            self::$pdo->exec('ALTER TABLE plans RENAME COLUMN later_max_space TO max_space');
            foreach ($extra as $column) {
                self::$pdo->exec("ALTER TABLE tenants RENAME COLUMN later_{$column} TO {$column}");
            }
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

    public function testARequestAlreadyOnItsWayDoesNotUndoTheLogin(): void
    {
        [, $headers, $page] = self::get('ana', '/painel/login');
        $old = self::cookie($headers);
        [, $headers] = self::http(self::domain('ana'), '/painel/login', ["Cookie: {$old}", 'X-Requested-With: XMLHttpRequest'], self::fields($page) + ['email' => 'ana@example.com', 'password' => 'senha-de-ana-1']);
        $new = self::cookie($headers);
        self::assertNotSame('', $new);
        self::assertNotSame($old, $new);

        // Saiu antes do login e chegou depois, ainda com o número antigo.
        [$status, $headers] = self::get('ana', '/painel/dash', $old);
        self::assertSame(302, $status, 'O número antigo não dá acesso.');
        self::assertSame('', self::cookie($headers), 'Um número novo aqui apagaria o do login no navegador.');
        self::assertSame(200, self::get('ana', '/painel/dash', $new)[0]);
    }

    public function testAMissingFileDoesNotOpenASession(): void
    {
        foreach (['/favicon.ico', '/storage/images/nao-existe.webp'] as $path) {
            [$status, $headers] = self::get('ana', $path);
            self::assertSame(404, $status, $path);
            self::assertStringNotContainsString('Set-Cookie', implode("\n", $headers), $path);
        }
        self::assertNotSame('', self::cookie(self::get('ana', '/nao-existe')[1]), 'A página de erro continua com sessão.');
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
        foreach (['medias', 'temp'] as $place) {
            @mkdir(self::$root . "{$folder}/{$place}/reels", 0755, true);
            file_put_contents(self::$root . "{$folder}/{$place}/reels/praia.mp4", 'video-da-ana');
        }
        self::assertSame([200, 404], [self::get('ana', "{$folder}/medias/reels/praia.mp4")[0], self::get('beto', "{$folder}/medias/reels/praia.mp4")[0]]);
        self::assertSame(404, self::get('ana', "{$folder}/temp/reels/praia.mp4")[0], 'Um envio pela metade não sai pelo navegador.');
        file_put_contents(self::$root . "{$folder}/sessions/sess_teste", 'segredo-da-sessao');
        self::assertStringNotContainsString('segredo-da-sessao', self::get('ana', "{$folder}/sessions/sess_teste")[2]);
        [, $where] = self::command([PHP_BINARY, '-r', 'require "vendor/autoload.php"; echo CONF_UPLOAD_DIR, " ", CONF_IMAGE_CACHE;'], ['LOJA' => self::slug('ana')]);
        self::assertSame(ltrim($folder, '/') . ' ' . ltrim($folder, '/') . '/images/cache', $where);
    }

    public function testTheInstagramReturnGoesOnlyToTheStoreThatAsked(): void
    {
        $console = self::$env['PLATFORM_HOST'];
        $state = self::slug('ana') . '.' . str_repeat('a', 32);
        [$status, $headers] = self::http($console, "/instagram/retorno?code=abc&state={$state}");
        self::assertSame(303, $status);
        self::assertContains('Location: http://' . self::domain('ana') . "/painel/loja/instagram/retorno?code=abc&state={$state}", $headers);
        foreach (['', 'state=outro.com.x', 'state=loja-que-nao-existe.x', 'state[]=x'] as $query) {
            self::assertSame(404, self::http($console, "/instagram/retorno?code=abc&{$query}")[0], $query);
        }
        // Sem entrar no painel da loja, o retorno não conecta nada.
        self::assertStringContainsString('/painel', implode(' ', preg_grep('/^Location:/', self::get('ana', "/painel/loja/instagram/retorno?code=abc&state={$state}")[1])));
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
}
