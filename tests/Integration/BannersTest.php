<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Banners;
use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;

final class BannersTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Db::run('DELETE FROM slides');
    }

    public function testBannersAppearOnlyInTheirPlaceAndPeriod(): void
    {
        $this->banner(['title' => 'Sempre']);
        $this->banner(['title' => 'Rascunho', 'status' => 'draft']);
        $this->banner(['title' => 'Já foi', 'ends_at' => date('Y-m-d\TH:i', time() - 3600)]);
        $later = $this->banner(['title' => 'Ainda vem', 'starts_at' => date('Y-m-d\TH:i', time() + 3600)]);
        $this->banner(['title' => 'Faixa', 'place' => 'strip', 'show_text' => '1']);

        self::assertSame(['Sempre'], $this->titles('home'));
        self::assertSame(['Faixa'], $this->titles('strip'));
        self::assertSame('waiting', Banners::state(Banners::find($later)));
        self::assertSame(0, (int)Banners::shown('strip')[0]->show_text, 'Só o carrossel escreve sobre a imagem.');

        Db::update('slides', $later, ['starts_at' => date('Y-m-d H:i:s', time() - 60)]);
        self::assertSame(['Sempre', 'Ainda vem'], $this->titles('home'), 'Entra sozinho na hora marcada.');
        foreach ([1, 2, 3, 4] as $step) { // A lista do painel mostra também rascunhos e encerrados; no topo, subir não faz nada.
            Banners::move($later, true);
        }
        self::assertSame(['Ainda vem', 'Sempre'], $this->titles('home'));
    }

    public function testTopShowsUpToTwelve(): void
    {
        foreach (range(1, 13) as $n) {
            $this->banner(['title' => "Banner {$n}"]);
        }
        self::assertSame(array_map(static fn(int $n): string => "Banner {$n}", range(1, 12)), $this->titles('home'));
    }

    public function testCategoryUsesTheNearestBanner(): void
    {
        $parent = Db::insert('shop_categories', ['name' => 'Mãe', 'slug' => 'mae']);
        $child = Db::insert('shop_categories', ['name' => 'Filha', 'slug' => 'filha', 'parent_id' => $parent]);
        $row = static fn(int $id): object => Db::one('SELECT * FROM shop_categories WHERE id=:i', ['i' => $id]);

        $this->banner(['title' => 'Geral', 'place' => 'category']);
        $this->banner(['title' => 'Da mãe', 'place' => 'category', 'category_id' => $parent]);
        self::assertSame(['Da mãe'], $this->titles('category', $row($child)));
        $this->banner(['title' => 'Da filha', 'place' => 'category', 'category_id' => $child]);
        self::assertSame(['Da filha'], $this->titles('category', $row($child)));
        self::assertSame(['Da mãe'], $this->titles('category', $row($parent)));
        Db::run('UPDATE slides SET status="draft" WHERE title<>"Geral"');
        self::assertSame(['Geral'], $this->titles('category', $row($child)));
    }

    public function testIncompleteBannersAreRefused(): void
    {
        foreach ([['title' => ''], ['link' => 'javascript:alert(1)'], ['place' => 'category', 'category_id' => 999999], ['starts_at' => '2026-02-31T10:00'], ['starts_at' => '2027-01-02T10:00', 'ends_at' => '2027-01-01T10:00']] as $bad) {
            try {
                $this->banner($bad);
                self::fail('Aceitou ' . json_encode($bad));
            } catch (ShopException) {
                self::addToAssertionCount(1);
            }
        }
        $this->expectExceptionMessage('Escolha uma imagem');
        Banners::save(null, ['title' => 'Sem foto', 'status' => 'post'], [], 1);
    }

    public function testEditingKeepsImagesAndOrder(): void
    {
        $id = $this->banner(['title' => 'A']);
        $this->banner(['title' => 'A']);
        Banners::save(Banners::find($id), ['title' => 'A2', 'status' => 'post', 'remove_mobile' => '1'], [], 1);
        $banner = Banners::find($id);
        self::assertSame(['images/a.jpg', null, 1], [$banner->cover, $banner->cover_mobile, (int)$banner->sort_order]);
    }

    private function banner(array $data): int
    {
        return Banners::save(null, $data + ['title' => 'Banner', 'status' => 'post'], ['cover' => 'images/a.jpg', 'cover_mobile' => 'images/b.jpg'], 1);
    }

    private function titles(string $place, ?object $category = null): array
    {
        return array_column(Banners::shown($place, $category), 'title');
    }
}
