<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Bundles;
use Source\Services\Shop\Campaigns;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Db;
use Source\Services\Shop\Exclusions;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** Categoria ou produto marcado como "não participa de promoções". */
final class ExclusionsTest extends ShopTestCase
{
    private int $sale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sale = Db::insert('shop_categories', ['name' => 'Saldo', 'slug' => 'saldo', 'no_promo' => 1]);
    }

    private function product(int $variant): int
    {
        return (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variant]);
    }

    private function into(int $variant, int ...$categories): int
    {
        foreach ($categories as $category) {
            Db::insert('shop_product_categories', ['product_id' => $this->product($variant), 'category_id' => $category]);
        }
        return $variant;
    }

    private function cart(int ...$variants): Cart
    {
        $_COOKIE = [];
        $cart = Cart::current();
        foreach ($variants as $variant) {
            $cart->add($variant, 1);
        }
        return $cart;
    }

    public function testOneMarkedCategoryIsEnoughAndReachesTheOnesInside(): void
    {
        $inside = Db::insert('shop_categories', ['name' => 'Saldo de verão', 'slug' => 'saldo-verao', 'parent_id' => $this->sale]);
        $other = Db::insert('shop_categories', ['name' => 'Camisas', 'slug' => 'camisas']);
        $both = $this->product($this->into($this->variant(), $other, $inside));
        $free = $this->product($this->into($this->variant(), $other));
        $alone = $this->product($this->variant());
        Db::update('shop_products', $alone, ['no_promo' => 1]);
        self::assertEqualsCanonicalizing([$both, $alone], array_keys(Exclusions::products()));
        self::assertTrue(Exclusions::has($both));
        self::assertFalse(Exclusions::has($free));
        Db::update('shop_categories', $this->sale, ['no_promo' => 0]);
        self::assertSame([$alone], array_keys(Exclusions::products()));
    }

    public function testMixedCartGivesTheAdvantageOnlyToTheOthers(): void
    {
        [$open, $out] = [$this->variant(), $this->into($this->variant(5, '300.00'), $this->sale)];
        Db::insert('shop_discount_tiers', ['kind' => 'subtotal', 'minimum' => '100', 'percent' => '10']);
        Db::insert('shop_coupons', ['code' => 'DEZ', 'type' => 'percent', 'value' => '10']);
        Db::insert('shop_gifts', ['variant_id' => $this->variant(5, '9.00'), 'minimum' => '200.00']);
        Store::set('shipping.free_over', '200');
        Store::set('cashback.enabled', '1');
        Store::set('cashback.percent', '10');
        $cart = $this->cart($open, $out);
        $cart->applyCoupon('DEZ');
        $summary = $cart->summary();
        self::assertSame([40000, 1000, 900, 38100, 9100], [$summary->subtotal, $summary->promo->discount, $summary->coupon_discount, $summary->total, $summary->reached]);
        self::assertSame([true, false], array_column($summary->items, 'promo'));
        self::assertSame([], $summary->gifts, 'o item de fora não ajuda a atingir o brinde');
        self::assertSame(2000, Freight::quotes('30130010', $summary)[0]->price, 'nem o frete grátis');
        $order = Orders::place($cart, self::customer(), Freight::quotes('30130010', $summary)[0], bin2hex(random_bytes(16)), null);
        self::assertSame(['19.00', '381.00'], [$order->discount, number_format((float)$order->total - (float)$order->shipping, 2, '.', '')]);
        self::assertSame([810, 810], [$summary->cashback, Credits::promised($order, 38100)]);
    }

    public function testCouponIsRefusedWhenNothingTakesPart(): void
    {
        $out = $this->into($this->variant(5, '300.00'), $this->sale);
        Db::insert('shop_coupons', ['code' => 'DEZ', 'type' => 'percent', 'value' => '10', 'min_subtotal' => '100.00']);
        $cart = $this->cart($out, $this->variant(5, '50.00'));
        try {
            $cart->applyCoupon('DEZ');
            self::fail('o valor mínimo do cupom conta só o que participa');
        } catch (ShopException $exception) {
            self::assertStringContainsString('a partir de', $exception->getMessage());
        }
        $this->expectExceptionMessage('não participam de promoções');
        $this->cart($out)->applyCoupon('DEZ');
    }

    public function testTimedOfferAndRulesLeaveItOutButKeepItsOwnPrice(): void
    {
        $out = $this->into($this->variant(5, '80.00'), $this->sale);
        Db::update('shop_variants', $out, ['compare_at' => '100.00']);
        Db::insert('shop_campaigns', ['name' => 'Tudo', 'percent' => '50', 'scope' => 'all', 'starts_at' => date('Y-m-d H:i:s', time() - 60), 'ends_at' => date('Y-m-d H:i:s', time() + 3600)]);
        Db::insert('shop_discount_tiers', ['kind' => 'quantity', 'minimum' => '2', 'percent' => '10']);
        $card = Catalog::listing(['ids' => [$this->product($out)]])['items'][0];
        self::assertSame(['80.00', '100.00'], [$card->price_min, $card->compare_at]);
        self::assertNull(Campaigns::endsAt($this->product($out)));
        self::assertSame([], Promotions::rules($this->product($out)));
        self::assertSame([8000, 0], [Cart::preview($out)->total, Cart::preview($out)->reached]);
    }

    public function testSetsKeepWorkingWithoutTheDiscount(): void
    {
        [$a, $b] = [$this->variant(), $this->into($this->variant(), $this->sale)];
        $ready = Db::insert('shop_bundles', ['name' => 'Kit', 'slug' => 'kit', 'percent' => '20']);
        foreach ([$a, $b] as $variant) {
            Db::insert('shop_bundle_items', ['bundle_id' => $ready, 'product_id' => $this->product($variant)]);
        }
        self::assertSame(0, $this->cart($a, $b)->summary()->discount);
        self::assertSame(0.0, (float)Bundles::find('kit')->percent);

        $top = Db::insert('shop_categories', ['name' => 'Tops', 'slug' => 'tops']);
        $low = Db::insert('shop_categories', ['name' => 'Calcinhas', 'slug' => 'calcinhas']);
        $this->into($a, $top);
        $this->into($b, $low);
        $c = $this->into($this->variant(), $low);
        $mounted = Db::insert('shop_bundles', ['name' => 'Monte', 'slug' => 'monte', 'percent' => '10']);
        foreach ([$top, $low] as $i => $category) {
            Db::insert('shop_bundle_slots', ['bundle_id' => $mounted, 'category_id' => $category, 'label' => "Parte {$i}", 'position' => $i]);
        }
        self::assertSame(2000, $this->cart($a, $c)->summary()->discount);
        self::assertSame(0, $this->cart($a, $b)->summary()->discount);
        self::assertSame([$this->product($c)], array_map(static fn(object $p): int => (int)$p->id, Bundles::find('monte')->slots[1]->products));
        Db::update('shop_categories', $low, ['no_promo' => 1]);
        self::assertSame(0.0, (float)Bundles::find('monte')->percent, 'sem nenhuma peça participante, o conjunto segue à venda sem desconto');
    }

    public function testPixStaysUnlessTheStoreTurnsItOff(): void
    {
        [$open, $out] = [$this->variant(), $this->into($this->variant(5, '300.00'), $this->sale)];
        Store::set('payment.pix.discount', '5');
        $this->mercadoPago();
        $pix = Pricing::pixDiscount(40000);
        self::assertSame(2000, $pix);
        self::assertSame(2000, $this->cart($open, $out)->summary()->pix_offer);
        Store::set(Exclusions::PIX, '1');
        self::assertSame(500, $this->cart($open, $out)->summary()->pix_offer);
        self::assertSame('', Pricing::labels(30000, $this->product($out))['pix']);
        self::assertNotSame('', Pricing::labels(10000, $this->product($open))['pix']);
    }
}
