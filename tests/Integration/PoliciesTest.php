<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Consents;
use Source\Services\Shop\Customers;
use Source\Services\Shop\Db;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Requests;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\Tracking;

/** Políticas da loja, escolha de cookies e pedidos sobre dados pessoais. */
final class PoliciesTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Db::run('DELETE FROM pages');
    }

    public function testTextsFollowTheStoreAndNeverShowEmptyFields(): void
    {
        Policies::install();
        self::assertSame(array_keys(Policies::TEMPLATES), array_keys(Policies::addresses()));
        foreach (array_keys(Policies::TEMPLATES) as $template) {
            $html = Policies::html($template);
            self::assertStringNotContainsString(', .', $html);
            self::assertStringNotContainsString('<?', $html);
            self::assertDoesNotMatchRegularExpression('/preencher|\[.*\]/i', strip_tags($html), $template);
        }
        self::assertStringNotContainsString('Mercado Pago', Policies::html('privacidade'));
        self::assertStringNotContainsString('data-consent-open', Policies::html('cookies'));
        self::assertSame(['Razão social ou nome completo', 'CNPJ ou CPF'], array_column(Policies::missing(), 0));

        Store::set('store.legal_name', 'Loja <b>Exemplo</b> Ltda');
        Store::set('store.document', '11222333000181');
        $this->mercadoPago();
        Tracking::save(['analytics.meta_pixel' => '1234567890123']);
        $html = Policies::html('privacidade');
        self::assertStringContainsString('Loja &lt;b&gt;Exemplo&lt;/b&gt; Ltda, CNPJ 11.222.333/0001-81, Rua da Loja, 10, Centro - Belo Horizonte/MG, CEP 30130-010', $html);
        self::assertStringContainsString('<strong>Mercado Pago:</strong>', $html);
        self::assertStringContainsString('Meta (Facebook e Instagram)', $html);
        self::assertStringContainsString('data-consent-open', Policies::html('cookies'));
        self::assertSame([], Policies::missing());
    }

    public function testReturnRulesNeverGoBelowTheLaw(): void
    {
        Store::set('returns.regret_days', '3');
        Store::set('returns.defect_days', '10');
        Store::set('returns.size_days', '0');
        self::assertSame([7, 90, 0], array_slice(array_values(Policies::returns()), 0, 3));
        self::assertStringContainsString('não faz troca por tamanho', Policies::html('trocas'));
        Store::set('returns.regret_days', '15');
        Store::set('returns.size_days', '45');
        Store::set('returns.size_freight', 'store');
        $html = Policies::html('trocas');
        self::assertStringContainsString('até 15 dias corridos', $html);
        self::assertStringContainsString('Você tem 45 dias corridos', $html);
        self::assertStringContainsString('O envio de volta é por conta da loja.</p>', $html);
    }

    public function testTheStoreKeepsItsOwnTextUntilItChoosesTheModel(): void
    {
        Db::insert('pages', ['title' => 'Privacidade', 'uri' => 'privacidade', 'content' => '<p>Texto meu.</p>', 'status' => 'post']);
        Policies::install();
        self::assertSame('<p>Texto meu.</p>', Policies::pages()['privacidade']->content);
        $this->mercadoPago();
        self::assertSame(['Mercado Pago'], Policies::unmentioned('privacidade', Policies::pages()['privacidade']));

        $page = Policies::adopt('privacidade');
        self::assertSame(['privacidade', '<p>Texto meu.</p>', 'Privacidade'], [$page->template, $page->own_content, $page->title]);
        Policies::adopt('privacidade');
        Policies::giveBack('privacidade');
        $page = Policies::pages()['privacidade'];
        self::assertSame([null, '<p>Texto meu.</p>'], [$page->template, $page->content]);
        $this->expectException(ShopException::class);
        Policies::giveBack('privacidade');
    }

    public function testOnlyAnUntouchedPageKeepsFollowingTheModel(): void
    {
        $page = Policies::adopt('termos');
        self::assertTrue(Policies::same(str_replace('<h2>', "\n<h2>", $page->content), $page->content));
        self::assertFalse(Policies::same(str_replace('brasileiras', 'locais', $page->content), $page->content));
        Db::run("UPDATE pages SET updated_at='2026-01-01 00:00:00'");
        self::assertStringStartsWith('2026-01-01', Policies::refresh(Db::one('SELECT * FROM pages'))->updated_at);
        Store::set('store.legal_name', 'Nome Novo Ltda');
        $fresh = Policies::refresh(Db::one('SELECT * FROM pages'));
        self::assertStringContainsString('Nome Novo Ltda', $fresh->content);
        self::assertStringStartsNotWith('2026-01-01', $fresh->updated_at);
    }

    public function testMigrationAdoptsOnlyTheOriginalTexts(): void
    {
        $original = '<p>O pedido é confirmado depois da aprovação do pagamento.</p>';
        foreach (['termos' => $original, 'privacidade' => '<p>Usamos seus dados para processar e entregar o pedido!</p>'] as $uri => $content) {
            Db::insert('pages', ['title' => 'x', 'uri' => $uri, 'content' => $content, 'status' => 'post']);
        }
        $sql = (string)file_get_contents(dirname(__DIR__, 2) . '/database/migrations/20270101_085_policies.sql');
        foreach (preg_split('/;\s*$/m', (string)preg_replace('/^--.*$/m', '', $sql)) as $statement) {
            if (preg_match('/^\s*(UPDATE|INSERT)/', $statement)) {
                Db::run($statement);
            }
        }
        self::assertSame(['termos', null, 'cookies'], [Policies::pages()['termos']->template, Policies::pages()['privacidade']->template, Policies::pages()['cookies']->template]);
    }

    public function testConsentIsPerPurposeAndAsksAgainWhenServicesChange(): void
    {
        $visitor = str_repeat('a1', 16);
        Consents::record($visitor, ['analytics' => '1', 'ads' => '1']);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_consents'), 'sem serviço, não há o que aceitar');
        Tracking::save(['analytics.ga4' => 'G-ABC123']);
        self::assertSame(['analytics' => ['Google Analytics']], Consents::purposes());
        $before = Consents::version();
        // Um aceite de finalidade que o aviso não mostrou não vale.
        Consents::record($visitor, ['analytics' => '1', 'ads' => '1']);
        Consents::record('<script>', ['analytics' => '1']);
        $saved = Consents::history(strtoupper($visitor));
        self::assertCount(1, $saved);
        self::assertSame([1, 0, 'ga4'], [(int)$saved[0]->analytics, (int)$saved[0]->ads, $saved[0]->services]);
        Tracking::save(['ads.tiktok' => 'C1A2B3C4D5E6F7G8H9I0']);
        self::assertNotSame($before, Consents::version());
        Consents::record($visitor, []);
        self::assertSame([2, 0, 1], array_map('intval', array_values((array)Consents::totals())));
        Db::run('UPDATE shop_consents SET created_at=DATE_SUB(NOW(), INTERVAL 25 MONTH)');
        Consents::prune();
        self::assertSame([], Consents::history($visitor));
    }

    public function testErasedCustomerKeepsOnlyTheOrders(): void
    {
        $id = Db::insert('users', ['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => 'apagar@example.com', 'document' => '80000000099', 'password' => 'x', 'level' => 1]);
        try {
            $order = $this->order($this->variant(), email: 'apagar@example.com');
            Db::run('UPDATE shop_orders SET user_id=:u WHERE id=:o', ['u' => $id, 'o' => $order->id]);
            Db::insert('shop_subscribers', ['email' => 'apagar@example.com', 'name' => 'Ana']);
            Db::insert('shop_ai_chats', ['token' => str_repeat('a', 40), 'contact' => 'apagar@example.com']);
            try {
                Customers::erase($id);
                self::fail('Devia esperar o pedido terminar.');
            } catch (ShopException $exception) {
                self::assertStringContainsString($order->number, $exception->getMessage());
            }
            Db::run("UPDATE shop_orders SET status='delivered'");
            Customers::erase($id);
            self::assertNull(Db::value('SELECT 1 FROM users WHERE id=:id', ['id' => $id]));
            self::assertSame([0, 0, 0, 1], [(int)Db::value('SELECT COUNT(*) FROM shop_ai_chats'), (int)Db::value('SELECT COUNT(*) FROM shop_subscribers'), (int)Db::value("SELECT COUNT(*) FROM mail_queue WHERE recipient_email='apagar@example.com'"), (int)Db::value('SELECT COUNT(*) FROM shop_orders WHERE user_id IS NULL')]);
        } finally {
            Db::run("DELETE FROM users WHERE email='apagar@example.com'");
        }
        $team = Db::insert('users', ['first_name' => 'Equipe', 'last_name' => 'Loja', 'email' => 'equipe@apagar.test', 'document' => '80000000098', 'password' => 'x', 'level' => 10]);
        try {
            Customers::erase($team);
            self::fail('Devia recusar a equipe.');
        } catch (ShopException) {
            self::assertSame(1, (int)Db::value('SELECT 1 FROM users WHERE id=:id', ['id' => $team]));
        } finally {
            Db::run('DELETE FROM users WHERE id=:id', ['id' => $team]);
        }
    }

    public function testDataRequestIsConfirmedAnsweredAndClosedOnce(): void
    {
        $request = Requests::open('exclusao', 'Ana Souza', ' ANA@example.com ', '');
        self::assertSame(date('Y-m-d', strtotime('+15 days')), $request->due_at);
        self::assertSame(['ana@example.com', 'loja@example.com'], array_column(Db::all('SELECT recipient_email FROM mail_queue ORDER BY id'), 'recipient_email'));
        self::assertSame(1, Requests::waiting());
        Requests::answer((int)$request->id, 'Apagamos seu cadastro.', null);
        self::assertSame(0, Requests::waiting());
        self::assertSame(3, (int)Db::value('SELECT COUNT(*) FROM mail_queue'));
        foreach ([
            static fn() => Requests::answer((int)$request->id, 'De novo, por engano.', null), static fn() => Requests::open('correcao', 'Ana Souza', 'ana@example.com', ''),
            static fn() => Requests::open('acesso', 'Ana Souza', 'sem-arroba', ''), static fn() => Requests::open('invalido', 'Ana Souza', 'ana@example.com', ''),
        ] as $wrong) {
            try {
                $wrong();
                self::fail('Devia recusar.');
            } catch (ShopException) {
                self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_requests'));
            }
        }
    }
}
