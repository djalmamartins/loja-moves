<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use PDO;
use PHPUnit\Framework\Attributes\Depends;
use Source\Support\Totp;

/** O painel da Moves: quem entra, o que a tela consegue fazer e o que nem ela alcança. */
final class ConsoleTest extends PlatformCase
{
    use Panel;

    public function testTheDoorAsksForPasswordAndPhone(): void
    {
        self::invite();
        foreach (['/', '/nova', '/planos', '/loja/qualquer', '/andamento'] as $path) {
            [$status, $headers] = self::http(self::host(), $path);
            self::assertSame(303, $status, $path);
            self::assertContains('Location: /entrar', $headers, $path);
        }
        self::visit('/entrar');
        self::send('/entrar', ['email' => self::EMAIL, 'password' => 'errada']);
        self::assertStringContainsString('não conferem', self::visit('/entrar')[2]);

        self::send('/entrar', ['email' => self::EMAIL, 'password' => self::$password]);
        self::assertContains('Location: /codigo', self::visit('/')[1], 'Só a senha não abre o painel.');
        preg_match('~<code>([A-Z2-7 ]+)</code>~', self::visit('/codigo')[2], $key);
        self::$key = str_replace(' ', '', $key[1]);
        self::send('/codigo', ['code' => '000000']);
        self::assertSame(303, self::visit('/')[0]);

        $code = Totp::code(self::$key, intdiv(time(), 30));
        self::send('/codigo', ['code' => $code]);
        self::assertSame(200, self::visit('/')[0]);

        // Outra pessoa, com a senha e o mesmo código já usado, não entra nem vê a chave do celular.
        $mine = [self::$jar, self::$csrf];
        [self::$jar, self::$csrf] = ['', ''];
        self::visit('/entrar');
        self::send('/entrar', ['email' => self::EMAIL, 'password' => self::$password]);
        $page = self::visit('/codigo');
        self::assertSame(200, $page[0]);
        self::assertStringNotContainsString('<code>', $page[2]);
        self::$pdo->exec('UPDATE `' . self::$env['PLATFORM_DB_NAME'] . '`.platform_admins SET last_login_at=NULL');
        self::send('/codigo', ['code' => $code]);
        self::assertSame(303, self::visit('/')[0]);
        [self::$jar, self::$csrf] = $mine;
    }

    #[Depends('testTheDoorAsksForPasswordAndPhone')]
    public function testAStoreIsBornFromTheScreen(): void
    {
        self::send('/planos', ['name' => 'Teste', 'price' => '1.099,90', 'max_products' => '1.500', 'max_space' => '1,5', 'ai_products' => '1.200', 'ai_chats' => '80', 'active' => '1']);
        $plans = self::visit('/planos')[2];
        self::assertStringContainsString('R$ 1.099,90', $plans);
        self::assertStringContainsString('1.500 produtos<br>Equipe sem limite<br>1,5 GB de espaço<br>1.200 textos com IA por mês<br>80 conversas com IA por mês', $plans);
        self::assertStringContainsString('<small>Nenhuma loja</small>', $plans);
        $form = ['name' => 'Loja <b>nova</b>', 'slug' => self::slug('tela'), 'host' => self::domain('tela'), 'email' => 'dona@example.com', 'cpf' => '529.982.247-25', 'model' => 'pet-shop', 'plan' => (string)self::central("SELECT id FROM plans WHERE name='Teste'")];
        foreach (['cpf' => '11111111111', 'slug' => 'painel', 'host' => self::host(), 'model' => 'nao-existe'] as $field => $wrong) {
            self::send('/nova', [$field => $wrong] + $form);
            self::assertStringContainsString('class="notice error"', self::visit('/nova')[2], $field);
        }
        self::assertSame(0, (int)self::central('SELECT COUNT(*) FROM tenant_requests'));

        self::send('/nova', $form);
        self::assertSame(404, self::get('tela', '/')[0], 'A tela só anota; quem cria é o comando.');
        self::assertStringNotContainsString('52998224725', (string)self::central('SELECT payload FROM tenant_requests'));
        self::ok(self::platform('atender'));
        self::assertSame('done', self::central('SELECT status FROM tenant_requests'));
        self::assertNull(self::central('SELECT payload FROM tenant_requests'));
        self::assertSame(200, self::get('tela', '/')[0]);
        self::assertSame(self::EMAIL, self::central("SELECT actor FROM tenant_events WHERE event='created'"));

        $list = self::visit('/')[2];
        self::assertStringContainsString('Loja &lt;b&gt;nova&lt;/b&gt;', $list);
        self::assertStringContainsString('R$ 1.099,90', $list);
    }

    #[Depends('testAStoreIsBornFromTheScreen')]
    public function testTheAccessLinkShowsOnceAndOpensOnlyThatStore(): void
    {
        $page = '/loja/' . self::slug('tela');
        self::send($page, ['action' => 'reveal']);
        self::assertSame(1, preg_match('~value="http://([^/"]+)(/conta/nova-senha/[0-9a-f]+)"~', self::visit($page)[2], $link));
        self::assertStringNotContainsString($link[2], self::visit($page)[2]);
        self::assertNull(self::central('SELECT result FROM tenant_requests'));
        self::assertSame(self::domain('tela'), $link[1]);

        [, $headers, $body] = self::get('tela', $link[2]);
        $cookie = self::cookie($headers);
        self::http(self::domain('tela'), $link[2], ["Cookie: {$cookie}", 'X-Requested-With: XMLHttpRequest'], self::fields($body) + ['password' => 'senha-da-dona-1', 'password_re' => 'senha-da-dona-1', 'password_confirm' => 'senha-da-dona-1']);
        [, $headers, $body] = self::get('tela', '/painel/login');
        $cookie = self::cookie($headers);
        [, $headers] = self::http(self::domain('tela'), '/painel/login', ["Cookie: {$cookie}", 'X-Requested-With: XMLHttpRequest'], self::fields($body) + ['email' => 'dona@example.com', 'password' => 'senha-da-dona-1']);
        self::assertSame(200, self::get('tela', '/painel/dash', self::cookie($headers) ?: $cookie)[0]);
    }

    #[Depends('testAStoreIsBornFromTheScreen')]
    public function testSuspendingFromTheScreenWaitsForTheCommand(): void
    {
        $page = '/loja/' . self::slug('tela');
        self::send($page, ['action' => 'suspend']);
        self::send($page, ['action' => 'suspend']);
        self::assertSame(1, (int)self::central("SELECT COUNT(*) FROM tenant_requests WHERE kind='suspend'"), 'Clique duplo vira um pedido só.');
        self::ok(self::platform('atender'));
        self::assertSame(503, self::get('tela', '/')[0]);
        self::send($page, ['action' => 'resume']);
        self::ok(self::platform('atender'));
        self::assertSame(200, self::get('tela', '/')[0]);
    }

    #[Depends('testAStoreIsBornFromTheScreen')]
    public function testTheTeamStretchesATrialOrMarksTheStoreAsHired(): void
    {
        $page = '/loja/' . self::slug('tela');
        $trial = 'SELECT trial_ends_on FROM tenants';
        self::send($page, ['action' => 'trial', 'date' => '2020-01-01']);
        self::assertNull(self::central($trial));
        $day = date('Y-m-d', strtotime('+10 days'));
        self::send($page, ['action' => 'trial', 'date' => $day]);
        self::assertSame($day, self::central($trial));
        self::assertStringContainsString('Teste até', self::visit('/')[2]);
        self::send($page, ['action' => 'hired']);
        self::assertNull(self::central($trial));

        self::send('/cadastro', ['signup_open' => '1', 'trial_days' => '7']);
        self::assertStringContainsString('continua fechado', self::visit('/cadastro')[2]);
        self::assertSame('0', (string)self::central('SELECT signup_open FROM platform_settings'));
    }

    #[Depends('testTheTeamStretchesATrialOrMarksTheStoreAsHired')]
    public function testTheTeamSetsUpTheBillingAndWritesDownAPayment(): void
    {
        $token = 'APP_USR-chave-de-teste-123456';
        self::send('/cobranca', ['billing_on' => '1', 'grace_days' => '3', 'mp_token' => $token, 'mp_secret' => 'segredo-de-teste-123']);
        $page = self::visit('/cobranca')[2];
        self::assertStringContainsString('continua desligada', $page, 'Falta e-mail e contato.');
        self::assertStringNotContainsString($token, $page);
        self::assertSame(['0', '3'], [(string)self::central('SELECT billing_on FROM platform_settings'), (string)self::central('SELECT grace_days FROM platform_settings')]);
        $sealed = self::central("SELECT value FROM platform_secrets WHERE name='mp_token'");
        self::assertSame($token, self::openVault($sealed));
        self::send('/cobranca', ['grace_days' => '7', 'mp_token' => '', 'mp_secret' => '']);
        self::assertSame($sealed, self::central("SELECT value FROM platform_secrets WHERE name='mp_token'"), 'Vazio mantém a chave.');

        $page = '/loja/' . self::slug('tela');
        self::send($page, ['action' => 'paid', 'amount' => '59,00', 'until' => '2020-01-01']);
        self::assertSame(0, (int)self::central('SELECT COUNT(*) FROM invoices'));
        $until = date('Y-m-d', strtotime('+30 days'));
        self::send($page, ['action' => 'paid', 'amount' => '59,00', 'until' => $until]);
        self::assertSame($until, self::central('SELECT paid_until FROM tenants'));
        self::assertStringContainsString('Em dia até', self::visit('/')[2]);
        self::assertStringContainsString('R$ 59,00', self::visit($page)[2]);
    }

    #[Depends('testTheDoorAsksForPasswordAndPhone')]
    public function testAFormFromAnotherPageIsRefused(): void
    {
        $before = self::central('SELECT COUNT(*) FROM plans');
        self::http(self::host(), '/planos', ['Cookie: ' . self::$jar], ['name' => 'Intruso', 'price' => '1,00', 'csrf' => 'x']);
        self::assertSame($before, self::central('SELECT COUNT(*) FROM plans'));
        self::visit('/planos');
    }

    public function testTheScreenUserNeverReachesStorePasswordsOrDatabases(): void
    {
        $pdo = self::screen('painel');
        self::assertNotFalse($pdo->query('SELECT slug FROM tenants'));
        self::denies($pdo, ['SELECT db_pass FROM tenants', 'SELECT app_key FROM tenants', "UPDATE tenants SET status='active'", 'DELETE FROM tenant_domains', 'UPDATE tenant_events SET actor=NULL', "INSERT INTO platform_admins (name,email,password) VALUES ('x','x','x')", 'SELECT result FROM signups', 'SELECT value FROM platform_secrets', 'UPDATE invoices SET amount=1', 'UPDATE subscriptions SET price=1', 'SELECT * FROM mysql.user', 'CREATE DATABASE `' . self::$prefix . 'x`']);
        // E o usuário do site não alcança a equipe nem os pedidos.
        $site = new PDO('mysql:host=' . CONF_DB_HOST . ';port=' . CONF_DB_PORT . ';dbname=' . self::$env['PLATFORM_DB_NAME'], self::$env['PLATFORM_DB_USER'], self::$env['PLATFORM_DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->expectException(\PDOException::class);
        $site->query('SELECT * FROM platform_admins');
    }

    /** O link feito no servidor deixa a pessoa escolher a senha, uma vez só; a senha antiga vale até ela escolher. */
    public function testAPersonChoosesTheirOwnPasswordFromALink(): void
    {
        $mail = 'dono@example.com';
        self::ok($first = self::platform('equipe', "--email={$mail}", '--nome=Dono'));
        preg_match('/: ([0-9a-f]{16})/', $first[1], $old);
        $link = static function () use ($mail): string {
            self::ok($made = self::platform('equipe', "--email={$mail}", '--link'));
            self::assertSame(1, preg_match('~http://' . preg_quote(self::host()) . '(/acesso/[0-9a-f]{64})~', $made[1], $match));
            return $match[1];
        };
        [$stale, $late] = [$link(), $link()];
        $mine = [self::$jar, self::$csrf];
        [self::$jar, self::$csrf] = ['', ''];
        self::assertSame(404, self::visit($stale)[0], 'Link novo cancela o anterior.');
        self::$pdo->exec('UPDATE `' . self::$env['PLATFORM_DB_NAME'] . "`.platform_admins SET link_until=DATE_SUB(link_until, INTERVAL 48 HOUR) WHERE email='{$mail}'");
        self::assertSame(404, self::visit($late)[0], 'Link vencido.');

        $path = $link();
        self::assertStringNotContainsString(substr($path, -64), (string)json_encode(self::$pdo->query('SELECT * FROM platform_admins')->fetchAll()));
        self::assertStringContainsString($mail, self::visit($path)[2]);
        self::send($path, ['password' => 'curta', 'again' => 'curta']);
        self::send($path, ['password' => 'uma senha boa', 'again' => 'outra senha boa']);
        self::assertStringContainsString('não são iguais', self::visit($path)[2]);
        self::send('/entrar', ['email' => $mail, 'password' => $old[1]]);
        self::assertSame(200, self::visit('/codigo')[0], 'A senha antiga vale até a troca.');

        self::visit($path);
        self::assertContains('Location: /codigo', self::send($path, ['password' => 'uma senha boa', 'again' => 'uma senha boa'])[1]);
        self::assertContains('Location: /codigo', self::visit('/')[1], 'Falta o celular.');
        self::assertSame(404, self::visit($path)[0], 'Vale uma vez.');

        [self::$jar, self::$csrf] = ['', ''];
        self::visit('/entrar');
        self::send('/entrar', ['email' => $mail, 'password' => $old[1]]);
        self::assertStringContainsString('não conferem', self::visit('/entrar')[2]);
        self::send('/entrar', ['email' => $mail, 'password' => 'uma senha boa']);
        self::assertSame(200, self::visit('/codigo')[0]);
        [self::$jar, self::$csrf] = $mine;
    }
}
