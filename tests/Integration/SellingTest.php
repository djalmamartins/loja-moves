<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Bundles;
use Source\Services\Shop\Cart;
use Source\Services\Shop\CartReminders;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payment\PaymentResult;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\Reviews;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Stock;
use Source\Services\Shop\StockAlerts;
use Source\Services\Shop\Store;
use Source\Services\Shop\StoreMailer;
use Source\Services\Shop\Tracking;

final class SellingTest extends ShopTestCase
{
    private function pix(string $percent = '10'): void
    {
        Store::set('payment.pix.enabled', '1');
        Store::set('payment.pix.key', 'pix@example.com');
        Store::set('payment.pix.discount', $percent);
    }

    private function productOf(int $variantId): int
    {
        return (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variantId]);
    }

    /** @param list<int> $variants */
    private function kit(array $variants, string $percent, string $name = 'Kit rolê'): int
    {
        $id = Db::insert('shop_bundles', ['name' => $name, 'slug' => Catalog::uniqueSlug('shop_bundles', $name), 'percent' => $percent]);
        foreach ($variants as $i => $variant) {
            Db::run('INSERT INTO shop_bundle_items (bundle_id, product_id, position) VALUES (:b, :p, :n)', ['b' => $id, 'p' => $this->productOf($variant), 'n' => $i]);
        }
        return $id;
    }

    private function mails(): array
    {
        return Db::all('SELECT * FROM mail_queue ORDER BY id');
    }

    public function testPixDiscountOnlyExistsWhenTheStoreAcceptsPix(): void
    {
        Store::set('payment.demo.enabled', '0');
        Store::set('payment.pix.discount', '10');
        self::assertSame(0, Pricing::pixDiscount(10000));
        $this->pix();
        self::assertSame(1000, Pricing::pixDiscount(10000));
        self::assertSame('R$ 90,00 no Pix', Pricing::labels(10000)['pix']);
    }

    public function testPixPaymentChargesLessAndChangesTheOrderOnlyWhenApproved(): void
    {
        $this->pix();
        $order = $this->order($this->variant());
        self::assertSame(['120.00', '10.00', '0.00'], [$order->total, $order->pix_offer, $order->pix_discount]);

        $payment = Payments::start($order, 'pix:pix');
        self::assertSame('110.00', $payment->amount);
        self::assertStringContainsString('5406110.00', $payment->pix_code);
        self::assertSame('120.00', Orders::find((int)$order->id)->total);

        Payments::confirmManually((int)$order->id, 1);
        $order = Orders::find((int)$order->id);
        self::assertSame(['paid', '110.00', '10.00', '10.00'], [$order->status, $order->total, $order->discount, $order->pix_discount]);
        self::assertSame(['Desconto no Pix' => 1000], Orders::discounts($order));
    }

    public function testCardPaysTheFullTotalAfterOpeningAPix(): void
    {
        $this->pix();
        $this->mercadoPago();
        $this->answer(static fn(string $method, string $url, ?array $body): array => [201, ['id' => 'ORD' . $body['total_amount'], 'status' => 'action_required', 'total_amount' => $body['total_amount'], 'checkout_url' => 'https://mp.test/x']]);
        $order = $this->order($this->variant());
        self::assertSame('110.00', Payments::start($order, 'mercadopago:pix')->amount);
        $card = Payments::start($order, 'mercadopago:card');
        self::assertSame(['120.00', '120.00'], [$card->amount, $this->requests[1]['body']['total_amount']]);

        Payments::apply((int)$card->id, new PaymentResult('approved', $card->external_id, 12000));
        self::assertSame(['paid', '120.00', '0.00'], [($paid = Orders::find((int)$order->id))->status, $paid->total, $paid->pix_discount]);
    }

    public function testUnderpaidPixIsNotAccepted(): void
    {
        $this->pix();
        $order = $this->order($this->variant());
        $payment = Payments::start($order, 'pix:pix');
        Payments::apply((int)$payment->id, new PaymentResult('approved', null, 10999));
        self::assertSame('pending', Orders::find((int)$order->id)->status);
        self::assertSame('120.00', Orders::find((int)$order->id)->total);
    }

    public function testChangingThePercentDoesNotChangeAnOpenOrder(): void
    {
        $this->pix();
        $order = $this->order($this->variant());
        Store::set('payment.pix.discount', '');
        self::assertSame('110.00', Payments::start($order, 'pix:pix')->amount);
    }

    public function testInstallmentsRespectMinimumAndGoToMercadoPago(): void
    {
        self::assertNull(Pricing::installments(10000));
        $this->mercadoPago();
        Store::set('payment.installments', '6');
        self::assertNull(Pricing::installments(10000));
        Store::set('payment.installments_free', '6');
        Store::set('payment.installment_min', '30,00');
        self::assertSame(['count' => 3, 'value' => 3333], Pricing::installments(10000));
        self::assertNull(Pricing::installments(5999));

        $this->answer(static fn(): array => [201, ['id' => 'ORD1', 'status' => 'created', 'checkout_url' => 'https://mp.test/x']]);
        Payments::start($this->order($this->variant()), 'mercadopago:card');
        self::assertSame(['max_installments' => 6, 'installments' => ['interest_free' => ['type' => 'range', 'values' => [2, 4]]]], $this->requests[0]['body']['config']['payment_method']);
    }

    public function testKitDiscountNeedsEveryPieceAndCountsEachUnitOnce(): void
    {
        $shirt = $this->variant(5, '100.00');
        $cap = $this->variant(5, '50.00');
        $kit = $this->kit([$shirt, $cap], '10');
        $cart = Cart::current();
        $cart->add($shirt, 2);
        self::assertSame(0, $cart->summary()->discount);

        Bundles::addToCart($kit, [$this->productOf($shirt) => (string)$shirt, $this->productOf($cap) => (string)$cap], $cart);
        $summary = $cart->summary();
        self::assertSame([35000, 1500, 'Kit rolê'], [$summary->subtotal, $summary->discount, $summary->promo->label]);

        $cart->add($cap, 1);
        self::assertSame(3000, $cart->summary()->discount);
    }

    public function testKitIsAllOrNothing(): void
    {
        $shirt = $this->variant(5);
        $cap = $this->variant(1);
        $kit = $this->kit([$shirt, $cap], '10');
        $chosen = [$this->productOf($shirt) => $shirt, $this->productOf($cap) => $cap];
        $cart = Cart::current();
        $cart->add($cap, 1);
        try {
            Bundles::addToCart($kit, $chosen, $cart);
            self::fail('Aceitou um kit sem estoque.');
        } catch (ShopException) {
            self::assertSame(1, $cart->count());
        }
        $this->expectException(ShopException::class);
        Bundles::addToCart($kit, [$this->productOf($shirt) => $cap, $this->productOf($cap) => $cap], $cart);
    }

    public function testKitWithSoldOutPieceIsNotOffered(): void
    {
        $shirt = $this->variant(5);
        $cap = $this->variant(1);
        $this->kit([$shirt, $cap], '10');
        self::assertTrue(Bundles::any());
        self::assertCount(1, Bundles::available($this->productOf($shirt)));
        Stock::adjust($cap, 0, null);
        self::assertFalse(Bundles::any());
        self::assertSame([], Bundles::available());
    }

    public function testBiggestPromotionWinsAndCouponAndPixApplyToTheRest(): void
    {
        $this->pix('10');
        $shirt = $this->variant(9, '100.00');
        $cap = $this->variant(9, '100.00');
        $this->kit([$shirt, $cap], '5');
        Db::insert('shop_discount_tiers', ['kind' => 'quantity', 'minimum' => '2', 'percent' => '20']);
        Db::insert('shop_coupons', ['code' => 'DEZ', 'type' => 'percent', 'value' => '10']);
        $cart = Cart::current();
        $cart->add($shirt, 1);
        $cart->add($cap, 1);
        $cart->applyCoupon('DEZ');
        $summary = $cart->summary();
        self::assertSame([4000, 1600, 14400, 1440], [$summary->promo->discount, $summary->coupon_discount, $summary->total, $summary->pix_offer]);
        self::assertSame('20% de desconto', $summary->promo->label);
    }

    public function testTierByCategoryIncludesSubcategoriesAndHintsTheNextStep(): void
    {
        $parent = Db::insert('shop_categories', ['name' => 'Camisetas', 'slug' => 'camisetas']);
        $child = Db::insert('shop_categories', ['name' => 'Oversized', 'slug' => 'oversized', 'parent_id' => $parent]);
        $shirt = $this->variant(9, '100.00');
        $other = $this->variant(9, '100.00');
        Db::insert('shop_product_categories', ['product_id' => $this->productOf($shirt), 'category_id' => $child]);
        Db::insert('shop_discount_tiers', ['kind' => 'quantity', 'minimum' => '3', 'percent' => '10', 'category_id' => $parent]);
        $cart = Cart::current();
        $cart->add($shirt, 2);
        $cart->add($other, 5);
        self::assertSame(0, $cart->summary()->discount);
        self::assertSame('Leve mais 1 peça em Camisetas e ganhe 10% de desconto.', $cart->summary()->hint);
        $cart->add($shirt, 1);
        self::assertSame(3000, $cart->summary()->discount);
        self::assertNull($cart->summary()->hint);
        self::assertSame(['Leve 3 peças ou mais em Camisetas e ganhe 10%'], Promotions::rules($this->productOf($shirt)));
        self::assertSame([], Promotions::rules($this->productOf($other)));
    }

    public function testOrderRemembersThePromotion(): void
    {
        Db::insert('shop_discount_tiers', ['kind' => 'subtotal', 'minimum' => '150', 'percent' => '10']);
        $order = $this->order($this->variant(), 2);
        self::assertSame(['20.00', '20.00', '200.00'], [$order->promo_discount, $order->discount, $order->total]);
        self::assertSame(['10% de desconto' => 2000], Orders::discounts($order));
    }

    public function testOnlyBuyersReviewAfterDeliveryAndOnlyOnce(): void
    {
        $variant = $this->variant();
        $product = $this->productOf($variant);
        $order = $this->order($variant);
        self::assertSame([], Reviews::forOrder($order));
        Orders::transition((int)$order->id, 'paid');
        Orders::transition((int)$order->id, 'delivered');
        $order = Orders::find((int)$order->id);

        Reviews::add($order, $product, 5, 'Ana', '<b>Ótima</b>');
        self::assertSame(0, Reviews::of($product)['count']);
        Db::run("UPDATE shop_reviews SET status='approved'");
        self::assertSame([5.0, 1, 'Ótima'], [($shown = Reviews::of($product))['average'], $shown['count'], $shown['items'][0]->body]);
        self::assertSame(1, (int)Catalog::listing()['items'][0]->reviews);
        self::assertSame(['average' => 5.0, 'count' => 1], Reviews::total());
        self::assertSame(['/produto/' . Db::value('SELECT slug FROM shop_products WHERE id=:p', ['p' => $product])], array_column(Reviews::best(6), 'link'));

        foreach ([$product, $this->productOf($this->variant())] as $id) {
            try {
                Reviews::add($order, $id, 5, 'Ana', '');
                self::fail('Aceitou uma avaliação indevida.');
            } catch (ShopException) {
                self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_reviews'));
            }
        }
    }

    public function testReviewRequestGoesOnceAndSkipsOldDeliveries(): void
    {
        Store::set('reviews.ask.enabled', '1');
        foreach ([1, 8, 60] as $days) {
            $order = $this->order($this->variant(), 1, null, "c{$days}@example.com");
            Orders::transition((int)$order->id, 'paid');
            Orders::transition((int)$order->id, 'delivered');
            Db::run("UPDATE shop_orders SET delivered_at=DATE_SUB(NOW(), INTERVAL {$days} DAY) WHERE id=:id", ['id' => $order->id]);
        }
        Db::run('TRUNCATE TABLE mail_queue');
        self::assertSame(1, Reviews::ask());
        self::assertSame(0, Reviews::ask());
        self::assertSame('c8@example.com', $this->mails()[0]->recipient_email);
    }

    public function testStockAlertWaitsForStockAndGoesOnce(): void
    {
        $variant = $this->variant(0);
        StockAlerts::add($variant, 'ana@example.com');
        StockAlerts::add($variant, 'ana@example.com');
        self::assertSame(0, StockAlerts::notify());
        Stock::adjust($variant, 3, null);
        self::assertSame(1, StockAlerts::notify());
        self::assertSame(0, StockAlerts::notify());
        $this->expectException(ShopException::class);
        StockAlerts::add($variant, 'bia@example.com');
    }

    private function abandon(string $email, int $variant, int $hours = 5): void
    {
        $_COOKIE = [];
        $cart = Cart::current();
        $cart->add($variant, 2);
        $cart->rememberEmail($email);
        Db::run("UPDATE shop_carts SET updated_at=DATE_SUB(NOW(), INTERVAL {$hours} HOUR) WHERE id=:id", ['id' => $cart->id()]);
    }

    public function testCartReminderGoesOncePerPersonAndSkipsWhoBoughtOrLeft(): void
    {
        $variant = $this->variant(20);
        $this->order($variant, 1, null, 'comprou@example.com');
        Db::run('TRUNCATE TABLE mail_queue');
        $this->abandon('ana@example.com', $variant);
        $this->abandon('ana@example.com', $variant, 6);
        $this->abandon('comprou@example.com', $variant);
        $this->abandon('saiu@example.com', $variant);
        $this->abandon('agora@example.com', $variant, 0);
        self::assertTrue(StoreMailer::optout(StoreMailer::optoutToken('Saiu@example.com')));

        self::assertSame(0, CartReminders::send());
        Store::set('cart.reminder.enabled', '1');
        self::assertSame(1, CartReminders::send());
        self::assertSame(0, CartReminders::send());
        self::assertSame(['ana@example.com'], array_column($this->mails(), 'recipient_email'));
    }

    public function testReminderLinkBringsTheItemsAndMarksTheOrder(): void
    {
        Store::set('cart.reminder.enabled', '1');
        $variant = $this->variant(20);
        $this->abandon('ana@example.com', $variant);
        CartReminders::send();
        self::assertSame(1, preg_match('~/carrinho/retomar/([a-f0-9]{64})~', $this->mails()[0]->body, $match));
        self::assertNull(CartReminders::findByToken(str_repeat('0', 64)));

        $_COOKIE = [];
        $cart = Cart::current();
        $cart->recover(CartReminders::findByToken($match[1]));
        $cart->recover(CartReminders::findByToken($match[1]));
        self::assertSame(2, $cart->count());
        self::assertNull($cart->email());

        $order = Orders::place($cart, self::customer(), \Source\Services\Shop\Freight::quotes('30130010', $cart->summary())[0], 'chave', null);
        self::assertSame(1, (int)$order->recovered);
        self::assertFalse(Cart::current()->recovered());
    }

    public function testExpiredCouponIsNotPromisedInTheReminder(): void
    {
        Store::set('cart.reminder.enabled', '1');
        Store::set('cart.reminder.coupon', 'VOLTA');
        Db::insert('shop_coupons', ['code' => 'VOLTA', 'type' => 'percent', 'value' => '10', 'ends_at' => date('Y-m-d H:i:s', time() - 60)]);
        $this->abandon('ana@example.com', $this->variant());
        CartReminders::send();
        self::assertStringNotContainsString('VOLTA', $this->mails()[0]->body);
    }

    public function testOptoutTokenCannotBeForged(): void
    {
        self::assertFalse(StoreMailer::optout(hash('sha256', 'ana@example.com') . str_repeat('0', 32)));
        self::assertFalse(StoreMailer::optedOut('ana@example.com'));
    }

    public function testTrackingHidesSecretAddressesAndCountsOnlyPaidOrders(): void
    {
        self::assertSame(['/pedido', '/conta/nova-senha', '/contato', '/contato', '/produto/tenis'], array_map(Tracking::publicPath(...), ['/pedido/' . str_repeat('a', 40), '/conta/nova-senha/abc', '/contato/sair/abc', '/contato/confirmar/abc', '/produto/tenis']));
        Store::set('analytics.ga4', 'x"><script>');
        self::assertFalse(Tracking::active());

        $order = $this->order($this->variant());
        self::assertNull(Tracking::purchase($order, Orders::items((int)$order->id)));
        Orders::transition((int)$order->id, 'paid');
        $order = Orders::find((int)$order->id);
        $event = Tracking::purchase($order, Orders::items((int)$order->id));
        self::assertSame([$order->number, Money::cents($order->total) / 100], [$event['data']['transaction_id'], $event['data']['value']]);
        self::assertStringNotContainsString($order->public_token, json_encode($event));
        self::assertStringNotContainsString('ana@example.com', json_encode($event));
    }
}
