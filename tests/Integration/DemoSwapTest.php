<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\DemoSwap;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Redirects;
use Source\Services\Shop\Store;

/** Troca do catálogo de exemplo da Tribo: o antigo sai da vitrine e o que é da loja fica. */
final class DemoSwapTest extends ShopTestCase
{
    private static function catalog(): array
    {
        return require dirname(__DIR__, 2) . '/database/demo/loja-da-tribo/catalog.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        Db::run('DELETE FROM slides');
    }

    protected function tearDown(): void
    {
        Db::run('DELETE FROM slides');
        parent::tearDown();
    }

    public function testCatalogHasAPhotoForEachColorAndSkusThatDoNotRepeat(): void
    {
        $catalog = self::catalog();
        $names = array_column($catalog['categories'], 'name');
        $values = Store::original()['options'];
        $skus = [];
        foreach ($catalog['products'] as $product) {
            self::assertSame([], array_diff($product['categories'], $names), $product['name']);
            foreach ($product['images'] as $color => $file) {
                self::assertFileExists(dirname(__DIR__, 2) . "/database/demo/loja-da-tribo/images/{$file}");
            }
            $colors = array_unique(array_filter(array_map(static fn(array $variant): string => $variant['options']['Cor'] ?? '', $product['variants'])));
            if (count($colors) > 1) {
                self::assertSame([], array_diff($colors, array_keys($product['images'])), "{$product['name']}: falta foto de uma cor.");
            }
            self::assertSame([], array_diff($colors, $values['Cor']['values'], []), $product['name']);
            self::assertSame([], array_diff($colors, array_keys($values['Cor']['swatches'])), $product['name']);
            array_push($skus, ...array_column($product['variants'], 'sku'));
        }
        self::assertSame($skus, array_values(array_unique($skus)));
    }

    public function testOldDemoLeavesTheStoreAndWhatBelongsToTheOwnerStays(): void
    {
        $catalog = self::catalog();
        $category = Db::insert('shop_categories', ['name' => 'Sneakers', 'slug' => 'sneakers', 'image' => 'images/demo/cat-sneakers.webp']);
        Db::insert('shop_categories', ['name' => 'Roupas', 'slug' => 'roupas', 'image' => 'images/demo/cat-roupas.webp']);
        $old = $this->variant();
        Db::update('shop_variants', $old, ['sku' => 'CAM-LOJ-PRE-M']);
        $product = (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:id', ['id' => $old]);
        Db::update('shop_products', $product, ['name' => 'Camiseta LOJ', 'slug' => 'camiseta-loj']);
        $mine = $this->variant();
        $order = $this->order($old);
        Db::insert('slides', ['title' => 'Antigo', 'uri' => 'tribo-que-vive-o-real', 'content' => '', 'cover' => 'images/demo/slide-1.webp', 'status' => 'post']);
        Db::insert('slides', ['title' => 'Meu', 'uri' => 'meu', 'content' => '', 'cover' => 'images/2026/meu.webp', 'status' => 'post']);
        Store::set('site.menus', json_encode(['items' => [['Sneakers', '/categoria/sneakers']]]));
        Store::set('site.texts', json_encode(['topbar' => 'Frete da casa']));
        $draft = HomePage::current();
        $draft['sections'][0]['show'] = false;
        HomePage::saveDraft($draft, 0, 0);

        $result = DemoSwap::clear($catalog);
        self::assertSame(1, $result['archived']);
        self::assertSame([Db::value('SELECT p.name FROM shop_products p JOIN shop_variants v ON v.product_id=p.id WHERE v.id=:id', ['id' => $mine])], $result['others']);
        self::assertSame(0, DemoSwap::clear($catalog)['archived'], 'Repetir depois de uma falha não muda nada.');
        self::assertFalse(DemoSwap::done());
        DemoSwap::dress($catalog, 0, static fn(string $file): string => "images/demo/{$file}");
        self::assertTrue(DemoSwap::done());

        $row = Db::one('SELECT status, slug FROM shop_products WHERE id=:id', ['id' => $product]);
        self::assertSame(['archived', 'camiseta-loj-anterior'], [$row->status, $row->slug]);
        self::assertSame('camiseta-loj', Catalog::uniqueSlug('shop_products', 'Camiseta LOJ'));
        self::assertSame('CAM-LOJ-PRE-M', Db::value('SELECT sku FROM shop_order_items WHERE order_id=:o', ['o' => $order->id]));
        self::assertStringEndsWith('/categoria/camisetas', (string)Redirects::find('/produto/camiseta-loj'));
        self::assertStringEndsWith('/categoria/tenis', (string)Redirects::find('/categoria/sneakers'));
        self::assertSame('Tênis', Db::value('SELECT name FROM shop_categories WHERE id=:id', ['id' => $category]));
        self::assertSame('roupas', Db::value("SELECT c.slug FROM shop_categories c JOIN shop_categories f ON f.parent_id=c.id WHERE f.slug='camisetas'"));
        self::assertSame(['draft', 'post'], [Db::value("SELECT status FROM slides WHERE uri='tribo-que-vive-o-real'"), Db::value("SELECT status FROM slides WHERE uri='meu'")]);
        self::assertSame([['Tênis', '/categoria/tenis']], json_decode((string)Store::stored('site.menus'), true)['items']);

        $page = HomePage::current();
        self::assertSame('Frete da casa', $page['texts']['topbar']);
        $sections = array_column($page['sections'], null, 'id');
        self::assertSame([true], array_column($sections['banners']['items'], 'whole'));
        self::assertSame([5, true], [$sections['latest']['count'], $sections['latest']['carousel']]);
        self::assertNull(HomePage::draft());
        self::assertContains('Rascunho guardado na troca', array_column(HomePage::versions(), 'note'));
        self::assertStringNotContainsStringIgnoringCase('sneaker', json_encode([$page, Store::original()]));
    }

    public function testStoreAlreadySwappedGetsOnlyTheMiddleBannerAndKeepsWhatWasEdited(): void
    {
        Store::set('demo.troca', 'tribo-2026');
        foreach (['tribo-real', 'tribo-tenis', 'tribo-pista'] as $i => $uri) {
            Db::insert('slides', ['title' => $uri, 'uri' => $uri, 'content' => '', 'cover' => "images/demo/{$uri}.webp", 'link' => $i === 1 ? '/ofertas' : '/loja', 'status' => 'post', 'sort_order' => $i]);
        }
        $page = HomePage::current();
        $mine = ['title' => 'Minha', 'link' => '/loja', 'image' => 'brand/loja-da-tribo/mural-1.webp'];
        foreach ($page['sections'] as &$section) {
            if ($section['id'] === 'banners') {
                $section['items'] = [...array_map(static fn(string $name): array => ['title' => $name, 'text' => '', 'button' => '', 'link' => '/loja', 'image' => "brand/loja-da-tribo/chamada-{$name}.webp"], ['radical', 'moletons', 'asfalto', 'acessorios']), $mine];
            } elseif ($section['id'] === 'featured') {
                $section['title'] = 'Título dele';
            } elseif ($section['id'] === 'latest') {
                [$section['count'], $section['carousel']] = [10, false];
            }
        }
        unset($section);
        $page['texts']['topbar'] = 'Faixa dele';
        HomePage::publish(HomePage::saveDraft($page, 0, 0), 0);
        $page['texts']['topbar'] = 'Faixa do rascunho';
        HomePage::saveDraft($page, 0, 0);

        self::assertTrue(DemoSwap::needsHome());
        self::assertSame([], DemoSwap::adjust(0));
        self::assertTrue(DemoSwap::needsBrands());

        foreach ([[HomePage::current(), 'Faixa dele'], [HomePage::draft()->page, 'Faixa do rascunho']] as [$now, $topbar]) {
            $sections = array_column($now['sections'], null, 'id');
            self::assertSame(['brand/loja-da-tribo/chamada-tenis.webp', $mine['image']], array_column($sections['banners']['items'], 'image'));
            self::assertSame(['/ofertas', true], [$sections['banners']['items'][0]['link'], $sections['banners']['items'][0]['whole']]);
            self::assertSame([5, true, 'Título dele', $topbar], [$sections['latest']['count'], $sections['latest']['carousel'], $sections['featured']['title'], $now['texts']['topbar']]);
        }
        self::assertSame(['tribo-real', 'tribo-pista'], array_column(Db::all("SELECT uri FROM slides WHERE status='post' ORDER BY sort_order"), 'uri'));
        self::assertSame([], HomePage::problems(HomePage::current()));
    }

    public function testOnlyAsfaltoProductsStillMarkedAsTriboChangeBrand(): void
    {
        Store::set('demo.troca', 'tribo-2026-2');
        $brand = static fn(int $variant): string => (string)Db::value('SELECT p.brand FROM shop_products p JOIN shop_variants v ON v.product_id=p.id WHERE v.id=:v', ['v' => $variant]);
        $set = static fn(int $variant, array $row) => Db::update('shop_products', (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variant]), $row);
        [$renamed, $named, $tribo, $chosen] = [$this->variant(), $this->variant(), $this->variant(), $this->variant()];
        Db::update('shop_variants', $renamed, ['sku' => 'TR-BAS-ROX-U']);
        $set($renamed, ['brand' => 'Tribo', 'name' => 'Boné da rua']);
        $set($named, ['brand' => 'Tribo', 'name' => 'Regata Asfalto']);
        $set($tribo, ['brand' => 'Tribo']);
        $set($chosen, ['brand' => 'Outra', 'name' => 'Camiseta Asfalto']);

        self::assertSame(2, DemoSwap::brands(self::catalog()));
        self::assertTrue(DemoSwap::done());
        self::assertSame(['Asfalto', 'Asfalto', 'Tribo', 'Outra'], array_map($brand, [$renamed, $named, $tribo, $chosen]));
    }
}
