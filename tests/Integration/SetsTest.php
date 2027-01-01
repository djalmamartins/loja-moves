<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Controllers\Studio\Shop;
use Source\Core\Controller;
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\OrderMailer;
use Source\Services\Shop\Orders;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Stock;
use Source\Services\Shop\StockAlerts;
use Source\Services\Shop\Store;
use Source\Support\Message;

/** Conjunto montado pelo cliente: uma peça de cada categoria. */
final class SetsTest extends ShopTestCase
{
    private int $tops;
    private int $bottoms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tops = $this->category('Tops');
        $this->bottoms = $this->category('Calcinhas');
    }

    private function category(string $name, ?int $parent = null): int
    {
        return Db::insert('shop_categories', ['name' => $name, 'slug' => Catalog::uniqueSlug('shop_categories', $name), 'parent_id' => $parent]);
    }

    private function productOf(int $variant): int
    {
        return (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variant]);
    }

    private function piece(int $category, string $price = '100.00', int $stock = 9): int
    {
        $variant = $this->variant($stock, $price);
        Db::insert('shop_product_categories', ['product_id' => $this->productOf($variant), 'category_id' => $category]);
        return $variant;
    }

    /** @return array{0:int,1:list<int>} conjunto e partes */
    private function set(string $percent = '10', ?array $categories = null, string $name = 'Conjunto verão'): array
    {
        $id = Db::insert('shop_bundles', ['name' => $name, 'slug' => Catalog::uniqueSlug('shop_bundles', $name), 'percent' => $percent]);
        $slots = [];
        foreach ($categories ?? [$this->tops, $this->bottoms] as $i => $category) {
            $slots[] = Db::insert('shop_bundle_slots', ['bundle_id' => $id, 'label' => ['Parte de cima', 'Parte de baixo', 'Extra'][$i], 'category_id' => $category, 'position' => $i]);
        }
        return [$id, $slots];
    }

    private function refuses(string $message, callable $work): void
    {
        try {
            $work();
            self::fail("Deveria recusar: {$message}");
        } catch (ShopException $exception) {
            self::assertSame($message, $exception->getMessage());
        }
    }

    public function testCustomerPicksAnyPieceOfEachCategoryAndPaysTheSetPrice(): void
    {
        [$top, $bottom, $other] = [$this->piece($this->tops, '120.00'), $this->piece($this->category('Fio', $this->bottoms), '80.00'), $this->piece($this->bottoms, '60.00')];
        [$id, $slots] = $this->set();
        $page = Bundles::find('conjunto-verao', true);
        self::assertSame([18000, 16200], [$page->full, $page->price], 'O preço inicial é o das peças mais baratas.');
        self::assertSame(['Cor' => ['Preto'], 'Tamanho' => ['M']], $page->slots[0]->products[0]->choices);

        $cart = Cart::current();
        Bundles::addToCart($id, [$slots[0] => (string)$top, $slots[1] => (string)$bottom], $cart);
        $summary = $cart->summary();
        self::assertSame([20000, 2000, 'Conjunto verão'], [$summary->subtotal, $summary->discount, $summary->promo->label]);
        self::assertSame([$top, $bottom], array_column($summary->promo->sets[0]['pieces'], 'variant'));

        $cart->set($bottom, 0);
        self::assertSame([0, []], [$cart->summary()->discount, $cart->summary()->promo->sets], 'Sem uma peça, o desconto sai.');
        $cart->add($other, 1);
        self::assertSame(1800, $cart->summary()->discount, 'Outra peça da mesma categoria completa o conjunto.');
    }

    public function testAddressOpensWithOnePieceOfEachPartMarked(): void
    {
        [$top, $spare, $bottom] = array_map($this->productOf(...), [$this->piece($this->tops), $this->piece($this->tops), $this->piece($this->bottoms)]);
        [, $slots] = $this->set();
        $page = Bundles::find('conjunto-verao', true);
        $mark = static fn(int $product): array => ['product' => $product, 'variant' => 0];
        self::assertSame([$slots[0] => $mark($top)], Bundles::chosen($page, [$top], []));
        self::assertSame([$slots[0] => $mark($top), $slots[1] => $mark($bottom)], Bundles::chosen($page, [$bottom, $top, $spare], []), 'A ordem no endereço não importa, e cada parte fica com uma peça.');
        self::assertSame([], Bundles::chosen($page, [999999], []));
    }

    public function testMissingOrForeignChoiceStopsThePurchaseWithAClearWarning(): void
    {
        [$top, $bottom] = [$this->piece($this->tops), $this->piece($this->bottoms)];
        [$id, $slots] = $this->set();
        $cart = Cart::current();
        $name = Db::value('SELECT name FROM shop_products WHERE id=:p', ['p' => $this->productOf($bottom)]);
        $this->refuses("Falta escolher cor e tamanho de {$name}.", fn() => Bundles::addToCart($id, [$slots[0] => $top, $slots[1] => ''], $cart, [$slots[1] => $this->productOf($bottom)]));
        $this->refuses('Falta escolher uma peça em Parte de baixo.', fn() => Bundles::addToCart($id, [$slots[0] => $top], $cart));
        $this->refuses('Falta escolher uma peça em Parte de baixo.', fn() => Bundles::addToCart($id, [$slots[0] => $top, $slots[1] => $top], $cart));
        $this->refuses('Falta escolher uma peça em Parte de cima.', fn() => Bundles::addToCart($id, [$slots[0] => [$top], $slots[1] => $bottom], $cart));
        self::assertSame(0, $cart->count());
        Db::update('shop_variants', $bottom, ['active' => 0]);
        $this->refuses('Falta escolher uma peça em Parte de baixo.', fn() => Bundles::addToCart($id, [$slots[0] => $top, $slots[1] => $bottom], $cart));
    }

    public function testSoldOutPieceAddsNothing(): void
    {
        [$top, $bottom] = [$this->piece($this->tops), $this->piece($this->bottoms, '100.00', 1)];
        [$id, $slots] = $this->set();
        $chosen = [$slots[0] => $top, $slots[1] => $bottom];
        $cart = Cart::current();
        Bundles::addToCart($id, $chosen, $cart);
        $name = Db::value('SELECT name FROM shop_products WHERE id=:p', ['p' => $this->productOf($bottom)]);
        $this->refuses("Não temos mais uma unidade de {$name} nesta opção.", fn() => Bundles::addToCart($id, $chosen, $cart));
        self::assertSame(2, $cart->count());
        self::assertTrue(Bundles::any());
        self::assertCount(1, Bundles::available($this->productOf($top)));
        Stock::adjust($bottom, 0, null);
        self::assertFalse(Bundles::any());
        self::assertSame([], Bundles::available());
    }

    public function testSwappingOnePieceKeepsTheOthersAndFailsWithoutLosingAnything(): void
    {
        [$top, $bottom, $new, $gone] = [$this->piece($this->tops), $this->piece($this->bottoms), $this->piece($this->bottoms, '50.00'), $this->piece($this->bottoms, '50.00', 0)];
        [$id, $slots] = $this->set();
        $cart = Cart::current();
        Bundles::addToCart($id, [$slots[0] => $top, $slots[1] => $bottom], $cart);
        $cart->add($top, 1);
        self::assertSame([$slots[0] => ['product' => $this->productOf($top), 'variant' => $top], $slots[1] => ['product' => $this->productOf($bottom), 'variant' => $bottom]], Bundles::chosen(Bundles::find('conjunto-verao', true), [], [$top, $bottom]));

        Bundles::addToCart($id, [$slots[0] => $top, $slots[1] => $new], $cart, [], [$top, $bottom]);
        $items = array_map(static fn(object $i): int => (int)$i->quantity, array_column($cart->items(), null, 'variant_id'));
        ksort($items);
        self::assertSame([$top => 2, $new => 1], $items);
        self::assertSame(1500, $cart->summary()->discount);

        $this->refuses('Não temos mais uma unidade de ' . Db::value('SELECT name FROM shop_products WHERE id=:p', ['p' => $this->productOf($gone)]) . ' nesta opção.', fn() => Bundles::addToCart($id, [$slots[0] => $top, $slots[1] => $gone], $cart, [], [$top, $new]));
        self::assertSame([3, 1500], [$cart->count(), $cart->summary()->discount]);
    }

    public function testEachUnitCountsOnceEvenWhenAPieceFitsTwoParts(): void
    {
        $parent = $this->category('Praia');
        $child = $this->category('Saias', $parent);
        $any = $this->piece($parent, '50.00');
        $skirt = $this->piece($child, '100.00');
        $this->set('10', [$parent, $child]);
        $cart = Cart::current();
        $cart->add($skirt, 1);
        self::assertSame(0, $cart->summary()->discount, 'A mesma unidade não ocupa duas partes.');
        $cart->add($any, 1);
        self::assertSame(1500, $cart->summary()->discount, 'A saia cede a primeira parte para a peça que só serve nela.');
        $cart->set($any, 3);
        self::assertSame(1500, $cart->summary()->discount);
        $cart->set($skirt, 2);
        self::assertSame(3000, $cart->summary()->discount, 'Duas saias e três peças fecham dois conjuntos, não um só com as duas saias.');
        $cart->set($any, 1);
        self::assertSame(2000, $cart->summary()->discount, 'Quando só dá para fechar um, vale o de maior desconto.');
    }

    public function testDoesNotStackWithAnotherAutomaticDiscount(): void
    {
        [$top, $bottom] = [$this->piece($this->tops), $this->piece($this->bottoms)];
        $this->set('10');
        $ready = Db::insert('shop_bundles', ['name' => 'Kit pronto', 'slug' => 'kit-pronto', 'percent' => '15']);
        foreach ([$top, $bottom] as $i => $variant) {
            Db::insert('shop_bundle_items', ['bundle_id' => $ready, 'product_id' => $this->productOf($variant), 'position' => $i]);
        }
        $cart = Cart::current();
        $cart->add($top, 1);
        $cart->add($bottom, 1);
        self::assertSame([3000, 'Kit pronto'], [$cart->summary()->discount, $cart->summary()->promo->label]);
        Db::insert('shop_discount_tiers', ['kind' => 'quantity', 'minimum' => '2', 'percent' => '20']);
        Db::insert('shop_coupons', ['code' => 'DEZ', 'type' => 'percent', 'value' => '10']);
        $cart->applyCoupon('DEZ');
        $summary = $cart->summary();
        self::assertSame([4000, 1600, 14400], [$summary->promo->discount, $summary->coupon_discount, $summary->total]);
        self::assertCount(1, $summary->promo->sets);
    }

    public function testOfferPriceIsTheBaseAndStockIsReservedAndReturned(): void
    {
        [$top, $bottom] = [$this->piece($this->tops), $this->piece($this->bottoms)];
        [$id, $slots] = $this->set('10');
        Db::insert('shop_campaigns', ['name' => 'Verão', 'percent' => '50', 'scope' => 'category', 'category_id' => $this->tops, 'starts_at' => '2020-01-01 00:00:00', 'ends_at' => '2099-01-01 00:00:00']);
        Store::set('cashback.enabled', '1');
        Store::set('cashback.percent', '10');
        $cart = Cart::current();
        Bundles::addToCart($id, [$slots[0] => $top, $slots[1] => $bottom], $cart);
        self::assertSame([15000, 1500], [$cart->summary()->subtotal, $cart->summary()->discount]);
        self::assertSame(1350, $cart->summary()->cashback, 'O cashback conta só o que foi pago.');
        $order = Orders::place($cart, self::customer(), Freight::quotes('30130010', $cart->summary())[0], bin2hex(random_bytes(16)), null);
        self::assertSame(['Conjunto verão' => 1500], Orders::discounts($order));
        self::assertSame([[9, 1], [9, 1]], [$this->stock($top), $this->stock($bottom)]);

        Db::run('DELETE FROM shop_bundles');
        $sets = Orders::sets(Orders::find((int)$order->id));
        self::assertSame(['Conjunto verão', 1, ['Preto / M', 'Preto / M']], [$sets[0]['name'], $sets[0]['quantity'], array_column($sets[0]['pieces'], 'options')]);
        [, $html] = OrderMailer::render($order, Orders::items((int)$order->id), 'created');
        self::assertStringContainsString('<strong>Conjunto verão</strong>', $html);
        self::assertStringContainsString($sets[0]['pieces'][0]['name'] . ' Preto / M + ' . $sets[0]['pieces'][1]['name'], $html);

        Orders::transition((int)$order->id, 'cancelled');
        self::assertSame([[9, 0], [9, 0]], [$this->stock($top), $this->stock($bottom)]);
    }

    public function testRemovedCategoryTakesTheSetOutInsteadOfDiscountingFewerPieces(): void
    {
        [$top, $bottom, $extra] = [$this->piece($this->tops), $this->piece($this->bottoms), $this->category('Cangas')];
        $this->piece($extra);
        $this->set('10', [$this->tops, $this->bottoms, $extra]);
        self::assertCount(1, Bundles::available());
        Db::run('DELETE FROM shop_categories WHERE id=:id', ['id' => $extra]);
        $cart = Cart::current();
        $cart->add($top, 1);
        $cart->add($bottom, 1);
        self::assertSame([], Bundles::available());
        self::assertSame(0, $cart->summary()->discount);
    }

    public function testWholesaleOnlyStoreDoesNotOfferSets(): void
    {
        [$top, $bottom] = [$this->piece($this->tops), $this->piece($this->bottoms)];
        [$id, $slots] = $this->set();
        Store::set('wholesale.mode', 'only');
        self::assertSame([false, [], null], [Bundles::any(), Bundles::available(), Bundles::find('conjunto-verao')]);
        $this->refuses('Este kit não está mais disponível.', fn() => Bundles::addToCart($id, [$slots[0] => $top, $slots[1] => $bottom], Cart::current()));
    }

    public function testPiecePhotoFollowsTheColorEvenInABigCatalog(): void
    {
        $this->set();
        $top = $this->productOf($this->piece($this->tops));
        $this->piece($this->bottoms);
        foreach (range(1, 60) as $n) {
            Db::insert('shop_product_images', ['product_id' => $top, 'path' => "images/cor-{$n}.webp", 'option_value' => "Cor {$n}", 'position' => $n]);
        }
        $photos = Bundles::find('conjunto-verao', true)->slots[0]->products[0]->photos;
        self::assertSame([60, 'images/cor-60.webp'], [count($photos), $photos['Cor 60']]);
    }

    /** @return array{0:int,1:array<string,array<string,int>>} modelo completo e as variações: peça => "Cor Tamanho" => variação */
    private function whole(array $colors = ['Azul', 'Preto'], array $bottomColors = ['Azul', 'Verde'], int $stock = 5): array
    {
        $id = Db::insert('shop_bundles', ['name' => 'Biquíni Clássico', 'slug' => Catalog::uniqueSlug('shop_bundles', 'Biquíni Clássico'), 'percent' => '10', 'whole' => 1, 'match_option' => 'Cor']);
        $variants = [];
        foreach ([['top', $this->tops, $colors, '100.00'], ['calcinha', $this->bottoms, $bottomColors, '80.00']] as $n => [$piece, $category, $own, $price]) {
            $product = Db::insert('shop_products', ['name' => ucfirst($piece) . ' clássico', 'slug' => Catalog::uniqueSlug('shop_products', $piece), 'status' => 'active']);
            Db::insert('shop_product_categories', ['product_id' => $product, 'category_id' => $category]);
            foreach ($own as $color) {
                foreach (['P', 'M'] as $size) {
                    $variants[$piece]["{$color} {$size}"] = Db::insert('shop_variants', ['product_id' => $product, 'sku' => "W{$product}-{$color}-{$size}", 'options_json' => json_encode(['Cor' => $color, 'Tamanho' => $size]), 'price' => $price, 'stock' => $stock]);
                }
            }
            Db::run('INSERT INTO shop_bundle_items (bundle_id, product_id, position, label) VALUES (:b, :p, :n, :l)', ['b' => $id, 'p' => $product, 'n' => $n, 'l' => $n ? 'Parte de baixo' : 'Parte de cima']);
        }
        return [$id, $variants];
    }

    private function choice(int ...$variants): array
    {
        return array_combine(array_map($this->productOf(...), $variants), $variants);
    }

    public function testModeloCompletoLevaUmTamanhoDeCadaPecaNaMesmaCor(): void
    {
        [$id, $v] = $this->whole();
        $this->set('10', null, 'Monte o seu');
        $kit = Bundles::wholes(null, 'clássico')[0];
        self::assertSame(['Azul'], $kit->values);
        self::assertSame(18000, $kit->full);
        self::assertSame(16200, $kit->price);
        $cart = Cart::current();
        $this->refuses('Falta escolher cor e tamanho de Calcinha clássico.', fn() => Bundles::addToCart($id, $this->choice($v['top']['Azul P']), $cart));
        $this->refuses('Em Biquíni Clássico, todas as peças são iguais em cor. Para misturar, escolha cada peça separada.', fn() => Bundles::addToCart($id, $this->choice($v['top']['Azul P'], $v['calcinha']['Verde M']), $cart));
        self::assertSame(0, $cart->count());
        Bundles::addToCart($id, $this->choice($v['top']['Azul P'], $v['calcinha']['Azul M']), $cart);
        $summary = $cart->summary();
        self::assertSame(1800, $summary->promo->discount);
        // O nome é o do modelo, e o desconto do "Monte o seu" não entra por cima.
        self::assertSame(['Biquíni Clássico'], array_column($summary->promo->sets, 'name'));
    }

    public function testModeloCompletoNaoJuntaCoresDiferentesNoCarrinho(): void
    {
        [, $v] = $this->whole();
        $cart = Cart::current();
        $cart->add($v['top']['Preto P'], 1);
        $cart->add($v['calcinha']['Azul M'], 1);
        self::assertSame(0, $cart->summary()->promo->discount);
        $cart->add($v['top']['Azul M'], 1);
        self::assertSame(1800, $cart->summary()->promo->discount);
    }

    public function testCorSemEstoqueNumaPecaApareceEsgotadaEOConjuntoFicaNoFimComoEsgotado(): void
    {
        [, $v] = $this->whole(['Azul', 'Preto'], ['Azul', 'Preto']);
        $out = fn(string $color) => Db::run('UPDATE shop_variants SET stock=0 WHERE id IN (:a, :b)', ['a' => $v['calcinha']["{$color} P"], 'b' => $v['calcinha']["{$color} M"]]);
        $out('Azul');
        $kit = Bundles::available(null, 9, true)[0];
        self::assertSame(['Azul'], $kit->sold);
        self::assertSame('Preto', $kit->open);
        $out('Preto');
        self::assertSame([], Bundles::available(null, 9, true));
        $kit = Bundles::wholes(null, 'clássico')[0];
        self::assertSame([true, ['Preto', 'Azul'], 0], [$kit->out, $kit->sold, Bundles::card($kit)->available]);
        self::assertSame('Parte de baixo: tudo', Bundles::shortageLabel(Bundles::shortage((int)$kit->id)));
        $this->whole();
        self::assertSame([false, true], array_column(Bundles::wholes(null, 'clássico'), 'out'), 'O esgotado vai para o fim.');

        StockAlerts::add($v['calcinha']['Preto P'], 'ana@example.com');
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_stock_alerts'));
        Db::run("UPDATE shop_products SET status='draft' WHERE id=:p", ['p' => $this->productOf($v['top']['Azul P'])]);
        self::assertNull(Bundles::find($kit->slug), 'Em rascunho, fica fora da loja.');
    }

    public function testPecaQueAcabaNoCarrinhoLevaATrocaDoConjunto(): void
    {
        [$id, $v] = $this->whole();
        $cart = Cart::current();
        Bundles::addToCart($id, $this->choice($v['top']['Azul P'], $v['calcinha']['Azul M']), $cart);
        Db::run('UPDATE shop_variants SET stock=0 WHERE id=:v', ['v' => $v['calcinha']['Azul M']]);
        self::assertSame('Parte de baixo: Azul / M', Bundles::shortageLabel(Bundles::shortage($id)));
        $summary = $cart->summary();
        self::assertFalse($summary->sellable);
        $slug = Db::value('SELECT slug FROM shop_bundles WHERE id=:b', ['b' => $id]);
        self::assertSame(['', "/kit/{$slug}?trocar={$v['top']['Azul P']},{$v['calcinha']['Azul M']}"], array_map(static fn(int $i): string => array_column($summary->items, 'swap', 'variant_id')[$i], [$v['top']['Azul P'], $v['calcinha']['Azul M']]));
    }

    public function testModeloCompletoApareceNaCategoriaQueTemTodasAsPecas(): void
    {
        [$id] = $this->whole();
        $parent = $this->category('Biquínis');
        self::assertSame([], Bundles::wholes($parent));
        Db::run('UPDATE shop_categories SET parent_id=:p WHERE id IN (:a, :b)', ['p' => $parent, 'a' => $this->tops, 'b' => $this->bottoms]);
        self::assertSame([$id], array_map(static fn(object $k): int => (int)$k->id, Bundles::wholes($parent)));
        self::assertSame([], Bundles::wholes($this->tops));
    }

    public function testFotoDoModeloAcompanhaACorEFaltandoUsaADasPecas(): void
    {
        [$id, $v] = $this->whole(['Azul', 'Preto'], ['Azul', 'Preto']);
        Db::insert('shop_bundle_images', ['bundle_id' => $id, 'path' => 'inteiro-preto.webp', 'option_value' => 'Preto']);
        Db::insert('shop_product_images', ['product_id' => $this->productOf($v['top']['Azul P']), 'path' => 'top-azul.webp', 'option_value' => 'Azul']);
        $kit = Bundles::available(null, 9, true)[0];
        self::assertSame([['path' => 'inteiro-preto.webp', 'value' => 'Preto'], ['path' => 'top-azul.webp', 'value' => 'Azul']], $kit->photos);
        $card = Bundles::card($kit);
        self::assertSame(['inteiro-preto.webp', 'top-azul.webp', "/kit/{$kit->slug}"], [$card->image, $card->image_hover, $card->href]);
    }

    /** O cadastro do painel: a tela manda a primeira parte nos campos do produto e as outras em "parts". */
    private function register(array $change = [], ?int $product = null): object
    {
        $screen = (new \ReflectionClass(Shop::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Controller::class, 'message'))->setValue($screen, new Message());
        $grid = [];
        foreach (['variants' => ['P', 'M'], 'parts[7][variants]' => ['M', 'G', 'GG']] as $prefix => $sizes) {
            foreach ($sizes as $i => $size) {
                foreach (["[options][Cor]" => 'Preto', "[options][Tamanho]" => $size, '[price]' => $prefix === 'variants' ? '100,00' : '80,00', '[stock]' => (string)($i + 2), '[active]' => '1'] as $field => $value) {
                    $grid[] = ["{$prefix}[{$i}]{$field}", $value];
                }
            }
        }
        $data = array_replace_recursive([
            'name' => '', 'status' => 'active', 'brand' => 'Sal', 'categories' => [(string)$this->tops], 'grid' => json_encode($grid),
            'set' => ['on' => '1', 'name' => 'Biquíni Sol', 'label' => 'Parte de cima', 'percent' => '10', 'match_option' => 'Cor'],
            'parts' => [7 => ['label' => 'Parte de baixo', 'categories' => [(string)$this->bottoms]]],
        ], $change);
        $data = (new \ReflectionMethod(Shop::class, 'unpackGrid'))->invoke(null, $data);
        (new \ReflectionMethod(Shop::class, 'saveSet'))->invoke($screen, $data, $product ? Catalog::productById($product) : null, 1);
        $set = Db::one('SELECT * FROM shop_bundles ORDER BY id DESC LIMIT 1');
        $set->pieces = array_map(static fn(object $r): object => Catalog::productById((int)$r->product_id), Db::all('SELECT product_id FROM shop_bundle_items WHERE bundle_id=:b ORDER BY position', ['b' => $set->id]));
        return $set;
    }

    public function testUmCadastroSoCriaAsDuasPartesEOConjunto(): void
    {
        $set = $this->register(['set' => ['apart' => '1']]);
        [$top, $bottom] = $set->pieces;
        self::assertSame(['Parte de cima Biquíni Sol', 'Parte de baixo Biquíni Sol', 'active', 'active', 'Sal'], [$top->name, $bottom->name, $top->status, $bottom->status, $bottom->brand]);
        self::assertSame([[2, 3], [2, 3, 4]], array_map(static fn(object $p): array => array_map(static fn(object $v): int => (int)$v->stock, $p->variants), $set->pieces));
        self::assertSame(['M', 'G', 'GG'], array_map(static fn(object $v): string => $v->options['Tamanho'], $bottom->variants));
        self::assertCount(5, array_unique(array_column([...$top->variants, ...$bottom->variants], 'sku')), 'Sem SKU, a loja cria um para cada linha.');
        $kit = Bundles::find($set->slug);
        self::assertSame([16200, ['Parte de cima', 'Parte de baixo']], [$kit->price, array_column($kit->products, 'label')]);
        self::assertNotNull(Catalog::product($top->slug));

        Bundles::addToCart((int)$set->id, $this->choice((int)$top->variants[0]->id, (int)$bottom->variants[2]->id), $cart = Cart::current());
        self::assertSame([16200, true], [$cart->summary()->total, $cart->summary()->sellable]);
    }

    public function testParteSoDoConjuntoNaoSeVendeSozinha(): void
    {
        $set = $this->register();
        [$top, $bottom] = $set->pieces;
        self::assertSame(['set', 'set'], [$top->status, $bottom->status]);
        self::assertNull(Catalog::product($top->slug));
        self::assertSame($set->slug, Bundles::slugOf($top->slug));
        self::assertSame(0, Catalog::listing([], 'novidades', 10)['total']);
        self::assertCount(1, Bundles::wholes(null), 'Aparece em "Todos os produtos", onde as partes não estão.');

        $cart = Cart::current();
        [$topId, $bottomId] = [(int)$top->variants[1]->id, (int)$bottom->variants[0]->id];
        $this->refuses('Esta peça só é vendida no conjunto.', static fn() => $cart->add($topId, 1));
        Bundles::addToCart((int)$set->id, $this->choice($topId, $bottomId), $cart);
        self::assertTrue($cart->summary()->sellable);
        $cart->set($topId, 2);
        self::assertSame([true, false], array_map(static fn(int $v): bool => array_column($cart->items(), 'loose', 'variant_id')[$v], [$topId, $bottomId]), 'Dois de cima e um de baixo não fecham dois conjuntos.');
        $cart->set($bottomId, 2);
        self::assertTrue($cart->summary()->sellable);
        $quote = Freight::quotes('30130010', $cart->summary())[0];
        $cart->set($bottomId, 0);
        self::assertSame([false, 'Biquíni Sol'], [$cart->summary()->sellable, $cart->items()[0]->set->name]);
        $this->refuses('Parte de cima Biquíni Sol só é vendido no conjunto. Volte ao carrinho e confira as peças.', static fn() => Orders::place($cart, self::customer(), $quote, bin2hex(random_bytes(16)), null));
    }

    public function testRascunhoGuardaAEscolhaDeVenderSeparado(): void
    {
        $asked = static fn(object $set): bool => (new \ReflectionMethod(Shop::class, 'setsOf'))->invoke(null, (int)$set->pieces[0]->id)[(int)$set->id]->apart;
        $set = $this->register(['status' => 'draft']);
        self::assertSame(['draft', false], [$set->pieces[0]->status, $asked($set)]);
        self::assertTrue($asked($this->register(['status' => 'draft', 'set' => ['apart' => '1']])));
    }

    public function testEditarOConjuntoAproveitaProdutoExistenteEDesfazerVoltaARascunho(): void
    {
        $ready = $this->productOf($this->piece($this->bottoms, '70.00'));
        $set = $this->register(['parts' => [7 => ['link' => (string)$ready]]]);
        self::assertSame([$ready, 'set'], [(int)$set->pieces[1]->id, $set->pieces[1]->status]);
        $variant = (int)$set->pieces[1]->variants[0]->id;
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_jobs WHERE dedupe_key=:k', ['k' => "channel.sync:{$variant}"]), 'O anúncio da peça que saiu de venda sozinha é avisado.');
        $this->refuses('Escolha um produto diferente para cada parte.', fn() => $this->register(['grid' => '', 'variants' => [['id' => (string)$set->pieces[0]->variants[0]->id, 'sku' => 'A', 'price' => '9', 'active' => '1']], 'parts' => [7 => ['link' => (string)$set->pieces[0]->id]], 'set' => ['id' => (string)$set->id]], (int)$set->pieces[0]->id));
        $this->refuses('Dê um nome ao conjunto.', fn() => $this->register(['set' => ['name' => '']]));

        Db::run('DELETE FROM shop_bundles WHERE id=:b', ['b' => $set->id]);
        Bundles::release();
        self::assertSame(['draft', 'draft'], array_map(static fn(object $p): string => Catalog::productById((int)$p->id)->status, $set->pieces));
    }
}
