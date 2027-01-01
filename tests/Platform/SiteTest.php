<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use PHPUnit\Framework\Attributes\Depends;

/** O site de vendas: o que ele mostra, quem ele anota e o que a equipe muda pelo painel. */
final class SiteTest extends PlatformCase
{
    use FakeMail;
    use Panel;

    protected const SHOPS = ['ana' => 'pet-shop'];

    public function testEveryPageOpensWithoutCookies(): void
    {
        foreach (['/', '/recursos', '/layouts', '/layouts/pet-shop', '/planos', '/planos?produtos=300&pessoas=3', '/integracoes', '/parceiros', '/comecar', '/obrigado', '/entrar'] as $path) {
            [$status, $headers, $page] = self::site($path);
            self::assertSame(200, $status, $path);
            self::assertStringNotContainsStringIgnoringCase('set-cookie', implode("\n", $headers), $path);
            self::assertStringContainsString('</html>', $page, $path);
        }
        self::assertSame(404, self::site('/layouts/nao-existe')[0]);
        self::assertStringContainsString('Disallow: /', self::site('/robots.txt')[2], 'Fora dos buscadores até a equipe liberar.');
        self::assertStringContainsString('149', self::site('/planos')[2]);
        self::assertStringNotContainsString('Anual', self::site('/planos')[2]);
        self::assertContains('Location: http://' . self::host() . ':' . self::$port . '/nova', self::site('/nova')[1], 'Favorito antigo do painel.');
    }

    public function testALeadIsCheckedAndKeptOutOfTheSitesReach(): void
    {
        $form = ['name' => 'Rita <b>Campos</b>', 'email' => 'Rita@example.com', 'phone' => '(31) 98888-7777', 'model' => 'pet-shop', 'plan' => (string)self::central("SELECT id FROM plans WHERE name='Profissional'"), 'message' => 'Ração.'];
        foreach (['name' => '', 'email' => 'rita', 'phone' => '123', 'message' => str_repeat('a', 901)] as $field => $wrong) {
            self::assertSame(422, self::site('/comecar', [$field => $wrong] + $form)[0], $field);
        }
        self::assertSame(303, self::site('/comecar', $form + ['site' => 'http://spam.example'])[0]);
        self::assertSame(0, (int)self::central('SELECT COUNT(*) FROM leads'), 'Robô não entra.');
        self::assertContains('Location: /obrigado', self::site('/comecar', $form)[1]);
        self::assertSame('store|rita@example.com|31988887777|pet-shop|Profissional|new', self::central("SELECT CONCAT_WS('|', kind, email, phone, model, plan, status) FROM leads"));
        self::denies(self::screen('site'), ['SELECT email FROM leads', 'DELETE FROM leads', 'SELECT db_pass FROM tenants', 'SELECT * FROM signups', 'SELECT * FROM platform_admins', "INSERT INTO site_versions (content, summary, actor) VALUES ('{}', 'x', 'x')"]);
        for ($i = 0; $i < 6; $i++) {
            $last = self::site('/comecar', $form)[0];
        }
        self::assertSame(422, $last, 'Há limite de envios por endereço de internet.');
    }

    public function testTheShopkeeperIsTakenToTheirOwnPanel(): void
    {
        self::assertSame(422, self::site('/entrar', ['address' => 'nao-existe'])[0]);
        // A equipe que ainda usa o endereço antigo do painel também chega ao novo.
        self::assertContains('Location: http://' . self::host() . ':' . self::$port . '/', self::site('/entrar', ['address' => self::$env['PLATFORM_SITE_HOST']])[1]);
        self::assertContains('Location: http://' . self::host() . ':' . self::$port . '/', self::site('/painel')[1]);
        self::assertStringContainsString('href="/painel"', self::site('/entrar')[2]);
        self::assertContains('Location: http://' . self::domain('ana') . ':' . self::$port . '/painel', self::site('/entrar', ['address' => 'http://' . self::domain('ana') . '/x'])[1]);
    }

    #[Depends('testALeadIsCheckedAndKeptOutOfTheSitesReach')]
    public function testTheTeamEditsTheSiteAndGoesBack(): void
    {
        self::enter();
        $form = ['title' => 'Título <i>novo</i>', 'text' => 'Texto', 'button' => 'Começar', 'panel_title' => 'Por dentro', 'panel_text' => 'Tudo junto.', 'panel-title' => ['Pedidos'], 'panel-text' => ['Lista'], 'panel-image' => ['pedidos'], 'end_title' => 'Fim', 'end_text' => 'Venha'];
        self::send('/site/inicio', $form);
        $home = self::site('/')[2];
        foreach (['Título &lt;i&gt;novo&lt;/i&gt;', 'Por dentro', 'Tudo junto.', 'painel/pedidos.webp', 'Começar'] as $text) {
            self::assertStringContainsString($text, $home);
        }
        self::assertStringNotContainsString('painel/produtos.webp', $home);
        self::assertSame(422, self::send('/site/inicio', ['demo-title' => ['Loja'], 'demo-url' => ['javascript:alert(1)']] + $form)[0]);
        self::send('/site/planos', ['title' => 'Planos', 'text' => 'Texto', 'highlight' => 'nenhum', 'common' => "Um\nDois", 'annual_discount' => '10']);
        self::assertStringContainsString('Anual, 10% menos', self::site('/planos')[2]);
        self::send('/site/parceiros', ['title' => 'Parceiros', 'text' => 'Texto', 'ways' => 'Indicar']);
        self::assertSame(404, self::site('/parceiros')[0], 'Página desligada.');

        self::assertSame(404, self::site('/portfolio')[0], 'Sem nenhuma loja, a página não existe.');
        self::assertStringNotContainsString('/portfolio', $home);
        $shop = ['title' => 'Portfólio', 'text' => 'Texto', 'items-title' => ['Loja <b>da Ana</b>'], 'items-kind' => ['Rações'], 'items-text' => ['Tudo para o cachorro.'], 'items-url' => ['https://ana.example.com'], 'items-image' => ['pedidos'], 'items-phone' => ['../../.env']];
        self::assertSame(422, self::send('/site/portfolio', ['items-url' => ['javascript:alert(1)']] + $shop)[0]);
        self::send('/site/portfolio', $shop);
        foreach (['/', '/portfolio'] as $path) {
            [$status, , $page] = self::site($path);
            self::assertSame(200, $status);
            foreach (['Loja &lt;b&gt;da Ana&lt;/b&gt;', 'Rações', 'href="https://ana.example.com"', 'painel/pedidos.webp', 'href="/portfolio"', 'Fora do portfólio'] as $text) {
                self::assertStringContainsString($text, $page, $path);
            }
            self::assertStringNotContainsString('.env', $page);
        }

        self::send('/site/versoes', ['version' => (string)self::central('SELECT MIN(id) FROM site_versions')]);
        self::assertStringNotContainsString('Anual', self::site('/planos')[2]);
        self::assertSame(200, self::site('/parceiros')[0]);
        self::assertSame(5, (int)self::central('SELECT COUNT(*) FROM site_versions'));
        self::assertStringContainsString('Site atualizado', self::visit('/historico')[2]);
    }

    #[Depends('testTheTeamEditsTheSiteAndGoesBack')]
    public function testTheTeamFollowsALeadUntilTheStore(): void
    {
        $id = (string)self::central('SELECT MIN(id) FROM leads');
        self::assertStringContainsString('Rita &lt;b&gt;Campos&lt;/b&gt;', self::visit('/interessados')[2]);
        self::send('/interessados', ['lead' => $id, 'status' => 'talking', 'note' => 'Ligar amanhã']);
        self::assertSame('talking|Ligar amanhã|' . self::EMAIL, self::central("SELECT CONCAT_WS('|', status, note, actor) FROM leads WHERE id={$id}"));
        self::assertStringContainsString('value="rita@example.com"', self::visit("/nova?interessado={$id}")[2]);
        self::send('/interessados', ['lead' => $id, 'action' => 'delete']);
        self::assertSame(0, (int)self::central("SELECT COUNT(*) FROM leads WHERE id={$id}"));
        self::assertSame(0, (int)self::central("SELECT COUNT(*) FROM leads WHERE status='talking'"));
    }

    /** Aberto o cadastro, o botão leva a ele com as escolhas. O anual, que o cadastro não faz, continua anotado. */
    #[Depends('testTheTeamFollowsALeadUntilTheStore')]
    public function testTheButtonFollowsTheSignup(): void
    {
        self::$pdo->exec('USE `' . self::$env['PLATFORM_DB_NAME'] . '`');
        self::$pdo->exec("UPDATE platform_settings SET signup_open=1, trial_days=14, contact='contato@example.com', terms_url='https://example.com/t', privacy_url='https://example.com/p'");
        $plan = (string)self::central("SELECT id FROM plans WHERE name='Essencial'");
        self::assertContains('Location: http://' . self::$env['PLATFORM_SIGNUP_HOST'] . ':' . self::$port . "/?layout=pet-shop&plano={$plan}", self::site("/comecar?layout=pet-shop&plano={$plan}")[1]);
        self::assertMatchesRegularExpression('/value="' . $plan . '"[^>]*(selected|checked)/', self::http(self::$env['PLATFORM_SIGNUP_HOST'], "/?layout=pet-shop&plano={$plan}")[2]);
        self::send('/site/planos', ['title' => 'Planos', 'text' => 'Texto', 'common' => 'Um', 'annual_discount' => '10']);
        self::assertSame(200, self::site("/comecar?plano={$plan}&periodo=anual")[0]);
    }

    /** @return array{0:int,1:list<string>,2:string} */
    private static function site(string $path, ?array $form = null): array
    {
        return self::http(self::$env['PLATFORM_SITE_HOST'], $path, [], $form);
    }
}
