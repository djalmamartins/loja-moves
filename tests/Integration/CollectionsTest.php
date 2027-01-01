<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Landings;
use Source\Services\Shop\Picks;
use Source\Services\Shop\ProductPage;

/** Páginas de coleção: peças escolhidas à mão, na cor certa, com compra sem sair da página. */
final class CollectionsTest extends ShopTestCase
{
    private static int $number = 0;

    /** @param array<string,list<int>> $colors cor => estoque em P e M */
    private static function piece(string $name, array $colors, string $status = 'active', string $price = '100.00'): int
    {
        $id = Db::insert('shop_products', ['name' => $name, 'slug' => str_slug($name), 'status' => $status, 'attributes_json' => '[]']);
        foreach ($colors as $color => $stock) {
            foreach (['P', 'M'] as $n => $size) {
                Db::insert('shop_variants', ['product_id' => $id, 'sku' => 'COL-' . ++self::$number, 'options_json' => json_encode(['Cor' => $color, 'Tamanho' => $size], JSON_UNESCAPED_UNICODE), 'price' => $price, 'stock' => $stock[$n], 'position' => self::$number]);
            }
            Db::insert('shop_product_images', ['product_id' => $id, 'path' => 'images/' . str_slug("{$name} {$color}") . '.jpg', 'alt' => '', 'option_value' => $color, 'position' => self::$number]);
        }
        return $id;
    }

    private static function whole(int $top, int $bottom): int
    {
        $id = Db::insert('shop_bundles', ['name' => 'Conjunto Coleção', 'slug' => 'conjunto-colecao', 'percent' => '10.00', 'active' => 1, 'whole' => 1, 'match_option' => 'Cor']);
        foreach (['Parte de cima' => $top, 'Parte de baixo' => $bottom] as $label => $piece) {
            Db::run('INSERT INTO shop_bundle_items (bundle_id, product_id, position, label) VALUES (:b, :p, :n, :l)', ['b' => $id, 'p' => $piece, 'n' => $piece === $top ? 0 : 1, 'l' => $label]);
        }
        Db::insert('shop_bundle_images', ['bundle_id' => $id, 'path' => 'images/folha.jpg', 'option_value' => 'Folha', 'position' => 0]);
        Db::insert('shop_bundle_images', ['bundle_id' => $id, 'path' => 'images/onda.jpg', 'option_value' => 'Onda', 'position' => 1]);
        return $id;
    }

    public function testCardFollowsTheColorOfTheAddress(): void
    {
        self::piece('Chapéu Coleção', ['Folha' => [0, 0], 'Onda' => [1, 2]]);
        $card = Picks::card('/produto/chapeu-colecao?opcao=Onda');
        self::assertSame(['images/chapeu-colecao-onda.jpg', 1, '/produto/chapeu-colecao?opcao=Onda'], [$card->image, $card->available, $card->href]);
        self::assertSame(0, Picks::card('/produto/chapeu-colecao?opcao=Folha')->available);
        self::assertSame('/produto/chapeu-colecao', Picks::card('/produto/chapeu-colecao?opcao=Roxo')->href, 'Cor que não existe abre a peça sem cor.');
        self::assertSame(['Onda', 'Folha'], array_map(static fn(object $c): string => explode('=', $c->href)[1], Picks::cards(['/produto/chapeu-colecao?opcao=Folha', '/produto/chapeu-colecao?opcao=Onda'])), 'Esgotado vai para o fim.');
        self::assertNull(Picks::read('/categoria/x'));
        self::assertNull(Picks::read('https://outro.com/produto/x'));
    }

    public function testWholeModelInOneColor(): void
    {
        self::whole(self::piece('Top Coleção', ['Folha' => [1, 1], 'Onda' => [1, 1]]), self::piece('Calcinha Coleção', ['Folha' => [1, 1], 'Onda' => [0, 0]]));
        $card = Picks::card('/kit/conjunto-colecao?opcao=Folha');
        self::assertSame(['images/folha.jpg', 1, '180.00'], [$card->image, $card->available, (string)$card->price_min]);
        self::assertSame(0, Picks::card('/kit/conjunto-colecao?opcao=Onda')->available);
        self::assertNull(Picks::sheet('/kit/conjunto-colecao?opcao=Onda'));

        $sheet = Picks::sheet('/kit/conjunto-colecao?opcao=Folha');
        self::assertSame('Cor: Folha', $sheet['note']);
        self::assertNull($sheet['match']);
        self::assertSame(['Parte de cima', 'Parte de baixo'], array_column($sheet['pieces'], 'label'));
        foreach ($sheet['pieces'] as $piece) {
            self::assertSame(['Tamanho'], array_column($piece['choices'], 'name'), 'A cor já está decidida.');
            self::assertCount(2, $piece['variants'], 'Só as variações da cor.');
        }
    }

    public function testDraftStaysOutUntilItIsPublished(): void
    {
        $id = self::piece('Maiô Coleção', ['Folha' => [1, 1]], 'draft');
        $link = '/produto/maio-colecao?opcao=Folha';
        $page = HomePage::read(['meta' => ['title' => 'Verão'], 'sections' => ['p' => ['type' => 'products', 'show' => '1', 'source' => 'picked', 'picks' => [$link, $link, '', ['x']], 'buy' => '1']]], true);
        self::assertSame([$link], $page['sections'][0]['picks']);
        self::assertSame([], HomePage::problems($page));
        self::assertSame([], HomePage::ready($page)[0]['items']);
        self::assertSame([true, false, false], [Picks::soon($link), Picks::soon('/produto/nao-existe'), Picks::soon('/categoria/x')]);
        self::assertSame('Maiô Coleção (rascunho)', Picks::choices()['/produto/maio-colecao']);
        Db::run("UPDATE shop_products SET status='active' WHERE id=:i", ['i' => $id]);
        self::assertFalse(Picks::soon($link));
        self::assertSame(['Maiô Coleção'], array_column(HomePage::ready($page)[0]['items'], 'name'));
    }

    public function testEditorPointsToAWrongAddress(): void
    {
        $page = static fn(array $section): array => HomePage::read(['meta' => ['title' => 'Verão'], 'sections' => ['p' => $section + ['type' => 'products', 'show' => '1', 'source' => 'picked']]], true);
        self::assertStringContainsString('escolha os produtos', implode(' ', HomePage::problems($page([]))));
        self::assertStringContainsString('não é de um produto', implode(' ', HomePage::problems($page(['picks' => ['Biquíni azul']]))));
        self::assertStringContainsString('para onde leva o botão', implode(' ', HomePage::problems($page(['picks' => ['/produto/x'], 'button' => 'Ver']))));
    }

    public function testRowsCloseTheWidth(): void
    {
        $sizes = static fn(int $many): array => array_map(count(...), Picks::rows(array_fill(0, $many, ['image' => ''])));
        self::assertSame([[], [1], [4], [3, 2], [3, 3], [3, 4], [3, 3, 3], [3, 3, 4], [4, 4, 4]], array_map($sizes, [0, 1, 4, 5, 6, 7, 9, 10, 12]));
    }

    public function testCollectionPagesGatherThemselves(): void
    {
        $image = 'brand/loja-da-tribo/mural-1.webp';
        $make = static function (string $name) use ($image): int {
            $id = Landings::create($name, 1, 'collection');
            $draft = HomePage::draft($id);
            self::assertSame(['cover', 'looks', 'products', 'collections'], array_column($draft->page['sections'], 'type'));
            $page = HomePage::read(['meta' => ['title' => $name], 'sections' => ['capa' => ['type' => 'cover', 'show' => '1', 'title' => $name, 'image' => $image, 'show_text' => '1'], 'outras' => ['type' => 'collections', 'show' => '1']]], true);
            HomePage::publish(HomePage::saveDraft($page, (int)$draft->revision, 1, $id), 1, $id);
            return $id;
        };
        $first = $make('Praia');
        $make('Cidade');
        Landings::create('Rascunho', 1, 'collection');
        self::assertSame(['Cidade', 'Praia'], array_column(Landings::collections(), 'name'));
        self::assertSame(['Cidade'], array_column(HomePage::ready(HomePage::current($first))[1]['items'], 'name'), 'Uma coleção mostra só as outras.');
        self::assertSame('collection', Landings::find(Landings::copy(Landings::find($first), 1))->kind);
        Landings::show(Landings::find($first), false);
        self::assertSame(['Cidade'], array_column(Landings::collections(), 'name'));
    }

    public function testProductOpensInTheColorWithStock(): void
    {
        self::piece('Camisa Coleção', ['Folha' => [1, 1], 'Onda' => [0, 2]]);
        $product = Catalog::product('camisa-colecao');
        $chosen = ProductPage::options($product, ProductPage::skuOf($product, 'Onda'))['chosen'];
        self::assertSame(['Cor' => 'Onda', 'Tamanho' => 'M'], $chosen->options);
        self::assertNull(ProductPage::skuOf($product, 'Roxo'));
    }
}
