<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Banners;
use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Looks;
use Source\Services\Shop\Policies;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
use Source\Services\Sites\Contents;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

final class SitesTest extends ShopTestCase
{
    private const SHOP = ['inicial', 'paginas', 'blog', 'pedidos', 'produtos', 'categorias', 'cupons', 'canais'];

    protected function setUp(): void
    {
        parent::setUp();
        Db::run('DELETE FROM site_modules');
        Db::run('DELETE FROM site_contents');
        Db::run('DELETE FROM pages');
        Modules::forget();
        Modules::replace(Sites::main(), self::SHOP);
    }

    public static function tearDownAfterClass(): void
    {
        // As outras classes esperam a loja inteira ligada.
        Modules::forget();
        Modules::replace(Sites::main(), Modules::config('modelos')['Loja virtual']);
    }

    private function second(string $domains = 'clinica.test'): object
    {
        return Sites::find(Sites::save(null, ['name' => 'Clínica Exemplo', 'color' => '#2F4423', 'domains' => $domains, 'enabled' => '1']));
    }

    private function page(string $uri, array $sites): int
    {
        $id = Db::insert('pages', ['title' => $uri, 'uri' => $uri, 'content' => 'x', 'status' => 'post']);
        Contents::save('page', $id, $sites);
        return $id;
    }

    public function testDomainDecidesTheSiteAndUnknownHostsOpenTheMainOne(): void
    {
        $site = $this->second('https://www.Clinica.test/, clinica.com.br');

        self::assertSame(['clinica.test', 'clinica.com.br'], $site->domains);
        self::assertSame($site->id, Sites::byHost('www.clinica.com.br:8090')->id);
        self::assertSame(Sites::main()->id, Sites::byHost('forjado.test')->id);
        self::assertFalse(Sites::knows('forjado.test'));
    }

    public function testDomainBelongsToOneSiteAndMustBeValid(): void
    {
        $this->second();
        foreach (['clinica.test', 'sem-ponto', 'a b_c.com', 'javascript:alert(1)'] as $domain) {
            try {
                Sites::save(null, ['name' => 'Outro', 'color' => '#112233', 'domains' => $domain]);
                self::fail("Aceitou {$domain}");
            } catch (ShopException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertCount(2, Sites::all());
    }

    public function testNewSiteStaysOfflineUntilItHasAnAddress(): void
    {
        $this->expectException(ShopException::class);
        Sites::save(null, ['name' => 'Novo', 'color' => '#112233', 'enabled' => '1']);
    }

    public function testMainSiteNeverGoesOffline(): void
    {
        Sites::save(Sites::main()->id, ['name' => 'Principal', 'color' => '#112233', 'domains' => '']);
        self::assertSame(1, (int)Sites::main()->enabled);
        self::assertSame('Principal', Db::value('SELECT site_name FROM settings'));
    }

    public function testTurningOffTakesDependentsAndKeepsData(): void
    {
        $this->variant();
        $changed = Modules::set(Sites::main(), 'pedidos', false);

        self::assertEqualsCanonicalizing(['pedidos', 'produtos', 'categorias', 'cupons', 'canais'], $changed);
        self::assertFalse(Modules::allows('/painel/loja/pedido/3', 'painel'));
        self::assertFalse(Modules::allows('/carrinho/adicionar', 'publico'));
        self::assertTrue(Modules::allows('/painel/pages', 'painel'));
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_products'));
    }

    public function testTurningOnBringsWhatItNeeds(): void
    {
        Modules::replace(Sites::main(), []);
        self::assertEqualsCanonicalizing(['canais', 'produtos', 'pedidos'], Modules::set(Sites::main(), 'canais', true));
    }

    public function testCoreUnfinishedAndShopRulesAreEnforcedOnTheServer(): void
    {
        $site = $this->second();
        foreach ([[Sites::main(), 'usuarios', false], [Sites::main(), 'whatsapp', true], [Sites::main(), 'nao-existe', true], [$site, 'produtos', true]] as [$target, $slug, $on]) {
            try {
                Modules::set($target, $slug, $on);
                self::fail("Aceitou {$slug}");
            } catch (ShopException) {
                self::addToAssertionCount(1);
            }
        }
        Modules::replace($site, Modules::config('modelos')['Loja virtual']);
        self::assertFalse(Modules::on('produtos', $site->id));
        self::assertTrue(Modules::on('paginas', $site->id));
    }

    public function testModulesOfOneSiteDoNotTouchTheOther(): void
    {
        $site = $this->second();
        Modules::set($site, 'faq', true);
        Sites::use(Sites::main()->id);
        self::assertFalse(Modules::on('faq'));
        Sites::use($site->id);
        self::assertTrue(Modules::on('faq'));
        self::assertFalse(Modules::on('produtos'));
        Sites::use(Sites::ALL);
        self::assertTrue(Modules::on('faq') && Modules::on('produtos'));
    }

    public function testContentShowsOnlyWhereChosenAndAddressMayRepeat(): void
    {
        [$main, $site] = [Sites::main()->id, $this->second()->id];
        $a = $this->page('sobre', [$main]);
        $b = $this->page('sobre', [$site]);
        $c = $this->page('contato', [$main, $site]);
        $ids = static fn(): array => array_map(static fn(object $p): int => (int)$p->id, Db::all('SELECT id FROM pages WHERE ' . Contents::where('page') . ' ORDER BY id'));

        Sites::use($site);
        self::assertSame([$b, $c], $ids());
        self::assertFalse(Contents::visible('page', $a));
        Sites::use(Sites::ALL);
        self::assertSame([$a, $b, $c], $ids());
        self::assertTrue(Contents::taken('page', 'sobre', $a, [$main, $site]));
        self::assertFalse(Contents::taken('page', 'sobre', $a, [$main]));
    }

    public function testUnmarkedContentBelongsToTheMainSite(): void
    {
        $site = $this->second();
        $id = Db::insert('pages', ['title' => 'x', 'uri' => 'x', 'content' => 'x', 'status' => 'post']);
        self::assertSame([Sites::main()->id], Contents::sites('page', $id));
        self::assertTrue(Contents::taken('page', 'x', 0, [Sites::main()->id]));
        Sites::use($site->id);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM pages WHERE ' . Contents::where('page')));
        Sites::use(Sites::main()->id);
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM pages WHERE ' . Contents::where('page')));
    }

    public function testHomeDraftsBannersAndLooksStayInTheirSite(): void
    {
        $site = $this->second();
        Modules::replace($site, ['inicial', 'destaques', 'aparencia']);
        Sites::use($site->id);
        self::assertArrayNotHasKey('products', HomePage::types());
        $page = HomePage::read(['sections' => ['t' => ['type' => 'text', 'show' => '1', 'title' => 'Só da clínica', 'text' => 'x']]]);
        HomePage::publish(HomePage::saveDraft($page, 0, 1), 1);
        $banner = Banners::save(null, ['title' => 'Da clínica', 'sites' => [(string)$site->id]], ['cover' => 'images/x.jpg'], 1);
        $look = Looks::current('store');
        self::assertSame('Só da clínica', HomePage::current()['sections'][0]['title']);
        self::assertCount(1, Banners::grouped()['home']);

        Sites::use(Sites::main()->id);
        self::assertNotSame('Só da clínica', HomePage::current()['sections'][0]['title'] ?? null);
        self::assertNull(Banners::find($banner));
        self::assertNull(Looks::find('store', (int)$look->id));
        self::assertArrayHasKey('products', HomePage::types());
    }

    public function testStorePoliciesAreNotLinkedFromAnotherSite(): void
    {
        $site = $this->second();
        $uri = (string)Db::value("SELECT uri FROM pages WHERE template='privacidade' AND status='post'");
        if ($uri === '') {
            $uri = 'privacidade';
            Db::insert('pages', ['title' => 'Privacidade', 'uri' => $uri, 'content' => 'x', 'status' => 'post', 'template' => 'privacidade']);
        }
        self::assertArrayHasKey('privacidade', Policies::addresses());
        Sites::use($site->id);
        self::assertSame([], Policies::addresses());
        Sites::use(Sites::main()->id);
    }

    public function testFormMustSayWhereOnlyWhenThereIsMoreThanOneSite(): void
    {
        self::assertSame([Sites::main()->id], Contents::chosen([]));
        $id = $this->second()->id;
        self::assertSame([$id], Contents::chosen(['sites' => [(string)$id, '999', ['x']]]));
        $this->expectException(ShopException::class);
        Contents::chosen(['sites' => ['999']]);
    }

    public function testMenusAndLookBelongToEachSite(): void
    {
        $site = $this->second();
        Sites::use($site->id);
        self::assertSame('#2f4423', Store::profile('brand.theme.primary'));
        self::assertArrayNotHasKey('featured', Site::blocks());
        Site::saveMenus(['header_mode' => 'custom', 'header' => [['label' => 'Agendar', 'link' => 'https://agenda.test/x']]]);

        Sites::use(Sites::main()->id);
        self::assertNull(Site::menus()['items']);
        Sites::use($site->id);
        self::assertSame('Agendar', Site::menus()['items'][0][0]);
    }

    public function testCompanyModuleCreatesItsTablesOnceAndSeparatesOwners(): void
    {
        $site = $this->second();
        Modules::set($site, 'negocio', true);
        Modules::set(Sites::main(), 'negocio', true);
        self::assertSame(1, (int)Db::value("SELECT COUNT(*) FROM module_migrations WHERE module_slug='meu-negocio'"));

        $open = static fn(object $s): \MovesCode\MeuNegocio\Business => new \MovesCode\MeuNegocio\Business(\Source\Core\Connect::getInstance(), "site:{$s->id}", $s->name, new \MovesCode\MeuNegocio\Options(), null);
        $open($site)->addEntry(['tipo' => 'out', 'categoria' => 'consumo', 'descricao' => 'Energia', 'valor' => '100,00', 'vencimento' => date('Y-m-d')]);
        self::assertSame(10000, $open($site)->month(date('Y-m'))['out_open']);
        self::assertSame(0, $open(Sites::main())->month(date('Y-m'))['out_open']);
    }

    public function testEveryPanelAddressHasAnOwnerOrIsAlwaysOpen(): void
    {
        $free = ['/', '/login', '/login/codigo', '/seguranca', '/mensalidade', '/atendimento', '/sair', '/logoff', '/dash', '/buscar', '/trocar-site', '/sites', '/sites/{id}', '/site-novo', '/modulos', '/historico', '/historico/p/{page}', '/ops/{errcode}'];
        $core = ['/media', '/espaco', '/users', '/user', '/settings', '/versions'];
        $file = (string)file_get_contents(dirname(__DIR__, 2) . '/container/cms/studio/v1/routes.php');
        preg_match_all('/\$route->(?:get|post)\("([^"$]+)"/', substr($file, 0, (int)strpos($file, '/** SITE */')), $found);
        foreach (array_unique($found[1]) as $path) {
            $known = in_array($path, $free, true) || array_filter($core, static fn(string $c): bool => $path === $c || str_starts_with($path, "{$c}/"));
            self::assertTrue($known || Modules::owner("/painel{$path}", 'painel') !== null, "Sem dono: {$path}");
        }
    }
}
