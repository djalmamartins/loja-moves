<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Banners;
use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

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

    public function testMerchantChoosesHowLongEachBannerStays(): void
    {
        Db::run("DELETE FROM shop_settings WHERE name LIKE 'banners.%'");
        Store::forget();
        self::assertSame(' data-auto="7"', Banners::auto(), 'Quem nunca escolheu continua com a troca de antes.');
        Banners::saveMotion(['auto' => '1', 'seconds' => '5']);
        self::assertSame(' data-auto="5"', Banners::auto());
        foreach (['2', '31', '', 'x', ['5']] as $wrong) {
            try {
                Banners::saveMotion(['auto' => '1', 'seconds' => $wrong]);
                self::fail('Aceitou um tempo fora do limite.');
            } catch (ShopException) {
                self::assertSame(5, Banners::seconds());
            }
        }
        Banners::saveMotion(['seconds' => '9']);
        self::assertSame('', Banners::auto());
        self::assertSame(9, Banners::pace(), 'Desligado, o tempo fica guardado para quando ligar de novo.');
        Db::run("DELETE FROM shop_settings WHERE name LIKE 'banners.%'");
        Store::forget();
    }

    public function testHeightIsOneForTheWholeTop(): void
    {
        $this->banner(['title' => 'Topo']);
        $this->banner(['title' => 'Categoria', 'place' => 'category']);
        $home = Banners::shown('home');
        self::assertSame('', Banners::stage($home) . Banners::ruler($home), 'Sem escolher, nada muda na loja.');
        self::assertSame('(max-width:900px)', Banners::media($home));
        self::assertSame(1350, Banners::crop($home, 1350));
        Banners::saveMotion(['auto' => '1', 'seconds' => '5', 'height' => 'full']);
        self::assertSame(' data-stage="full"', Banners::stage($home));
        self::assertNull(Banners::crop($home, 1350), 'Com altura escolhida, a loja não corta a arte antes da tela.');
        self::assertSame('', Banners::stage(Banners::shown('category')), 'O topo da categoria segue a própria medida.');
        self::assertSame('', Banners::stage([(object)['title' => 'Capa de landing page']]));
        foreach (['x', '', ['full'], null] as $wrong) {
            Banners::saveMotion(['auto' => '1', 'seconds' => '5', 'height' => $wrong]);
            self::assertSame('full', Banners::height());
        }
        Db::run("DELETE FROM shop_settings WHERE name LIKE 'banners.%'");
        Store::forget();
    }

    public function testFocusIsKeptOnlyWhenItIsAPointOfTheImage(): void
    {
        $id = $this->banner(['title' => 'Foco', 'focus' => '30 07', 'focus_mobile' => '10 10', 'fit' => 'below']);
        $row = static fn(): object => Db::one('SELECT * FROM slides WHERE id=:i', ['i' => $id]);
        self::assertSame(['30 7', '10 10', 'below'], [$row()->focus, $row()->focus_mobile, $row()->fit]);
        self::assertSame(' style="--focus:30% 7%;--focus-mobile:10% 10%" data-focus data-focus-mobile data-fit="below"', Banners::frame($row()));
        Db::update('slides', $id, ['focus_mobile' => null]);
        self::assertSame(' style="--focus:30% 7%" data-focus data-fit="below"', Banners::frame($row()), 'O ponto do computador não mexe na imagem do celular.');
        foreach (['101 0', '-1 5', '5', '5 5"', "5 5\n", ['5 5'], ''] as $wrong) {
            Db::update('slides', $id, ['focus' => null]);
            Banners::save($row(), ['title' => 'Foco', 'place' => 'home', 'status' => 'post', 'show_text' => '1', 'focus' => $wrong, 'fit' => 'x'], [], 1);
            self::assertSame([null, 'auto'], [$row()->focus, $row()->fit]);
        }
        Banners::save($row(), ['title' => 'Foco', 'place' => 'home', 'status' => 'post', 'show_text' => '1', 'focus_mobile' => '10 10', 'remove_mobile' => '1'], [], 1);
        self::assertSame(' data-fit="auto"', Banners::frame($row()), 'Sem imagem de celular, não há foco de celular.');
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

    public function testCategoryShowsAllItsOwnAndNeverMixesLevels(): void
    {
        $id = Db::insert('shop_categories', ['name' => 'Praia', 'slug' => 'praia-teste']);
        foreach (['Um' => $id, 'Dois' => $id, 'Geral A' => 0, 'Geral B' => 0] as $title => $category) {
            $this->banner(['title' => $title, 'place' => 'category', 'category_id' => $category]);
        }
        $row = Db::one('SELECT * FROM shop_categories WHERE id=:i', ['i' => $id]);
        self::assertSame(['Um', 'Dois'], $this->titles('category', $row));
        Db::run('UPDATE slides SET status="draft" WHERE category_id=:c', ['c' => $id]);
        self::assertSame(['Geral A', 'Geral B'], $this->titles('category', $row));
    }

    public function testPanelKnowsHowMuchIsCut(): void
    {
        $file = dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/' . CONF_UPLOAD_IMAGE_DIR . '/corte-teste.png';
        is_dir(dirname($file)) || mkdir(dirname($file), 0755, true);
        imagepng(imagecreatetruecolor(192, 90), $file);
        try {
            $banner = (object)['place' => 'category', 'show_text' => 0, 'cover' => CONF_UPLOAD_IMAGE_DIR . '/corte-teste.png', 'cover_mobile' => null];
            self::assertSame(-56, Banners::cut($banner));
            self::assertSame(0, Banners::cut($banner, true), 'Sem imagem do celular não há o que medir.');
            $banner->place = 'home';
            self::assertSame(-6, Banners::cut($banner), 'No padrão, a arte mais alta que 850 perde o que passa.');
            $banner->place = 'strip';
            self::assertSame(-90, Banners::cut($banner));
        } finally {
            unlink($file);
        }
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
