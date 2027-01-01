<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Cart;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Orders;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Stock;
use Source\Services\Shop\Store;

final class OrderTest extends ShopTestCase
{
    public function testTotalsUseServerPricesCouponAndFreight(): void
    {
        Db::insert('shop_coupons', ['code' => 'DEZ', 'type' => 'percent', 'value' => '10']);
        $order = $this->order($this->variant(5, '99.90'), 2, 'dez');
        self::assertSame(['199.80', '19.98', '20.00', '199.82'], [$order->subtotal, $order->discount, $order->shipping, $order->total]);
        self::assertSame('T01001', $order->number);
        self::assertSame(1, (int)Db::value('SELECT used FROM shop_coupons'));
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM mail_queue'));
    }

    public function testReservesThenCommitsStock(): void
    {
        $variant = $this->variant(5);
        $order = $this->order($variant, 2);
        self::assertSame([5, 2], $this->stock($variant));
        Orders::transition((int)$order->id, 'paid');
        self::assertSame([3, 0], $this->stock($variant));
        self::assertFalse(Orders::transition((int)$order->id, 'paid'));
        self::assertSame([3, 0], $this->stock($variant));
        Orders::transition((int)$order->id, 'refunded');
        self::assertSame([5, 0], $this->stock($variant));
    }

    public function testCancelReleasesStockAndCoupon(): void
    {
        Db::insert('shop_coupons', ['code' => 'UM', 'type' => 'fixed', 'value' => '5', 'max_uses' => 1]);
        $variant = $this->variant(1);
        $order = $this->order($variant, 1, 'UM');
        Orders::transition((int)$order->id, 'cancelled');
        self::assertSame([1, 0], $this->stock($variant));
        self::assertSame(0, (int)Db::value('SELECT used FROM shop_coupons'));
    }

    public function testRepeatedSubmitReturnsTheSameOrder(): void
    {
        $variant = $this->variant(5);
        $cart = Cart::current();
        $cart->add($variant, 1);
        $quote = Freight::quotes('30130010', $cart->summary())[0];
        $first = Orders::place($cart, self::customer(), $quote, 'mesma-chave', null);
        $second = Orders::place($cart, self::customer(), $quote, 'mesma-chave', null);
        self::assertSame($first->id, $second->id);
        self::assertSame([5, 1], $this->stock($variant));
    }

    public function testExpiresUnpaidOrders(): void
    {
        $variant = $this->variant(1);
        $order = $this->order($variant);
        self::assertSame(0, Orders::expire());
        Db::run('UPDATE shop_orders SET expires_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
        self::assertSame(1, Orders::expire());
        self::assertSame('cancelled', Orders::find((int)$order->id)->status);
        self::assertSame([1, 0], $this->stock($variant));
    }

    public function testCouponLimitPerCustomer(): void
    {
        Db::insert('shop_coupons', ['code' => 'PRIMEIRA', 'type' => 'percent', 'value' => '10', 'max_per_customer' => 1]);
        $variant = $this->variant(5);
        $this->order($variant, 1, 'PRIMEIRA');
        $this->expectExceptionMessage('Você já usou este cupom.');
        $this->order($variant, 1, 'PRIMEIRA');
    }

    public function testFreeShippingAppliesOnlyToTheCheapestQuote(): void
    {
        Store::set('shipping.free_over', '150');
        Db::insert('shop_shipping_rates', ['name' => 'Rápida', 'price' => '40.00', 'days' => 2]);
        $cart = Cart::current();
        $cart->add($this->variant(5), 2);
        self::assertSame([0, 4000], array_map(static fn($q): int => $q->price, Freight::quotes('30130010', $cart->summary())));
    }

    public function testInvalidTransitionIsRefused(): void
    {
        $order = $this->order($this->variant());
        $this->expectException(ShopException::class);
        Orders::transition((int)$order->id, 'shipped');
    }

    public function testCartLimitsQuantityToStock(): void
    {
        $variant = $this->variant(2);
        $cart = Cart::current();
        try {
            $cart->add($variant, 9);
            self::fail('Deveria avisar o limite.');
        } catch (ShopException) {
            self::assertSame(2, $cart->count());
        }
        Stock::adjust($variant, 1, null);
        self::assertFalse($cart->summary()->sellable);
    }
}
