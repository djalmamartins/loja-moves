<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Cart;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Gifts;
use Source\Services\Shop\Goals;
use Source\Services\Shop\Orders;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** Frete grátis, desconto e brinde por valor, com a barra que diz o que falta. */
final class GoalsTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Store::set('shipping.free_over', ''); // o perfil da loja de teste já vem com frete grátis
    }

    private function cart(int $variant, int $quantity = 1): Cart
    {
        $_COOKIE = [];
        $cart = Cart::current();
        $cart->add($variant, $quantity);
        return $cart;
    }

    private function gift(array $row = []): int
    {
        return Db::insert('shop_gifts', $row + ['variant_id' => $this->variant(50, '30.00'), 'minimum' => '300.00']);
    }

    private function place(Cart $cart, ?string $expected = null): object
    {
        return Orders::place($cart, self::customer(bin2hex(random_bytes(4)) . '@example.com'), Freight::quotes('30130010', $cart->summary())[0], bin2hex(random_bytes(16)), null, $expected);
    }

    private function used(int $gift): int
    {
        return (int)Db::value('SELECT used FROM shop_gifts WHERE id=:g', ['g' => $gift]);
    }

    /** @return list<object> */
    private function giftsOf(object $order): array
    {
        return array_values(array_filter(Orders::items((int)$order->id), static fn(object $i): bool => (bool)$i->gift));
    }

    public function testBarSaysWhatIsMissingAndCheckoutAgrees(): void
    {
        $shirt = $this->variant(50);
        Store::set('shipping.free_over', '499,00');
        $this->gift();
        Db::insert('shop_discount_tiers', ['kind' => 'subtotal', 'minimum' => '500', 'percent' => '10']);
        $cart = $this->cart($shirt, 2);
        $bar = Goals::bar($cart->summary()->goals);
        self::assertSame([30000, 49900, 50000], array_column($bar->parts, 'minimum'));
        self::assertSame([10000, 66], [$bar->missing, $bar->parts[0]['fill']]);
        self::assertSame([], $bar->won);

        $cart->add($shirt, 1);
        $bar = Goals::bar($cart->summary()->goals);
        self::assertCount(1, $bar->won);
        self::assertSame(['frete grátis'], $bar->next);
        self::assertSame(19900, $bar->missing);
        self::assertSame(2000, Freight::quotes('30130010', $cart->summary())[0]->price);

        $cart->add($shirt, 2);
        $summary = $cart->summary();
        self::assertCount(3, Goals::bar($summary->goals)->won, 'os 10% não tiram o frete grátis nem o brinde');
        self::assertSame([5000, 45000], [$summary->promo->discount, $summary->total]);
        self::assertSame(0, Freight::quotes('30130010', $summary)[0]->price);
        self::assertSame(['0.00', '450.00'], [$this->giftsOf($order = $this->place($cart))[0]->unit_price, $order->total]);
    }

    public function testCouponCountsAndRemovingAnItemWarns(): void
    {
        $shirt = $this->variant(50);
        $this->gift();
        Db::insert('shop_coupons', ['code' => 'DEZ', 'type' => 'percent', 'value' => '10']);
        $cart = $this->cart($shirt, 3);
        $won = Goals::won($cart->summary()->goals);
        self::assertCount(1, $won);
        $cart->applyCoupon('DEZ');
        $summary = $cart->summary();
        self::assertSame([27000, []], [$summary->reached, $summary->gifts]);
        self::assertStringContainsString('30,00', Goals::lost($won, $summary->goals)[0]);
        self::assertSame([], Goals::lost([], $summary->goals));
    }

    public function testOnlyTheFirstOrdersTakeTheGift(): void
    {
        $shirt = $this->variant(50);
        $gift = $this->gift(['minimum' => '0', 'max_orders' => 2]);
        $late = $this->cart($shirt);
        $seen = Gifts::signature($late->summary()->gifts);
        $cookie = $_COOKIE;
        $first = $this->place($this->cart($shirt));
        self::assertCount(1, $this->giftsOf($first));
        $this->place($this->cart($shirt));
        self::assertSame(2, $this->used($gift));
        self::assertSame([], $this->cart($shirt)->summary()->gifts, 'acabou: ninguém mais vê a promessa');
        self::assertSame([], $this->cart($shirt)->summary()->goals);
        $_COOKIE = $cookie;
        try {
            $this->place($late, $seen);
            self::fail('quem viu o brinde precisa saber que ele acabou');
        } catch (ShopException $exception) {
            self::assertStringContainsString('brinde', $exception->getMessage());
        }
        self::assertSame(2, $this->used($gift));

        Orders::transition((int)$first->id, 'cancelled');
        self::assertSame(1, $this->used($gift), 'pedido cancelado devolve a vaga');
        self::assertCount(1, $this->giftsOf($third = $this->place($late, $seen)));
        self::assertSame(2, $this->used($gift));

        // O primeiro cliente paga depois do cancelamento, e a vaga dele já é de outro.
        Orders::transition((int)$first->id, 'paid');
        self::assertSame([], $this->giftsOf($first));
        self::assertSame(2, $this->used($gift));

        Orders::transition((int)$third->id, 'paid');
        Orders::transition((int)$third->id, 'refunded');
        self::assertSame(1, $this->used($gift), 'estorno antes do envio também devolve');
    }

    public function testClaimStopsAtTheLimit(): void
    {
        $gift = $this->gift(['max_orders' => 3]);
        $full = [];
        for ($i = 0; $i < 5; $i++) {
            $full[] = Db::transaction(static fn(): array => Gifts::claim([$gift]));
        }
        self::assertSame([[], [], [], [$gift], [$gift]], $full);
        self::assertSame(3, $this->used($gift));
    }

    public function testBiggerGiftReplacesTheSmallerAndTogetherAdds(): void
    {
        $shirt = $this->variant(50);
        $small = $this->gift(['minimum' => '100']);
        $big = $this->gift(['minimum' => '300']);
        $extra = $this->gift(['minimum' => '0', 'together' => 1]);
        $ids = static fn(Cart $c): array => array_map('intval', array_column($c->summary()->gifts, 'gift_id'));
        self::assertEqualsCanonicalizing([$small, $extra], $ids($this->cart($shirt)));
        self::assertStringContainsString('no lugar de', Goals::bar(Cart::current()->summary()->goals)->next[0]);
        self::assertEqualsCanonicalizing([$big, $extra], $ids($cart = $this->cart($shirt, 3)));
        self::assertCount(2, $this->giftsOf($this->place($cart)));
    }

    public function testDiscountInReais(): void
    {
        $shirt = $this->variant(50);
        Db::insert('shop_discount_tiers', ['kind' => 'subtotal', 'minimum' => '200', 'percent' => '0', 'amount' => '35.00']);
        $summary = $this->cart($shirt, 2)->summary();
        self::assertSame([3500, 16500], [$summary->promo->discount, $summary->total]);
        self::assertSame(['R$ 35,00 de desconto'], array_map(static fn(string $n): string => str_replace("\u{a0}", ' ', $n), Goals::bar($summary->goals)->won));
    }

    public function testEverythingStartsOff(): void
    {
        $summary = $this->cart($this->variant(50), 9)->summary();
        self::assertSame([[], [], 0], [$summary->goals, $summary->gifts, $summary->discount]);
    }
}
