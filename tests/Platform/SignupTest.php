<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use PHPUnit\Framework\Attributes\Depends;

/** O lojista cria a própria loja: só depois de provar o e-mail, uma vez por pessoa, e o teste acaba no dia certo. */
final class SignupTest extends PlatformCase
{
    private static string $mail;
    /** @var resource */
    private static $smtp;

    public static function setUpBeforeClass(): void
    {
        self::$mail = sys_get_temp_dir() . '/moveshop-mail-' . bin2hex(random_bytes(4));
        mkdir(self::$mail);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$smtp = proc_open([PHP_BINARY, __DIR__ . '/smtp.php', $port, self::$mail], [], $pipes);
        foreach (['HOST' => '127.0.0.1', 'PORT' => $port, 'SECURE' => 'none', 'FROM' => 'moveshop@example.com'] as $key => $value) {
            putenv("PLATFORM_MAIL_{$key}={$value}");
        }
        parent::setUpBeforeClass();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        proc_terminate(self::$smtp);
        array_map('unlink', glob(self::$mail . '/*') ?: []);
        rmdir(self::$mail);
        foreach (['HOST', 'PORT', 'SECURE', 'FROM'] as $key) {
            putenv("PLATFORM_MAIL_{$key}");
        }
    }

    public function testThePageStaysClosedUntilMovesOpensIt(): void
    {
        self::assertSame(503, self::visit('/')[0]);
        self::assertSame(503, self::signup('fechada')[0]);
        // Aberta sem os dias de teste, também não vale.
        self::$pdo->exec('UPDATE `' . self::$env['PLATFORM_DB_NAME'] . '`.platform_settings SET signup_open=1');
        self::assertSame(503, self::visit('/')[0]);
        self::assertSame(0, (int)self::central('SELECT COUNT(*) FROM signups'));
        self::$pdo->exec("UPDATE platform_settings SET trial_days=14, contact='contato@example.com', terms_url='https://example.com/t', privacy_url='https://example.com/p'");
        self::assertSame(200, self::visit('/')[0]);
    }

    #[Depends('testThePageStaysClosedUntilMovesOpensIt')]
    public function testOnlyWhoGotTheMailCreatesTheStore(): void
    {
        self::assertContains('Location: /enviado', self::signup('ana')[1]);
        self::assertStringNotContainsString('52998224725', (string)json_encode(self::$pdo->query('SELECT * FROM signups')->fetchAll()));
        $link = self::mailed(1);
        self::assertStringNotContainsString(substr($link, -64), (string)json_encode(self::$pdo->query('SELECT * FROM signups')->fetchAll()));

        // Abrir o link, como fazem os antivírus, não cria nada.
        self::assertSame(200, self::visit($link)[0]);
        self::ok(self::platform('atender'));
        self::assertSame(404, self::get('ana', '/')[0]);

        $sent = self::visit($link, ['slug' => self::slug('ana')]);
        self::assertSame(303, $sent[0], $sent[2]);
        self::ok(self::platform('atender'));
        self::assertSame(200, self::http(self::slug('ana') . '.' . self::$tag . '.lab', '/')[0]);
        $code = substr($link, -64);
        self::assertStringContainsString('/conta/nova-senha/', self::visit("/loja/{$code}")[2]);
        self::assertSame('14', (string)self::central('SELECT DATEDIFF(trial_ends_on, CURDATE()) FROM tenants'));
        self::assertNull(self::central('SELECT payload FROM signups'));
        self::assertNull(self::central('SELECT result FROM tenant_requests'), 'O link é do lojista, não da equipe.');
        self::assertCount(2, glob(self::$mail . '/*'));
    }

    #[Depends('testOnlyWhoGotTheMailCreatesTheStore')]
    public function testAPersonTriesOnlyOnceAndAnAddressHasOneOwner(): void
    {
        self::assertSame(422, self::signup('ana', ['email' => 'outra@example.com'])[0], 'Endereço em uso.');
        self::signup('beto', ['email' => 'outra@example.com']);
        self::assertStringContainsString('outro teste', self::visit(self::mailed(3), ['slug' => self::slug('beto')])[2]);

        // Dois pedem o mesmo endereço; o segundo escolhe outro na confirmação.
        self::signup('caio', ['email' => 'caio@example.com', 'cpf' => '11144477735']);
        self::signup('caio', ['email' => 'duda@example.com', 'cpf' => '39053344705']);
        [$caio, $duda] = [self::mailed(4), self::mailed(5)];
        self::assertSame(303, self::visit($caio, ['slug' => self::slug('caio')])[0]);
        self::assertStringContainsString('já está em uso', self::visit($duda, ['slug' => self::slug('caio')])[2]);
        self::assertSame(303, self::visit($duda, ['slug' => self::slug('duda')])[0]);
        self::ok(self::platform('atender'));
        self::assertSame(3, (int)self::central("SELECT COUNT(*) FROM tenants WHERE status='active'"));
    }

    #[Depends('testThePageStaysClosedUntilMovesOpensIt')]
    public function testOldLinksRobotsAndExcessAreRefused(): void
    {
        $count = (int)self::central('SELECT COUNT(*) FROM signups');
        self::assertSame(303, self::signup('robo', ['site' => 'http://spam.example'])[0]);
        foreach ([['terms' => ''], ['cpf' => '12345678900'], ['layout' => 'nao-existe'], ['slug' => 'painel']] as $wrong) {
            self::assertSame(422, self::signup('erro', $wrong)[0], (string)key($wrong));
        }
        self::assertSame($count, (int)self::central('SELECT COUNT(*) FROM signups'));

        foreach ([303, 303, 303, 422] as $status) {
            self::assertSame($status, self::signup('velho', ['email' => 'velho@example.com'])[0]);
        }
        self::ok(self::platform('atender'));
        $mails = glob(self::$mail . '/*');
        $link = self::link(end($mails));
        self::assertSame(200, self::visit($link)[0]);
        self::$pdo->exec("UPDATE signups SET created_at=DATE_SUB(created_at, INTERVAL 25 HOUR) WHERE email='velho@example.com'");
        self::assertSame(404, self::visit($link, ['slug' => self::slug('velho')])[0]);
        self::$pdo->exec("UPDATE signups SET created_at=DATE_SUB(created_at, INTERVAL 7 DAY) WHERE email='velho@example.com'");
        self::ok(self::platform('atender'));
        self::assertSame(0, (int)self::central("SELECT COUNT(*) FROM signups WHERE email='velho@example.com'"));
    }

    #[Depends('testOnlyWhoGotTheMailCreatesTheStore')]
    public function testTheTrialEndsAndOnlyMovesBringsTheStoreBack(): void
    {
        $slug = self::slug('ana');
        $host = "{$slug}." . self::$tag . '.lab';
        self::$pdo->exec("UPDATE tenants SET trial_ends_on=CURDATE(), trial_notice=1 WHERE slug='{$slug}'");
        self::ok(self::platform('atender'));
        self::assertSame(200, self::http($host, '/')[0], 'O último dia ainda vale.');

        $before = count(glob(self::$mail . '/*'));
        self::$pdo->exec("UPDATE tenants SET trial_ends_on=DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE slug='{$slug}'");
        self::ok(self::platform('atender'));
        self::ok(self::platform('atender'));
        self::assertSame(503, self::http($host, '/')[0]);
        self::assertCount($before + 1, glob(self::$mail . '/*'), 'Um aviso só.');
        self::assertNotSame(0, self::platform('reativar', "--loja={$slug}")[0]);
        self::$pdo->exec("UPDATE tenants SET trial_ends_on=NULL WHERE slug='{$slug}'");
        self::ok(self::platform('reativar', "--loja={$slug}"));
        self::assertSame(200, self::http($host, '/')[0]);
    }

    #[Depends('testThePageStaysClosedUntilMovesOpensIt')]
    public function testACreationThatFailsWaitsForTheTeamAndThenFinishes(): void
    {
        $database = self::$prefix . str_replace('-', '_', self::slug('eva'));
        self::$pdo->exec("CREATE DATABASE `{$database}`");
        self::signup('eva', ['email' => 'eva@example.com', 'cpf' => '15350946056']);
        self::ok(self::platform('atender'));
        $mails = glob(self::$mail . '/*');
        $link = self::link(end($mails));
        self::assertSame(303, self::visit($link, ['slug' => self::slug('eva')])[0]);
        self::ok(self::platform('atender'));
        $page = '/loja/' . substr($link, -64);
        self::assertStringContainsString('contato@example.com', self::visit($page)[2]);
        self::assertStringNotContainsString($database, self::visit($page)[2], 'O motivo interno fica com a equipe.');

        self::$pdo->exec("DROP DATABASE `{$database}`");
        self::$pdo->exec('UPDATE `' . self::$env['PLATFORM_DB_NAME'] . "`.tenant_requests SET status='pending' WHERE status='failed'");
        self::ok(self::platform('atender'));
        self::assertStringContainsString('/conta/nova-senha/', self::visit($page)[2]);
    }

    public function testThePublicPageReachesAlmostNothing(): void
    {
        self::denies(self::screen('cadastro'), ['SELECT owner_email FROM tenants', 'SELECT db_pass FROM tenants', 'SELECT * FROM platform_admins', 'SELECT * FROM tenant_requests', 'DELETE FROM signups', 'UPDATE platform_settings SET signup_open=1', "UPDATE tenants SET status='active'", 'SELECT * FROM mysql.user']);
    }

    /** @param array<string,string> $change */
    private static function signup(string $who, array $change = []): array
    {
        return self::visit('/', $change + ['name' => "Loja de {$who}", 'slug' => self::slug($who), 'email' => "{$who}@example.com", 'cpf' => '529.982.247-25', 'layout' => 'pet-shop', 'terms' => '1']);
    }

    private static function visit(string $path, ?array $form = null): array
    {
        return self::http(self::$env['PLATFORM_SIGNUP_HOST'], $path, [], $form);
    }

    private static function mailed(int $number): string
    {
        self::ok(self::platform('atender'));
        return self::link(sprintf('%s/%03d.eml', self::$mail, $number));
    }

    private static function link(string $file): string
    {
        self::assertFileExists($file);
        self::assertSame(1, preg_match('~/confirmar/[0-9a-f]{64}~', quoted_printable_decode((string)file_get_contents($file)), $match));
        return $match[0];
    }
}
