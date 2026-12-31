<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Brands;
use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;

/** Página Marcas: a marca nasce dos produtos e o painel só muda a apresentação. */
final class BrandsTest extends ShopTestCase
{
    private function product(string $brand, ?string $photo = null, string $status = 'active'): void
    {
        $id = (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $this->variant()]);
        Db::update('shop_products', $id, ['brand' => $brand, 'status' => $status]);
        if ($photo) {
            Db::insert('shop_product_images', ['product_id' => $id, 'path' => $photo]);
        }
    }

    public function testProfileGivesImageAndOrderAndOthersUseProductPhotos(): void
    {
        $this->product('Asfalto');
        $this->product('Tribo');
        $this->product('Tribo');
        $this->product('Alfa', 'images/alfa.jpg');
        $this->product('Fora', null, 'draft');

        $brands = Brands::all();
        self::assertSame(['Tribo', 'Asfalto', 'Alfa'], array_column($brands, 'brand'));
        self::assertSame(2, (int)$brands[0]->products);
        self::assertSame('brand/loja-da-tribo/marca-asfalto.webp', $brands[1]->image);
        self::assertSame(['', ['images/alfa.jpg']], [$brands[2]->image, $brands[2]->photos]);
        self::assertSame('Tribo', Brands::find('tribo')->brand);
        self::assertNull(Brands::find('Fora'));
        self::assertNull(Brands::find(''));
    }

    public function testSavingOneBrandKeepsTheOthersAndTheImageThatWasNotChanged(): void
    {
        $this->product('Asfalto', 'images/bone.jpg');
        $this->product('Tribo');
        Brands::save('Asfalto', null, ' Da rua ', 0);
        self::assertSame(['brand/loja-da-tribo/marca-asfalto.webp', 'Da rua'], [Brands::find('Asfalto')->image, Brands::find('Asfalto')->text]);
        self::assertSame('brand/loja-da-tribo/marca-tribo.webp', Brands::find('Tribo')->image);
        Brands::save('Asfalto', '', 'Da rua', 0);
        self::assertSame(['images/bone.jpg'], Brands::find('Asfalto')->photos);

        $this->expectException(ShopException::class);
        Brands::save('Não existe', null, '', 1);
    }
}
