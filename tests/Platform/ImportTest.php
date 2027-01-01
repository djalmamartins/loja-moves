<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use PDO;
use PHPUnit\Framework\Attributes\Depends;

/** Uma loja que rodava sozinha vem para a plataforma inteira, e a instalação de origem fica como estava. */
final class ImportTest extends PlatformCase
{
    private const KEY = 'chave-da-loja-de-origem-com-mais-de-32';

    private static string $folder;
    private static string $database;
    private static PDO $origin;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$database = self::$prefix . 'origem';
        self::$folder = sys_get_temp_dir() . '/' . self::$database;
        self::$pdo->exec('CREATE DATABASE `' . self::$database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        self::$origin = new PDO('mysql:host=' . CONF_DB_HOST . ';port=' . CONF_DB_PORT . ';charset=utf8mb4;dbname=' . self::$database, CONF_DB_USER, CONF_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        self::$origin->exec("SET time_zone='-03:00'");
        // Com o prefixo, valem mais que o banco do .env desta pasta, se houver um.
        self::ok(self::command([PHP_BINARY, 'service/commands/database-migrate.php', 'apply'], ['PLATFORM_DB_NAME' => '', 'MOVESOS_DB_HOST' => CONF_DB_HOST, 'MOVESOS_DB_PORT' => (string)CONF_DB_PORT, 'MOVESOS_DB_NAME' => self::$database, 'MOVESOS_DB_USER' => CONF_DB_USER, 'MOVESOS_DB_PASS' => CONF_DB_PASS]));

        foreach (['images/2026', 'images/cache', 'files', 'sessions'] as $name) {
            mkdir(self::$folder . "/storage/{$name}", 0755, true);
        }
        file_put_contents(self::$folder . '/storage/images/2026/foto.jpg', 'uma foto');
        file_put_contents(self::$folder . '/storage/images/2026/truque.php', '<?php');
        file_put_contents(self::$folder . '/storage/images/cache/foto.webp', 'refeita sozinha');
        file_put_contents(self::$folder . '/storage/sessions/sess_1', 'segredo');
        self::environment(self::KEY);

        $password = password_hash('senha-da-cliente', PASSWORD_DEFAULT);
        self::$origin->exec("UPDATE settings SET site_name='Loja antiga', site_domain_ssl='https://antiga.lab'");
        self::$origin->exec("INSERT INTO users (id, first_name, last_name, email, document, password, level, status) VALUES (7, 'Dona', 'Antiga', 'dona@example.com', '52998224725', '{$password}', 10, 'confirmed'), (9, 'Cliente', 'Fiel', 'cliente@example.com', '11144477735', '{$password}', 1, 'confirmed')");
        self::$origin->exec("INSERT INTO shop_products (id, name, slug, description, status, created_at) VALUES (31, 'Bermuda', 'bermuda', " . self::$origin->quote(self::description('https://antiga.lab', '/storage/images')) . ", 'active', '2026-02-03 04:05:06')");
        self::$origin->exec("INSERT INTO shop_orders (id, number, public_token, user_id, status, customer_name, subtotal, total) VALUES (55, 'P-55', '" . str_repeat('a', 40) . "', 9, 'paid', 'Cliente Fiel', 80, 80)");
        self::$origin->exec("INSERT INTO shop_order_items (order_id, product_id, name, sku, image, quantity, unit_price, total) VALUES (55, 31, 'Bermuda', 'B1', 'images/2026/foto.jpg', 1, 80, 80)");
        self::$origin->exec("INSERT INTO shop_home_versions (status, page, updated_at) VALUES ('published', " . self::$origin->quote(json_encode(['imagem' => 'https://antiga.lab/storage/images/2026/foto.jpg', 'fora' => 'https://cdn.example.com/storage/images/x.jpg'])) . ", '2026-02-03 04:05:06')");
        $sealed = self::command([PHP_BINARY, '-r', 'require "source/Services/Shop/Secrets.php"; echo \Source\Services\Shop\Secrets::seal($argv[1]);', '{"access_token":"TEST-1"}'], ['APP_KEY' => self::KEY])[1];
        self::$origin->exec("INSERT INTO shop_credentials (provider, payload) VALUES ('mercadopago', '{$sealed}')");
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        exec('rm -rf ' . escapeshellarg(self::$folder));
    }

    private static function environment(string $key): void
    {
        file_put_contents(self::$folder . '/.env', "APP_URL=http://antiga.lab\nAPP_KEY={$key}\nSTORE_PROFILE=nova-loja\nDB_HOST=" . CONF_DB_HOST . "\nDB_PORT=" . CONF_DB_PORT . "\nDB_NAME=" . self::$database . "\nDB_USER=" . CONF_DB_USER . "\nDB_PASS=" . CONF_DB_PASS . "\n");
    }

    private static function description(string $site, string $images): string
    {
        return "<img src=\"{$site}{$images}/2026/foto.jpg\"><img src='{$images}/2026/foto.jpg'><a href=\"{$site}/ofertas\">Veja em {$site}.</a> https://cdn.example.com/storage/images/x.jpg https://antiga.lab.example.com/ contato@antiga.lab";
    }

    private static function bring(string ...$more): array
    {
        return self::platform('trazer', '--loja=' . self::slug('antiga'), '--origem=' . self::$folder, '--endereco=' . self::domain('antiga') . ',' . self::domain('velha') . ',antiga-' . self::$tag . '.example.com', ...$more);
    }

    private static function leaves(string $why): void
    {
        self::assertSame(0, (int)self::central('SELECT COUNT(*) FROM tenants'), $why);
        self::assertSame([], self::$pdo->query("SHOW DATABASES LIKE '%loja\\_antiga%'")->fetchAll(), $why);
        self::assertDirectoryDoesNotExist(self::$root . '/storage/lojas/' . self::slug('antiga'), $why);
    }

    private static function fingerprint(): string
    {
        $sums = '';
        foreach (self::$origin->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $sums .= implode(':', self::$origin->query("CHECKSUM TABLE `{$table}`")->fetch(PDO::FETCH_NUM)) . "\n";
        }
        exec('cd ' . escapeshellarg(self::$folder) . ' && find . -type f -exec cksum {} + | sort', $files);
        return $sums . implode("\n", $files);
    }

    public function testRefusesBeforeTouchingAnything(): void
    {
        [$status, $output] = self::bring();
        self::assertSame(0, $status, $output);
        self::assertStringContainsString('Simulação: nada foi gravado', $output);
        self::assertStringContainsString('1 pedidos', $output);
        self::leaves('A simulação não cria nada.');

        self::environment('outra-chave-que-nao-abre-nada-daqui-000');
        [$status, $output] = self::bring('--aplicar');
        self::environment(self::KEY);
        self::assertSame(1, $status);
        self::assertStringContainsString('não abre os dados cifrados', $output);

        self::$origin->query("SELECT GET_LOCK('loja_worker_" . self::$database . "', 0)")->fetchAll();
        [$status, $output] = self::bring('--aplicar');
        self::$origin->query("SELECT RELEASE_LOCK('loja_worker_" . self::$database . "')")->fetchAll();
        self::assertSame(1, $status);
        self::assertStringContainsString('segundo plano da origem', $output);

        self::$origin->exec("INSERT INTO movesos_schema_migrations (migration, checksum, batch) VALUES ('99999999_futuro.sql', REPEAT('0', 64), 9)");
        [$status, $output] = self::bring('--aplicar');
        self::$origin->exec("DELETE FROM movesos_schema_migrations WHERE migration='99999999_futuro.sql'");
        self::assertSame(1, $status);
        self::assertStringContainsString('Atualize esta instalação', $output);
        self::leaves('Uma recusa não deixa nada.');

        // Uma falha no meio, depois do banco copiado: a pasta no lugar da foto impede a cópia do arquivo.
        mkdir(self::$root . '/storage/lojas/' . self::slug('antiga') . '/images/2026/foto.jpg', 0755, true);
        [$status, $output] = self::bring('--aplicar');
        self::assertSame(1, $status);
        self::assertStringContainsString('nada dela ficou na plataforma', $output);
        self::leaves('Uma falha no meio é desfeita.');
    }

    #[Depends('testRefusesBeforeTouchingAnything')]
    public function testBringsTheWholeStore(): void
    {
        // A origem está uma migração atrás.
        self::$origin->exec('ALTER TABLE shop_subscribers DROP COLUMN name');
        self::$origin->exec("DELETE FROM movesos_schema_migrations WHERE migration='20261231_016_subscriber_name.sql'");
        $before = self::fingerprint();
        self::ok(self::bring('--aplicar'));
        self::assertSame($before, self::fingerprint(), 'A origem fica como estava.');

        $shop = self::tenant('antiga');
        self::assertSame(['active', 'Loja antiga', 'nova-loja', 'dona@example.com', null, null, null], [$shop->status, $shop->name, $shop->profile, $shop->owner_email, $shop->trial_ends_on, $shop->paid_until, $shop->plan_id]);
        $db = $shop->db_name;
        foreach (self::$origin->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $extra = $table === 'movesos_schema_migrations' ? 1 : 0;
            self::assertSame((int)self::$origin->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() + $extra, (int)self::$pdo->query("SELECT COUNT(*) FROM `{$db}`.`{$table}`")->fetchColumn(), $table);
        }
        $url = 'http://' . self::domain('antiga');
        $images = '/storage/lojas/' . self::slug('antiga') . '/images';
        self::assertSame(self::description($url, $images), self::$pdo->query("SELECT description FROM `{$db}`.shop_products WHERE id=31")->fetchColumn());
        self::assertSame(['imagem' => "{$url}{$images}/2026/foto.jpg", 'fora' => 'https://cdn.example.com/storage/images/x.jpg'], json_decode(self::$pdo->query("SELECT page FROM `{$db}`.shop_home_versions")->fetchColumn(), true));
        self::assertSame(['1', 'P-55'], [(string)self::$pdo->query("SELECT COUNT(*) FROM `{$db}`.shop_products WHERE created_at='2026-02-03 04:05:06'")->fetchColumn(), self::$pdo->query("SELECT number FROM `{$db}`.shop_orders WHERE id=55")->fetchColumn()]);
        self::assertStringContainsString('TEST-1', self::command([PHP_BINARY, '-r', 'require "vendor/autoload.php"; echo json_encode(\Source\Services\Shop\Secrets::get("mercadopago"));'], ['LOJA' => self::slug('antiga')])[1]);
        self::assertStringContainsString('name', implode(',', self::$pdo->query("SHOW COLUMNS FROM `{$db}`.shop_subscribers")->fetchAll(PDO::FETCH_COLUMN)));

        $storage = self::$root . '/storage/lojas/' . self::slug('antiga');
        self::assertFileExists("{$storage}/images/2026/foto.jpg");
        foreach (['images/2026/truque.php', 'images/cache/foto.webp', 'sessions/sess_1'] as $left) {
            self::assertFileDoesNotExist("{$storage}/{$left}");
        }
        self::assertSame([200, 'uma foto'], [self::get('antiga', "{$images}/2026/foto.jpg")[0], self::get('antiga', "{$images}/2026/foto.jpg")[2]]);
        [$status, $headers] = self::get('velha', '/ofertas');
        self::assertSame(301, $status);
        self::assertStringContainsString("Location: {$url}:" . self::$port . '/ofertas', implode("\n", $headers));

        // Quem já tinha senha entra com a mesma.
        [, $headers, $page] = self::get('antiga', '/painel/login');
        $cookie = self::cookie($headers);
        [, $headers] = self::http(self::domain('antiga'), '/painel/login', ["Cookie: {$cookie}", 'X-Requested-With: XMLHttpRequest'], self::fields($page) + ['email' => 'dona@example.com', 'password' => 'senha-da-cliente']);
        self::assertSame(200, self::get('antiga', '/painel/dash', self::cookie($headers) ?: $cookie)[0]);

        [$status, $output] = self::bring('--aplicar');
        self::assertSame(1, $status);
        self::assertStringContainsString('Já existe uma loja', $output);
    }

    #[Depends('testBringsTheWholeStore')]
    public function testGoesBackOnlyWhenNothingIsLost(): void
    {
        $before = self::fingerprint();
        $slug = '--loja=' . self::slug('antiga');
        [$status, $output] = self::platform('retirar', $slug, '--aplicar');
        self::assertSame(1, $status);
        self::assertStringContainsString('esteja suspensa', $output);

        self::ok(self::platform('suspender', $slug));
        $db = self::tenant('antiga')->db_name;
        self::$pdo->exec("INSERT INTO `{$db}`.shop_orders (number, public_token, customer_name, subtotal, total, created_at) VALUES ('P-56', REPEAT('b', 40), 'Nova', 10, 10, DATE_ADD(NOW(), INTERVAL 1 MINUTE))");
        [$status, $output] = self::platform('retirar', $slug, '--aplicar');
        self::assertSame(1, $status);
        self::assertStringContainsString('só existem aqui', $output);
        self::$pdo->exec("DELETE FROM `{$db}`.shop_orders WHERE number='P-56'");

        self::ok(self::platform('retirar', $slug));
        self::assertSame(1, (int)self::central('SELECT COUNT(*) FROM tenants'), 'Sem --aplicar, só mostra.');
        self::ok(self::platform('retirar', $slug, '--aplicar'));
        self::leaves('Nada da cópia sobra.');
        self::assertSame($before, self::fingerprint());
        self::ok(self::bring('--aplicar'));

        // Uma loja que nasceu na plataforma não tem para onde voltar.
        self::ok(self::create('ana'));
        self::$pdo->exec('UPDATE `' . self::$env['PLATFORM_DB_NAME'] . "`.tenants SET trial_ends_on=CURDATE() WHERE slug='" . self::slug('ana') . "'");
        self::ok(self::platform('sem-cobranca', '--loja=' . self::slug('ana')));
        self::assertNull(self::tenant('ana')->trial_ends_on);
        self::ok(self::platform('suspender', '--loja=' . self::slug('ana')));
        [$status, $output] = self::platform('retirar', '--loja=' . self::slug('ana'), '--aplicar');
        self::assertSame(1, $status);
        self::assertStringContainsString('não veio de outra', $output);
    }
}
