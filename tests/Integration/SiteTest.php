<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

final class SiteTest extends ShopTestCase
{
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

    public function testAppearancePicksReadableTextAndRefusesLightFooter(): void
    {
        $none = static fn(string $field): ?string => null;
        Site::saveAppearance(['primary' => '#0A6B5A', 'accent' => '#ffcd24', 'footer' => '#101010', 'radius' => '99'], $none);
        self::assertSame('#0a6b5a', Store::profile('brand.theme.primary'));
        self::assertSame('#ffffff', Store::profile('brand.theme.on-primary'));
        self::assertSame('#141218', Store::profile('brand.theme.on-accent'));
        self::assertSame('24px', Store::profile('brand.theme.radius'));

        self::assertNotSame('#763da0', Store::profile('brand.theme.secondary'), 'O tom de apoio acompanha a cor principal.');

        $this->expectException(ShopException::class);
        Site::saveAppearance(['primary' => '#0a6b5a', 'accent' => '#ffcd24', 'footer' => '#eeeeee'], $none);
    }

    public function testStoreBrandNeverChangesTheCmsSignature(): void
    {
        $before = [cms('name'), cms('maker'), cms('color')];
        Site::saveAppearance(['primary' => '#0a6b5a', 'accent' => '#ffcd24', 'footer' => '#101010'], static fn(string $field): ?string => null);

        self::assertSame($before, [cms('name'), cms('maker'), cms('color')]);
    }
}
