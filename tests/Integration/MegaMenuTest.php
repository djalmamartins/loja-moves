<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Banners;
use Source\Services\Shop\Db;
use Source\Services\Shop\MegaMenu;
use Source\Services\Shop\Site;

final class MegaMenuTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Db::run('DELETE FROM shop_product_categories');
        Db::run('DELETE FROM shop_categories');
        Db::run('DELETE FROM shop_products');
    }

    public function testThreeLevelsBecomeTabsColumnsAndLinks(): void
    {
        $main = $this->category('Masculino');
        $shoes = $this->category('Calçados', $main);
        $this->category('Corrida', $shoes);
        $deep = $this->category('Casual', $shoes);
        $this->category('Couro', $deep);
        $this->category('Meias', $main);
        $this->category('Escondida', $main, 0);
        $this->category('Kits prontos');

        $tabs = MegaMenu::tabs();
        self::assertSame(['Masculino', 'Kits prontos'], array_column($tabs, 'label'));
        self::assertSame(['Calçados', 'Mais em Masculino'], array_column($tabs[0]['columns'], 'title'));
        self::assertSame(['Corrida', 'Casual', 'Couro'], array_column($tabs[0]['columns'][0]['items'], 0), 'O quarto nível entra na mesma coluna.');
        self::assertSame('Ver tudo de Calçados', $tabs[0]['columns'][0]['all'][0]);
        self::assertSame(['Meias'], array_column($tabs[0]['columns'][1]['items'], 0));
        self::assertSame([], $tabs[1]['columns'], 'Sem nada dentro, é só um link.');
    }

    public function testMenuItemsThatRepeatACategoryAreRecognised(): void
    {
        $this->category('Tênis', $this->category('Roupas'));
        $this->category('Kits');
        $items = Site::links([['Roupas', '/categoria/roupas', [['Tênis', '/categoria/tenis']]], ['Kits', '/categoria/kits', [['Contato', '/contato']]], ['Ofertas', '/ofertas'], ['Tênis', '/categoria/tenis'], ['Fora', 'https://example.com']]);
        self::assertSame([true, false, false, false, false], array_map(static fn(array $item): bool => MegaMenu::repeats($item, MegaMenu::tabs()), $items));
    }

    public function testNothingIsLostWhenThereAreTooManyCategories(): void
    {
        $main = $this->category('Loja');
        foreach (range(1, 6) as $n) {
            $this->category("Folha {$n}", $this->category("Grupo {$n}", $main));
        }
        foreach (range(1, 9) as $n) {
            $this->category("Outra {$n}");
        }
        $tabs = MegaMenu::tabs();
        self::assertCount(8, $tabs);
        self::assertSame(['Grupo 1', 'Grupo 2', 'Grupo 3', 'Mais em Loja'], array_column($tabs[0]['columns'], 'title'));
        self::assertSame(['Grupo 4', 'Grupo 5', 'Grupo 6'], array_column($tabs[0]['columns'][3]['items'], 0));
        self::assertSame('Mais categorias', $tabs[7]['label']);
        self::assertSame(['Outra 7', 'Outra 8', 'Outra 9'], array_column($tabs[7]['columns'][0]['items'], 0));
    }

    public function testBrandsPhotoAndBannerComeFromTheCatalogue(): void
    {
        $main = $this->category('Roupas');
        $child = $this->category('Camisetas', $main);
        foreach (['Zeta', 'Alfa'] as $brand) {
            $product = Db::insert('shop_products', ['name' => $brand, 'slug' => strtolower($brand), 'status' => 'active', 'brand' => $brand]);
            Db::insert('shop_product_categories', ['product_id' => $product, 'category_id' => $child]);
            Db::insert('shop_product_images', ['product_id' => $product, 'path' => "images/{$brand}.jpg"]);
        }
        Banners::save(null, ['title' => 'Do menu', 'status' => 'post', 'place' => 'menu', 'category_id' => $main], ['cover' => 'images/a.jpg'], 1);

        $tabs = MegaMenu::tabs();
        self::assertSame(['Roupas', 'Marcas'], array_column($tabs, 'label'));
        self::assertSame([['Alfa', '/categoria/roupas?marca=Alfa'], ['Zeta', '/categoria/roupas?marca=Zeta']], $tabs[0]['columns'][1]['items']);
        self::assertSame('images/Alfa.jpg', $tabs[0]['image'], 'Sem foto própria, usa a do produto mais novo.');
        self::assertSame('Do menu', $tabs[0]['banner']->title);
        self::assertNull($tabs[1]['banner'], 'O banner de uma categoria não aparece em outra.');
    }

    public function testStoreKeepsTheSimpleMenuUntilChanged(): void
    {
        self::assertSame('simple', Site::menus()['style']);
        Site::saveMenus(['header_mode' => 'auto', 'style' => 'mega']);
        self::assertSame('mega', Site::menus()['style']);
        Site::saveMenus(['header_mode' => 'auto', 'style' => 'x']);
        self::assertSame('simple', Site::menus()['style']);
    }

    private int $position = 0;

    private function category(string $name, ?int $parent = null, int $active = 1): int
    {
        return Db::insert('shop_categories', ['name' => $name, 'slug' => str_slug($name), 'parent_id' => $parent, 'active' => $active, 'position' => ++$this->position]);
    }
}
