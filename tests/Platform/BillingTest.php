<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use PHPUnit\Framework\Attributes\Depends;

/** Mensalidade com o Mercado Pago simulado: ninguém paga duas vezes, ninguém fecha sem aviso e uma loja não mexe na conta da outra. */
final class BillingTest extends PlatformCase
{
    use FakeMail;

    protected const SHOPS = ['ana' => 'pet-shop', 'beto' => 'moda'];
    private const TOKEN = 'APP_USR-chave-de-teste';
    private const SECRET = 'segredo-dos-avisos';

    private static string $bank;

    public function testNothingHappensWhileBillingIsOff(): void
    {
        self::$bank = self::$mail . '-banco';
        self::bank(static fn(): array => []);
        self::central('SELECT 1');
        foreach (['mp_token' => self::TOKEN, 'mp_secret' => self::SECRET] as $name => $value) {
            self::$pdo->prepare('INSERT INTO platform_secrets (name, value) VALUES (?, ?)')->execute([$name, self::seal($value)]);
        }
        self::$pdo->exec("UPDATE platform_settings SET contact='contato@example.com'");
        self::shop('beto', 'paid_until=CURDATE() - INTERVAL 90 DAY');
        self::serve();
        self::assertSame('active', self::tenant('beto')->status);
        self::assertSame(422, self::choose('ana', 1)[0]);
        self::assertStringContainsString('contato@example.com', self::page('ana')[2]);
        self::shop('beto', 'paid_until=NULL');
        self::$pdo->exec('UPDATE platform_settings SET billing_on=1, grace_days=2');
        self::serve();
        self::assertSame(['active', 'active'], [self::tenant('ana')->status, self::tenant('beto')->status], 'Loja sem prazo não deve nada.');
        self::assertSame([], self::bank()['log'] ?? []);
    }

    #[Depends('testNothingHappensWhileBillingIsOff')]
    public function testATrialIsChargedOnlyAfterItsLastDay(): void
    {
        self::shop('ana', 'trial_ends_on=CURDATE() + INTERVAL 5 DAY');
        self::assertSame(303, self::choose('ana', 1)[0]);
        self::choose('ana', 1);
        self::assertSame(1, (int)self::central('SELECT COUNT(*) FROM subscriptions'), 'Clique duplo é uma assinatura só.');
        self::serve();
        $sent = self::bank()['log'][0];
        self::assertSame('Bearer ' . self::TOKEN, $sent['auth']);
        self::assertSame(59, $sent['body']['auto_recurring']['transaction_amount']);
        self::assertStringStartsWith(self::day('+6 days'), $sent['body']['auto_recurring']['start_date']);
        self::assertStringContainsString('checkout?preapproval_id=pre1', self::page('ana')[2]);
        self::assertSame(self::day('+5 days'), self::tenant('ana')->trial_ends_on, 'Sem confirmar o cartão, o teste continua valendo.');

        self::bank(static function (array $bank): array {
            $bank['subs']['pre1']['status'] = 'authorized';
            return $bank;
        });
        self::assertSame(200, self::notify('subscription_preapproval', 'pre1'));
        self::serve();
        $shop = self::tenant('ana');
        self::assertSame([null, self::day('+5 days'), '1'], [$shop->trial_ends_on, $shop->paid_until, (string)$shop->plan_id]);
        self::assertSame('active', self::central('SELECT status FROM subscriptions'));
        self::assertStringContainsString('confirmada', self::lastMail());
    }

    #[Depends('testATrialIsChargedOnlyAfterItsLastDay')]
    public function testAPaymentCountsOnceAndARefusalGivesNoTime(): void
    {
        self::charge('c1', self::day('+6 days'), 'rejected');
        self::assertSame(200, self::notify('subscription_authorized_payment', 'c1'));
        self::serve();
        self::assertSame(self::day('+5 days'), self::tenant('ana')->paid_until);
        self::assertStringContainsString('não passou', self::lastMail());

        self::charge('c1', self::day('+6 days'), 'approved');
        $until = self::central("SELECT DATE('" . self::day('+6 days') . "' + INTERVAL 1 MONTH)");
        for ($i = 0; $i < 2; $i++) {
            self::notify('subscription_authorized_payment', 'c1');
            self::serve();
            self::assertSame($until, self::tenant('ana')->paid_until);
        }
        self::assertSame(1, (int)self::central('SELECT COUNT(*) FROM invoices'));
        self::assertNull(self::tenant('beto')->paid_until);
    }

    #[Depends('testATrialIsChargedOnlyAfterItsLastDay')]
    public function testANoticeWithoutTheRightSignatureIsRefused(): void
    {
        self::assertSame(401, self::notify('subscription_preapproval', 'pre1', 'outro-segredo'));
        self::assertSame(401, self::http(self::$env['PLATFORM_SIGNUP_HOST'], '/webhooks/mercadopago?data.id=pre1&type=subscription_preapproval', [], [])[0]);
        self::assertSame(200, self::notify('payment', '123'), 'Assunto que não interessa é aceito e ignorado.');
        self::assertSame(0, (int)self::central('SELECT COUNT(*) FROM billing_notices'));
    }

    #[Depends('testAPaymentCountsOnceAndARefusalGivesNoTime')]
    public function testChangingPlansKeepsOneSubscriptionAndCancellingStopsIt(): void
    {
        self::choose('ana', 2);
        self::serve();
        self::assertSame(149, self::bank()['subs']['pre1']['auto_recurring']['transaction_amount']);
        self::assertSame('2', (string)self::tenant('ana')->plan_id);
        self::assertCount(1, self::bank()['subs']);

        // O Mercado Pago recusa: tudo fica como estava.
        self::bank(static fn(array $bank): array => ['refuse' => 400] + $bank);
        self::choose('ana', 3);
        self::serve();
        self::assertSame(['active', '149.00', null], [self::central('SELECT status FROM subscriptions'), self::central('SELECT price FROM subscriptions'), self::central('SELECT next_plan_id FROM subscriptions')]);

        // Cancelamento recusado continua na fila: dar como cancelado deixaria a cobrança correndo.
        self::manage('ana', ['action' => 'cancel']);
        self::serve();
        self::assertSame('cancelling', self::central('SELECT status FROM subscriptions'));
        self::bank(static fn(array $bank): array => ['refuse' => 0] + $bank);
        self::$pdo->exec('UPDATE subscriptions SET next_at=NULL');
        self::serve();
        self::assertSame('cancelled', self::bank()['subs']['pre1']['status']);
        self::assertSame('cancelled', self::central('SELECT status FROM subscriptions'));
        self::assertSame('active', self::tenant('ana')->status, 'O que já foi pago continua valendo.');
    }

    #[Depends('testChangingPlansKeepsOneSubscriptionAndCancellingStopsIt')]
    public function testLateStoresAreWarnedThenClosedAndComeBackWhenPaid(): void
    {
        self::shop('ana', 'paid_until=CURDATE() - INTERVAL 1 DAY');
        self::serve();
        self::assertSame(['active', date('Y-m-d')], [self::tenant('ana')->status, self::tenant('ana')->late_since]);
        self::assertStringContainsString('em atraso', self::lastMail());
        self::assertStringContainsString('depois de ' . date('d/m/Y', strtotime('+' . self::central('SELECT grace_days FROM platform_settings') . ' days')), self::lastMail(), 'O dia é o de São Paulo.');
        $count = count(glob(self::$mail . '/*'));
        self::shop('ana', 'late_since=CURDATE() - INTERVAL 2 DAY');
        self::serve();
        self::assertSame('active', self::tenant('ana')->status, 'O último dia da tolerância ainda vale.');
        self::assertCount($count, glob(self::$mail . '/*'), 'Um aviso só.');
        self::shop('ana', 'late_since=CURDATE() - INTERVAL 3 DAY');
        self::serve();
        self::assertSame(503, self::get('ana', '/')[0]);
        self::assertSame(200, self::get('beto', '/')[0]);

        self::choose('ana', 1);
        self::serve();
        self::bank(static function (array $bank): array {
            $bank['subs']['pre2']['status'] = 'authorized';
            return $bank;
        });
        // O Mercado Pago responde em outro fuso: 23h30 lá já é hoje em São Paulo.
        self::charge('c2', self::day('yesterday') . 'T23:30:00.000-04:00', 'approved', 'pre2');
        self::notify('subscription_authorized_payment', 'c2');
        self::serve();
        self::assertSame(200, self::get('ana', '/')[0]);
        self::assertNull(self::tenant('ana')->late_since);
        self::assertSame(date('Y-m-d'), self::central("SELECT due_on FROM invoices WHERE external_id='c2'"));

        // Fechada pela equipe, só a equipe abre.
        self::ok(self::platform('suspender', '--loja=' . self::slug('ana')));
        self::serve();
        self::assertSame(503, self::get('ana', '/')[0]);
    }

    #[Depends('testNothingHappensWhileBillingIsOff')]
    public function testWithoutMailNobodyIsClosed(): void
    {
        self::shop('beto', 'paid_until=CURDATE() - INTERVAL 30 DAY');
        self::serve(['PLATFORM_MAIL_PORT' => '1']);
        self::assertSame(['active', null], [self::tenant('beto')->status, self::tenant('beto')->late_since]);
        self::shop('beto', 'paid_until=NULL');
    }

    #[Depends('testNothingHappensWhileBillingIsOff')]
    public function testTheAddressOpensOnlyOneStoreAndExpires(): void
    {
        $good = self::link('beto', 1);
        self::assertSame(200, self::visit($good)[0]);
        self::assertStringNotContainsString('Loja de ana', self::visit($good)[2]);
        self::assertSame(404, self::visit(str_replace(self::slug('beto'), self::slug('ana'), $good))[0]);
        self::assertSame(404, self::visit(self::link('beto', -1))[0]);
        self::assertSame(404, self::visit('/assinatura/')[0]);
        [$status, $headers] = self::get('beto', '/painel/mensalidade');
        self::assertSame(302, $status);
        self::assertStringNotContainsString('/assinatura/', implode("\n", $headers), 'Sem entrar no painel, não há link.');
    }

    #[Depends('testNothingHappensWhileBillingIsOff')]
    public function testThePlanLimitsHoldInsideTheStorePanel(): void
    {
        [, $headers, $body] = self::get('beto', '/painel/login');
        $cookie = self::cookie($headers);
        $ajax = static fn(string $cookie): array => ["Cookie: {$cookie}", 'X-Requested-With: XMLHttpRequest'];
        [, $headers] = self::http(self::domain('beto'), '/painel/login', $ajax($cookie), self::fields($body) + ['email' => 'beto@example.com', 'password' => 'senha-de-beto-1']);
        $cookie = self::cookie($headers) ?: $cookie;
        [$status, $headers] = self::get('beto', '/painel/mensalidade', $cookie);
        self::assertSame(302, $status);
        self::assertSame(1, preg_match('~^Location: http://[^/]+(/assinatura/\S+)~m', implode("\n", $headers), $match));
        self::assertStringContainsString('Loja de beto', self::visit($match[1])[2]);

        $role = self::$pdo->query('SELECT id FROM `' . self::tenant('beto')->db_name . "`.access_roles WHERE slug='operator'")->fetchColumn();
        $person = ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'email' => 'nova@example.com', 'document' => '39053344705', 'password' => 'senha-da-nova-1', 'role_id' => $role];
        $product = ['action' => 'save', 'name' => 'Produto de teste', 'status' => 'draft'];
        $send = function (string $path, array $form) use ($ajax, $cookie): string {
            return self::http(self::domain('beto'), $path, $ajax($cookie), $form + self::fields(self::get('beto', $path, $cookie)[2]))[2];
        };
        self::shop('beto', 'plan_id=3');
        self::$pdo->exec('UPDATE plans SET max_team=1, max_products=0 WHERE id=3');
        self::assertStringContainsString('1 pessoa', html_entity_decode($send('/painel/user', $person)));
        self::assertStringContainsString('0 produtos', $send('/painel/loja/produto', $product));
        self::$pdo->exec('UPDATE plans SET max_team=2, max_products=NULL WHERE id=3');
        self::assertStringContainsString('redirect', $send('/painel/user', $person));
        self::assertStringNotContainsString('O seu plano', $send('/painel/loja/produto', $product));
        self::$pdo->exec('UPDATE plans SET max_team=NULL WHERE id=3');

        // O plano diz quantos textos a IA escreve. Com zero, o quadro some.
        self::assertStringContainsString('<b>1000</b> de 1000 neste mês', self::get('beto', '/painel/loja/produto', $cookie)[2]);
        self::$pdo->exec('UPDATE plans SET ai_products=0 WHERE id=3');
        self::assertStringNotContainsString('Criar com IA', self::get('beto', '/painel/loja/produto', $cookie)[2]);
        self::$pdo->exec('UPDATE plans SET ai_products=1000 WHERE id=3');
    }

    #[Depends('testLateStoresAreWarnedThenClosedAndComeBackWhenPaid')]
    public function testSpaceIsMeasuredWarnedAndSold(): void
    {
        $folder = self::$root . '/storage/lojas/' . self::slug('beto');
        $fill = static function (string $path, int $mb) use ($folder): void {
            is_dir(dirname("{$folder}/{$path}")) || mkdir(dirname("{$folder}/{$path}"), 0755, true);
            $file = fopen("{$folder}/{$path}", 'w');
            // Arquivo vazado: tem o tamanho, sem gastar o disco de quem testa.
            ftruncate($file, $mb * 1048576);
            fclose($file);
        };
        $measure = static function (): object {
            self::shop('beto', 'space_at=NULL');
            self::serve();
            return self::tenant('beto');
        };
        self::$pdo->exec("UPDATE platform_settings SET billing_on=1, pack_space=10240, pack_price=19.90");
        self::shop('beto', "plan_id=1, paid_until=NULL, trial_ends_on=NULL, status='active'");
        $before = (int)$measure()->space_used;
        self::assertLessThan(50 * 1048576, $before);

        // O que o sistema desenha sozinho ocupa o servidor, mas não conta para o lojista.
        $fill('images/cache/foto.webp', 3000);
        $fill('temp/reels/1-x.part', 90);
        $count = count(glob(self::$mail . '/*'));
        $shop = $measure();
        self::assertSame($before, (int)$shop->space_used);
        self::assertGreaterThan(3000 * 1048576, (int)$shop->space_total);
        self::assertCount($count, glob(self::$mail . '/*'));

        $fill('medias/reels/a.mp4', 1700);
        self::assertSame('80', (string)$measure()->space_notice);
        self::assertStringContainsString('Espaço quase no fim', self::lastMail());
        $measure();
        self::assertCount($count + 1, glob(self::$mail . '/*'), 'Um aviso só por degrau.');
        $fill('images/2027/01/b.png', 500);
        self::assertSame('100', (string)$measure()->space_notice);
        self::assertStringContainsString('O espaço acabou', self::lastMail());
        self::assertSame(200, self::get('beto', '/')[0], 'A loja cheia continua vendendo.');

        // Não dá para contratar menos do que já ocupa nem um tamanho que não está à venda.
        $buy = static fn(int $plan, string $extra): array => self::manage('beto', ['action' => 'choose', 'plan' => (string)$plan, 'extra' => $extra, 'email' => 'beto@example.com']);
        self::assertStringContainsString('mais espaço', $buy(1, '0')[2]);
        self::assertSame(422, $buy(1, '5000')[0]);
        self::assertSame(303, $buy(1, '10240')[0]);
        self::serve();
        $id = self::central('SELECT external_id FROM subscriptions WHERE live=' . self::tenant('beto')->id);
        $amount = static fn(): float => (float)self::bank()['subs'][$id]['auto_recurring']['transaction_amount'];
        self::assertSame(78.9, $amount());
        self::assertSame('0', (string)self::tenant('beto')->extra_space, 'Sem confirmar o cartão, não há espaço novo.');
        self::bank(static function (array $bank) use ($id): array {
            $bank['subs'][$id]['status'] = 'authorized';
            return $bank;
        });
        self::notify('subscription_preapproval', $id);
        self::serve();
        self::assertSame('10240', (string)self::tenant('beto')->extra_space);
        self::assertSame('0', (string)$measure()->space_notice);

        // O preço de tabela sobe: o que já foi contratado fica como estava, e só o pacote novo custa mais.
        self::$pdo->exec('UPDATE platform_settings SET pack_price=30');
        self::$pdo->exec('UPDATE plans SET price=70 WHERE id=1');
        $buy(1, '20480');
        self::serve();
        self::assertSame([108.9, '20480'], [$amount(), (string)self::tenant('beto')->extra_space]);
        $buy(1, '10240');
        self::serve();
        self::assertSame([83.95, '10240'], [$amount(), (string)self::tenant('beto')->extra_space]);
        self::assertSame(422, $buy(1, '0')[0]);
        $buy(2, '0');
        self::serve();
        self::assertSame([149.0, '0', '2'], [$amount(), (string)self::tenant('beto')->extra_space, (string)self::tenant('beto')->plan_id]);
        self::$pdo->exec('UPDATE plans SET price=59 WHERE id=1');
    }

    public function testThePageUserReachesOnlyTheBilling(): void
    {
        self::denies(self::screen('conta'), ['SELECT db_pass FROM tenants', 'SELECT app_key FROM tenants', 'UPDATE tenants SET paid_until=NULL', 'UPDATE tenants SET gift_space=1', 'UPDATE invoices SET amount=1', "INSERT INTO invoices (tenant_id) VALUES (1)", 'SELECT * FROM signups', 'SELECT * FROM platform_admins', 'SELECT * FROM tenant_requests', 'UPDATE plans SET price=1', 'UPDATE platform_settings SET billing_on=0', "UPDATE platform_secrets SET value=''"]);
    }

    private static function serve(array $env = []): void
    {
        self::ok(self::command([PHP_BINARY, '-d', 'auto_prepend_file=' . __DIR__ . '/mercadopago.php', 'service/commands/moveshop.php', 'atender'], $env + ['FAKE_BANK' => self::$bank]));
    }

    /** Lê o banco simulado e, com uma função, muda o que está lá. */
    private static function bank(?callable $change = null): array
    {
        $bank = is_file(self::$bank) ? json_decode((string)file_get_contents(self::$bank), true) : [];
        if ($change) {
            file_put_contents(self::$bank, json_encode($bank = $change($bank)));
        }
        return $bank;
    }

    private static function charge(string $id, string $day, string $status, string $subscription = 'pre1'): void
    {
        self::bank(static function (array $bank) use ($id, $day, $status, $subscription): array {
            $bank['charges'][$id] = ['id' => $id, 'preapproval_id' => $subscription, 'debit_date' => str_contains($day, 'T') ? $day : "{$day}T12:00:00.000-03:00", 'transaction_amount' => 59, 'payment' => ['status' => $status]];
            return $bank;
        });
    }

    private static function notify(string $topic, string $id, string $secret = self::SECRET): int
    {
        $time = (string)time();
        $signature = hash_hmac('sha256', "id:{$id};request-id:r1;ts:{$time};", $secret);
        return self::http(self::$env['PLATFORM_SIGNUP_HOST'], "/webhooks/mercadopago?data.id={$id}&type={$topic}", ["X-Signature: ts={$time},v1={$signature}", 'X-Request-Id: r1'], [])[0];
    }

    private static function shop(string $who, string $set): void
    {
        self::$pdo->exec("UPDATE tenants SET {$set} WHERE slug='" . self::slug($who) . "'");
    }

    private static function day(string $when): string
    {
        return date('Y-m-d', strtotime($when));
    }

    private static function seal(string $value): string
    {
        return self::command([PHP_BINARY, '-r', 'require "source/Platform/load.php"; echo \Source\Platform\Vault::seal($argv[1]);', $value])[1];
    }

    private static function link(string $who, int $days): string
    {
        return (string)parse_url(self::command([PHP_BINARY, '-r', 'require "source/Platform/load.php"; echo \Source\Platform\Billing::link($argv[1], (int)$argv[2]);', '--', self::slug($who), (string)$days])[1], PHP_URL_PATH);
    }

    private static function visit(string $path, ?array $form = null): array
    {
        return self::http(self::$env['PLATFORM_SIGNUP_HOST'], $path, [], $form);
    }

    private static function page(string $who): array
    {
        return self::visit(self::link($who, 1));
    }

    private static function manage(string $who, array $form): array
    {
        return self::visit(self::link($who, 1), $form);
    }

    private static function choose(string $who, int $plan): array
    {
        return self::manage($who, ['action' => 'choose', 'plan' => (string)$plan, 'email' => "{$who}@example.com"]);
    }

    private static function lastMail(): string
    {
        $mails = glob(self::$mail . '/*');
        $text = (string)file_get_contents(end($mails));
        return mb_decode_mimeheader($text) . quoted_printable_decode($text);
    }
}
