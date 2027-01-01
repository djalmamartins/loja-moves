<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\CheckoutLook;
use Source\Services\Shop\Db;
use Source\Services\Shop\Looks;
use Source\Services\Shop\Payments;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

final class SiteTest extends ShopTestCase
{
    public function testCompanyDataIsOptionalAndKeepsWhatTheFormDidNotSend(): void
    {
        self::assertSame(['store_legal_name' => '', 'store_hours' => ''], Site::company());
        Site::saveCompany(['store_legal_name' => ' Loja <b>Exemplo</b>  Ltda ', 'store_hours' => 'Segunda a sexta, das 9h às 18h']);
        Site::saveCompany(['store_hours' => '']);
        self::assertSame(['store_legal_name' => 'Loja Exemplo Ltda', 'store_hours' => ''], Site::company());
    }

    public function testUnsafeLinksAreRefused(): void
    {
        foreach (['javascript:alert(1)', '//outro.com', 'http://inseguro.com', '/a"onclick=', 'ofertas'] as $link) {
            try {
                Site::link($link);
                self::fail("Aceitou {$link}");
            } catch (ShopException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame('/ofertas?p=2', Site::link(' /ofertas?p=2 '));
        self::assertSame('https://moves.com.br/x', Site::link('https://moves.com.br/x'));
    }

    public function testMenusAreSavedAndUnpublishedPagesAreHidden(): void
    {
        Site::saveMenus(['header_mode' => 'custom', 'header' => [['label' => 'Ofertas', 'link' => '/ofertas'], ['label' => 'Sumiu', 'link' => '/p/pagina-que-nao-existe']], 'footer' => [['title' => 'Vazia', 'items' => []]]]);

        $menus = Site::menus();
        self::assertSame([], $menus['footer']);
        self::assertSame(['Ofertas'], array_column(Site::links($menus['items']), 'label'));

        $this->expectException(ShopException::class);
        Site::saveMenus(['header_mode' => 'custom', 'header' => []]);
    }

    public function testMenuItemOpensSubmenu(): void
    {
        Site::saveMenus(['header_mode' => 'custom', 'header' => [
            4 => ['label' => 'Roupas', 'link' => '', 'items' => [7 => ['label' => 'Ofertas', 'link' => '/ofertas'], 9 => ['label' => '', 'link' => ''], 8 => ['label' => 'Marcas', 'link' => '/marcas']]],
            2 => ['label' => 'Kits', 'link' => '/kits', 'items' => [['label' => '', 'link' => '']]],
        ]]);

        self::assertSame([['Roupas', '', [['Ofertas', '/ofertas'], ['Marcas', '/marcas']]], ['Kits', '/kits']], Site::menus()['items'], 'Item sem subitens é guardado como antes.');
        self::assertSame(['Ofertas', 'Marcas'], array_column(Site::links(Site::menus()['items'])[0]['children'], 'label'));
        self::assertSame([], Site::links([['Só rascunho', '', [['Sumiu', '/p/pagina-que-nao-existe']]]]), 'Submenu vazio não aparece.');

        foreach ([['label' => 'Sem destino', 'link' => ''], ['label' => '', 'link' => '', 'items' => [['label' => 'Ofertas', 'link' => '/ofertas']]], ['label' => 'Ruim', 'link' => '/kits', 'items' => [['label' => 'X', 'link' => 'javascript:1']]]] as $row) {
            try {
                Site::saveMenus(['header_mode' => 'custom', 'header' => [$row]]);
                self::fail('Aceitou um item incompleto.');
            } catch (ShopException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAutomaticMenuPutsSubcategoriesInsideTheirCategory(): void
    {
        $new = static fn(string $slug, ?int $parent, int $active = 1): int => (int)Db::insert('shop_categories', ['name' => $slug, 'slug' => $slug, 'parent_id' => $parent, 'position' => -1, 'active' => $active]);
        $root = $new('menu-raiz', null);
        $child = $new('menu-filha', $root);
        $new('menu-neta', $child);
        $new('menu-desligada', $root, 0);

        $items = array_column(Site::automatic(), null, 0);
        self::assertSame(['menu-filha', 'menu-neta'], array_column($items['menu-raiz'][2], 0));
        self::assertArrayNotHasKey('menu-filha', $items);
    }

    public function testAppearancePicksReadableTextAndRefusesLightFooter(): void
    {
        $none = static fn(string $field): ?string => null;
        self::wear(['primary' => '#0A6B5A', 'accent' => '#ffcd24', 'footer' => '#101010', 'radius' => '99'], $none);
        self::assertSame('#0a6b5a', Store::profile('brand.theme.primary'));
        self::assertSame('#ffffff', Store::profile('brand.theme.on-primary'));
        self::assertSame('#141218', Store::profile('brand.theme.on-accent'));
        self::assertSame('24px', Store::profile('brand.theme.radius'));

        self::assertNotSame('#763da0', Store::profile('brand.theme.secondary'), 'O tom de apoio acompanha a cor principal.');

        $this->expectException(ShopException::class);
        self::wear(['primary' => '#0a6b5a', 'accent' => '#ffcd24', 'footer' => '#eeeeee'], $none);
    }

    /** Edita o visual da loja e publica. */
    private static function wear(array $data, callable $upload): void
    {
        $look = Looks::current('store');
        Looks::publish($look, Looks::save($look, Site::readAppearance($data, Looks::brand($look), $upload), $look->revision, 1));
    }

    public function testLooksChangeTheStoreOnlyWhenPublished(): void
    {
        $none = static fn(string $field): ?string => null;
        $before = Store::profile('brand');
        $look = Looks::current('store');
        self::assertFalse($look->pending);
        self::assertEquals($before, Looks::brand($look));

        $data = ['primary' => '#0a6b5a', 'accent' => $before['theme']['accent'], 'footer' => '#101010', 'font_display' => 'archivo', 'title_case' => 'none'];
        $revision = Looks::save($look, Site::readAppearance($data, Looks::brand($look), $none), $look->revision, 1);
        Store::forget();
        self::assertEquals($before, Store::profile('brand'), 'Editar não muda a loja.');
        self::assertTrue(Looks::current('store')->pending);
        try {
            Looks::save($look, [], $look->revision, 1);
            self::fail('Aceitou uma aba antiga.');
        } catch (ShopException) {
            self::addToAssertionCount(1);
        }

        $copy = Looks::find('store', Looks::copy(Looks::current('store'), 1));
        Looks::publish($copy, $copy->revision);
        self::assertSame('#0a6b5a', Store::profile('brand.theme.primary'));
        self::assertSame($before['theme']['on-accent'], Store::profile('brand.theme.on-accent'), 'Cor que não mudou mantém o texto dela.');
        self::assertStringContainsString('Archivo', Store::profile('brand.theme.display'));
        self::assertContains('archivo.woff2', Store::profile('brand.fonts'));

        // O visual anterior ficou guardado como estava na loja, sem a edição que não foi publicada.
        $old = Looks::find('store', (int)$look->id);
        self::assertGreaterThan($revision, $old->revision);
        self::assertEquals($before, Looks::brand($old));
        Looks::publish($old, $old->revision);
        self::assertEquals($before, Store::profile('brand'));

        $this->expectException(ShopException::class);
        Looks::remove(Looks::current('store'));
    }

    public function testSwitchingLayoutsKeepsTheLooksOfEachOne(): void
    {
        $brand = Store::profile('brand');
        $look = Looks::current('store');
        Looks::publish($look, Looks::save($look, ['tagline' => 'Frase nova', 'theme' => ['primary' => '#0a6b5a']], $look->revision, 1));
        $look = Looks::current('store');
        Looks::save($look, ['theme' => ['primary' => '#111111']], $look->revision, 1);

        Looks::activate('outro');
        self::assertSame('Frase nova', Store::profile('brand.tagline'), 'A identidade acompanha a troca.');
        self::assertSame($brand['theme']['primary'], Store::profile('brand.theme.primary'));

        Looks::activate('padrao');
        self::assertSame('#0a6b5a', Store::profile('brand.theme.primary'), 'Volta o publicado, não a edição.');
        self::assertTrue(Looks::current('store')->pending);
        self::assertSame('#111111', Looks::current('store')->data['theme']['primary']);
    }

    public function testCheckoutLook(): void
    {
        Store::set('payment.demo.enabled', '1');
        $keys = array_keys(Payments::options());
        self::assertGreaterThan(1, count($keys));
        self::assertSame([], CheckoutLook::read(['note' => '1', 'payments' => $keys]), 'O padrão não guarda nada.');
        self::assertSame('', CheckoutLook::css(CheckoutLook::current()));

        $data = CheckoutLook::read(['button' => '#ffcc00', 'header' => 'simple', 'payments' => array_reverse($keys), 'preselect' => '1']);
        self::assertFalse($data['note']);
        $look = CheckoutLook::complete($data);
        self::assertSame(array_reverse($keys), array_keys(CheckoutLook::sort(Payments::options(), $look)));
        self::assertStringContainsString('--on-primary:#141218', CheckoutLook::css($look));
        self::assertSame($keys, array_keys(CheckoutLook::sort(Payments::options(), CheckoutLook::complete(['payments' => ['sumiu:pix']]))));

        foreach ([['background' => '#777777'], ['title' => '#eeeeee'], ['button' => 'red;}']] as $bad) {
            try {
                CheckoutLook::read($bad);
                self::fail('Aceitou uma cor ruim.');
            } catch (ShopException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testStoreBrandNeverChangesTheCmsSignature(): void
    {
        $before = [cms('name'), cms('maker'), cms('color')];
        self::wear(['primary' => '#0a6b5a', 'accent' => '#ffcd24', 'footer' => '#101010'], static fn(string $field): ?string => null);

        self::assertSame($before, [cms('name'), cms('maker'), cms('color')]);
    }

    public function testBrandColorComesFromOnePlace(): void
    {
        $root = dirname(__DIR__, 2);
        self::assertSame(cms('color'), cms('panel_accent'));
        self::assertStringContainsString(rawurlencode('fill="' . cms('color') . '"'), cms('icon'));
        self::assertStringContainsString('fill="' . cms('color') . '"', (string)file_get_contents("{$root}/container/cms/studio/v1/assets/images/" . cms('symbol')));
        foreach (['cms/studio/v1/assets/css/cms.css', 'cms/studio/v1/assets/studio.min.css', 'central/assets/central.css', 'central/assets/site.css'] as $file) {
            $css = strtolower((string)file_get_contents("{$root}/container/{$file}"));
            foreach ([cms('color'), '#1f64d6', '#12397f', '#8fb6ff'] as $color) {
                self::assertStringNotContainsString($color, $css, "{$file}: use a variável da cor de destaque.");
            }
        }
    }
}
