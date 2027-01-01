<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\ProductPage;

final class CatalogTest extends ShopTestCase
{
    private function names(array $filters): array
    {
        $names = array_column(Catalog::listing($filters)['items'], 'name');
        sort($names);
        return $names;
    }

    private function product(string $name, string $brand, ?string $compareAt = null, string $status = 'active'): int
    {
        $id = Db::insert('shop_products', ['name' => $name, 'slug' => strtolower($name), 'brand' => $brand, 'status' => $status]);
        Db::run('UPDATE shop_variants SET compare_at=:c WHERE id=:id', ['c' => $compareAt, 'id' => $this->variant(5, '50.00', [], $id)]);
        return $id;
    }

    public function testFiltersByBrandOfferAndChosenProducts(): void
    {
        self::assertFalse(Catalog::hasOffers());
        $first = $this->product('Alfa', 'LOJ', '80.00');
        $this->product('Beta', 'LOJ');
        $this->product('Gama', 'Asfalto', '50.00');
        $draft = $this->product('Delta', 'Oculta', '90.00', 'draft');

        self::assertSame(['Alfa', 'Beta'], $this->names(['brand' => 'LOJ']));
        self::assertSame(['Alfa'], $this->names(['offers' => true]), 'preço riscado igual ao preço não é oferta');
        self::assertTrue(Catalog::hasOffers());
        self::assertSame(['Alfa'], $this->names(['ids' => [$first, $draft]]), 'rascunho não aparece nos favoritos');
        self::assertSame(['Asfalto', 'LOJ'], array_column(Catalog::brands(), 'brand'));
    }

    public function testCardShowsTheOldPriceOfTheCheapestVariant(): void
    {
        $id = $this->product('Alfa', 'LOJ', '80.00');
        $large = $this->variant(5, '120.00', ['Tamanho' => 'G'], $id);
        Db::run('UPDATE shop_variants SET compare_at=200 WHERE id=:id', ['id' => $large]);
        self::assertSame('80.00', Catalog::listing()['items'][0]->compare_at, 'o de 200 é de outro tamanho');

        Db::run("UPDATE shop_variants SET compare_at=NULL WHERE product_id=:p AND id<>:id", ['p' => $id, 'id' => $large]);
        self::assertSame(0.0, (float)Catalog::listing()['items'][0]->compare_at);
    }

    public function testASingleColorIsNotAChoiceAndASoldOutOneIsLeftOut(): void
    {
        $one = $this->product('Chapeu', 'LOJ');
        Db::run('DELETE FROM shop_variants WHERE product_id=:p', ['p' => $one]);
        $this->variant(5, '50.00', ['Cor' => 'Verde', 'Tamanho' => 'M'], $one);
        $product = Catalog::productById($one, true);
        self::assertSame(['Cor'], ProductPage::lone($product->variants), 'tamanho único continua aparecendo');
        self::assertSame(['Tamanho' => ['M']], ProductPage::offered(ProductPage::choices($product), $product->variants));

        $this->variant(0, '50.00', ['Cor' => 'Azul', 'Tamanho' => 'M'], $one);
        $this->variant(2, '50.00', ['Cor' => 'Roxo', 'Tamanho' => 'M'], $one);
        $this->variant(0, '50.00', ['Cor' => 'Roxo', 'Tamanho' => 'G'], $one);
        $product = Catalog::productById($one, true);
        self::assertSame([], ProductPage::lone($product->variants));
        self::assertSame(['Azul'], ProductPage::gone('Cor', $product->variants), 'Roxo ainda tem no M');
        self::assertSame([], ProductPage::gone('Tamanho', $product->variants));
        $offered = ProductPage::offered(ProductPage::choices($product), $product->variants);
        self::assertEqualsCanonicalizing(['Verde', 'Roxo'], $offered['Cor']);
        self::assertEqualsCanonicalizing(['M', 'G'], $offered['Tamanho']);

        Db::run('UPDATE shop_variants SET stock=0');
        self::assertSame([], ProductPage::gone('Cor', Catalog::productById($one, true)->variants), 'tudo esgotado: as cores ficam para o aviso');
    }

    public function testColorFilterOnlyOffersWhatTheListHas(): void
    {
        foreach (['Alfa' => ['Preto', 5], 'Beta' => ['Roxo', 5], 'Gama' => ['Azul', 0]] as $name => [$color, $stock]) {
            $id = $this->product($name, $name === 'Beta' ? 'Asfalto' : 'LOJ');
            Db::run('DELETE FROM shop_variants WHERE product_id=:p', ['p' => $id]);
            $this->variant($stock, '50.00', ['Cor' => $color, 'Tamanho' => 'M'], $id);
        }
        $all = Catalog::optionValues();
        $shown = Catalog::listedColors($all, []);
        self::assertEqualsCanonicalizing(['Preto', 'Roxo'], $shown['Cor'], 'Azul está esgotado');
        self::assertSame(['M'], $shown['Tamanho']);
        self::assertSame(['Tamanho' => ['M']], Catalog::listedColors($all, ['brand' => 'LOJ']), 'uma cor só não é filtro');
        self::assertSame(['Tamanho' => ['M']], Catalog::listedColors($all, ['search' => 'Beta']));
        self::assertEqualsCanonicalizing(['Preto', 'Roxo'], Catalog::listedColors($all, ['options' => ['Cor' => 'Preto']])['Cor'], 'marcar uma não esconde as outras');
        self::assertSame(['Azul'], Catalog::listedColors($all, ['brand' => 'LOJ', 'search' => 'Gama', 'options' => ['Cor' => 'Azul']])['Cor'], 'a marcada fica para dar para desmarcar');
    }
}
