<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

final class SiteTest extends ShopTestCase
{
    /** @return array{0:array,1:callable} */
    private function home(array $change = []): array
    {
        return [$change + ['order' => ['manifesto', 'hero'], 'show' => ['hero' => '1']], static fn(string $field, int $i): ?string => null];
    }

    public function testHomeKeepsOrderAndVisibilityAndAddsMissingBlocksAtTheEnd(): void
    {
        Site::saveHome(...$this->home());

        $blocks = Site::blocks();
        self::assertSame(['manifesto', 'hero'], array_slice(array_keys($blocks), 0, 2));
        self::assertFalse($blocks['manifesto']);
        self::assertTrue($blocks['hero']);
        self::assertCount(count(Site::BLOCKS), $blocks);
    }

    public function testTextsLoseHtmlAndResetBringsTheProfileBack(): void
    {
        $default = Store::profile('texts.topbar');
        Site::saveHome(...$this->home(['texts' => ['topbar' => '<b>Frete</b> grátis', 'desconhecido' => 'x']]));
        self::assertSame('Frete grátis', Store::profile('texts.topbar'));
        self::assertNull(Store::profile('texts.desconhecido'));
        self::assertTrue(Site::customized('texts'));

        Site::reset('home');
        self::assertSame($default, Store::profile('texts.topbar'));
        self::assertFalse(Site::customized('texts'));
    }

    public function testRemovedBenefitsDoNotComeBackFromTheProfile(): void
    {
        Site::saveHome(...$this->home(['benefits' => [['icon' => 'inexistente', 'title' => 'Só esta', 'text' => '']]]));

        self::assertSame([['box', 'Só esta', '']], Store::profile('benefits'));
    }

    public function testBannerNeedsAnImageThatTheStoreAlreadyHas(): void
    {
        $banner = ['title' => 'Nova', 'link' => '/ofertas', 'image' => '../../.env'];
        try {
            Site::saveHome(...$this->home(['benefits' => [], 'banners' => [$banner]]));
            self::fail('A imagem fora da biblioteca foi aceita.');
        } catch (ShopException $e) {
            self::assertStringContainsString('Escolha uma imagem', $e->getMessage());
        }
        self::assertFalse(Site::customized('home'), 'Nada pode ser salvo pela metade.');
    }

    public function testGalleryKeepsUpToSixImagesOfTheStoreAndIgnoresTheRest(): void
    {
        $photos = Store::profile('gallery');
        self::assertCount(6, $photos);
        $row = ['image' => $photos[2]['image'], 'link' => '/ofertas'];
        Site::saveHome(...$this->home(['gallery' => [$row, ['image' => '../../.env', 'link' => '/'], ...array_fill(0, 6, $row)]]));

        self::assertSame($row, Store::profile('gallery.0'));
        self::assertCount(5, Store::profile('gallery'), 'Seis linhas lidas, menos a que aponta para fora da biblioteca.');
        Site::reset('home');
        self::assertSame($photos, Store::profile('gallery'));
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
