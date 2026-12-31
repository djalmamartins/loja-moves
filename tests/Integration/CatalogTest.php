<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;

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
}
