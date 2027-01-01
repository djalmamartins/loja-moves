<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Core\Session;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Db;
use Source\Services\Shop\Exclusions;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\Vouchers;
use Source\Services\Shop\Tracking;

/** Indique e ganhe: link, desconto na primeira compra, crédito depois do prazo e as tentativas de burlar. */
final class ReferralTest extends ShopTestCase
{
    private int $ana;
    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        Db::run("DELETE FROM users WHERE email LIKE '%@indica.test'");
        $this->enter(null);
        $this->rules();
        $this->ana = $this->user('ana', '11144477735', '31911110000');
        $this->code = Referrals::code(Db::one('SELECT id, first_name FROM users WHERE id=:id', ['id' => $this->ana]));
    }

    protected function tearDown(): void
    {
        $this->enter(null);
        Db::run("DELETE FROM users WHERE email LIKE '%@indica.test'");
        parent::tearDown();
    }

    private function rules(array $values = []): void
    {
        foreach ($values + ['enabled' => '1', 'friend_type' => 'percent', 'friend_value' => '10.00', 'reward_type' => 'fixed', 'reward_value' => '15.00', 'min_total' => '50.00', 'valid_days' => '90', 'buyers_only' => '1'] as $name => $value) {
            Store::set("referral.{$name}", $value);
        }
    }

    private function user(string $name, string $document, string $phone = ''): int
    {
        return Db::insert('users', ['first_name' => ucfirst($name), 'last_name' => 'Souza', 'email' => "{$name}@indica.test", 'document' => $document, 'phone_cell' => $phone ?: null, 'password' => 'x', 'level' => 1]);
    }

    private function enter(?int $id): void
    {
        (new Session())->unset('authUser')->unset('authSecond');
        if ($id) {
            (new Session())->set('authUser', $id);
        }
    }

    private static function friend(string $name = 'bia', string $document = '52998224725', string $phone = '31922220000'): array
    {
        return ['customer_name' => ucfirst($name) . ' Lima', 'customer_email' => "{$name}@amiga.test", 'customer_document' => $document, 'customer_phone' => $phone] + self::customer();
    }

    private function buy(int $variant, ?array $customer = null, ?string $code = null, int $quantity = 1, ?int $user = null): object
    {
        $_COOKIE = $_SESSION = [];
        $this->enter($user);
        $cart = Cart::current();
        $cart->add($variant, $quantity);
        if ($code !== '') {
            $cart->applyCoupon($code ?? $this->code);
        }
        return Orders::place($cart, $customer ?? self::friend(), Freight::quotes('30130010', $cart->summary())[0], bin2hex(random_bytes(16)), $user);
    }

    /** Um vale-presente pago. */
    private function gift(array $customer, ?int $user = null): object
    {
        $who = array_filter($customer, static fn(string $key): bool => str_starts_with($key, 'customer_'), ARRAY_FILTER_USE_KEY);
        $order = Vouchers::order(['amount' => 10000, 'months' => 0, 'to_name' => 'Carla', 'from_name' => 'Bia', 'to_email' => null, 'message' => null], $who, bin2hex(random_bytes(16)), $user);
        Orders::transition((int)$order->id, 'paid');
        return Vouchers::ofOrder((int)$order->id);
    }

    public function testAGiftVoucherNeitherSpendsTheFirstPurchaseNorChangesTheReward(): void
    {
        $voucher = $this->gift(self::friend());
        $plain = $this->buy($this->variant(), self::friend());
        $promised = $this->referral($plain)->reward;
        Orders::transition((int)$plain->id, 'cancelled');
        $_COOKIE = $_SESSION = [];
        $cart = Cart::current();
        $cart->add($this->variant(), 1);
        $cart->applyCoupon($this->code);
        $cart->addVoucher(Vouchers::code($voucher));
        $sum = $cart->summary();
        $order = Orders::place($cart, self::friend(), Freight::quotes('30130010', $sum)[0], bin2hex(random_bytes(16)), null, null, $sum->total, null, $sum->cover);
        self::assertGreaterThan(0, (float)$order->voucher_products);
        self::assertSame($promised, $this->referral($order)->reward);
    }

    private function deliver(object $order, int $days): void
    {
        foreach (['paid', 'processing', 'shipped', 'delivered'] as $status) {
            Orders::transition((int)$order->id, $status);
        }
        Db::run('UPDATE shop_orders SET delivered_at=DATE_SUB(NOW(), INTERVAL :d DAY) WHERE id=:id', ['d' => $days, 'id' => $order->id]);
    }

    private function referral(object $order): object
    {
        return Db::one('SELECT * FROM shop_referrals WHERE order_id=:o', ['o' => $order->id]);
    }

    private function refuses(callable $work, string $message): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
            return;
        }
        self::fail("Deveria recusar: {$message}");
    }

    public function testFriendPaysLessAndTheCreditWaitsForTheWithdrawalPeriod(): void
    {
        $order = $this->buy($this->variant(9, '100.00'));
        self::assertSame(['90.00', $this->code], [Money::decimal(Money::cents($order->subtotal) - Money::cents($order->discount)), $order->coupon_code]);
        self::assertSame('waiting', $this->referral($order)->status);
        Db::run('UPDATE shop_orders SET created_at=DATE_SUB(NOW(), INTERVAL 60 DAY) WHERE id=:id', ['id' => $order->id]);
        self::assertSame(0, Referrals::sweep(), 'sem pagamento não há crédito');

        $this->deliver($order, 7);
        self::assertSame(0, Referrals::sweep(), 'o sétimo dia ainda é do cliente');
        self::assertSame(date('Y-m-d', strtotime('+1 day')), Referrals::due(Orders::find((int)$order->id))->format('Y-m-d'));
        Db::run('UPDATE shop_orders SET delivered_at=DATE_SUB(NOW(), INTERVAL 8 DAY) WHERE id=:id', ['id' => $order->id]);
        self::assertSame(1, Referrals::sweep());
        self::assertSame(0, Referrals::sweep(), 'uma vez só');
        self::assertSame(1500, Credits::balance($this->ana));
        self::assertSame('Indicação de amigo', Credits::label(Credits::of($this->ana)[0]));
        self::assertSame('Crédito liberado', Referrals::state(Referrals::of($this->ana)[0]));
        self::assertSame(1, (int)Referrals::totals()->orders);
        self::assertSame(['15.00', '0.00'], [Referrals::totals()->granted, Referrals::totals()->waiting]);
    }

    public function testDeliveryNeverMarkedStillReleases(): void
    {
        $order = $this->buy($this->variant());
        Orders::transition((int)$order->id, 'paid');
        Db::run('UPDATE shop_orders SET paid_at=DATE_SUB(NOW(), INTERVAL 37 DAY) WHERE id=:id', ['id' => $order->id]);
        self::assertSame(0, Referrals::sweep());
        Db::run('UPDATE shop_orders SET paid_at=DATE_SUB(NOW(), INTERVAL 38 DAY) WHERE id=:id', ['id' => $order->id]);
        self::assertSame(1, Referrals::sweep());
    }

    public function testNobodyRefersThemselves(): void
    {
        $variant = $this->variant(20);
        $self = 'não para quem indica';
        $this->refuses(fn() => $this->buy($variant, null, null, 1, $this->ana), $self);
        $this->refuses(fn() => $this->buy($variant, self::friend('outra', '11144477735')), $self);
        $this->refuses(fn() => $this->buy($variant, self::friend('outra', '52998224725', '31911110000')), $self);
        $this->refuses(fn() => $this->buy($variant, ['customer_email' => 'ana+2@indica.test'] + self::friend()), $self);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_orders'));
        self::assertSame([20, 0], $this->stock($variant), 'a recusa não prende peça');
        self::assertSame(0, (int)Db::value('SELECT used FROM shop_coupons'));
    }

    public function testOnlyTheFirstPurchaseAndOnlyOnce(): void
    {
        $variant = $this->variant(20);
        $old = $this->buy($variant, null, '');
        Orders::transition((int)$old->id, 'paid');
        $this->refuses(fn() => $this->buy($variant), 'primeira compra');
        $this->refuses(fn() => $this->buy($variant, self::friend('outro-email')), 'primeira compra');

        // Duas indicações abertas ao mesmo tempo para o mesmo CPF, por pessoas diferentes.
        $bruno = Referrals::code(Db::one('SELECT id, first_name FROM users WHERE id=:id', ['id' => $this->user('bruno', '39053344705')]));
        $carla = self::friend('carla', '86288366757', '31933330000');
        $first = $this->buy($variant, $carla);
        $this->refuses(fn() => $this->buy($variant, ['customer_email' => 'carla2@amiga.test'] + $carla, $bruno), 'primeira compra');
        Orders::transition((int)$first->id, 'cancelled');
        $second = $this->buy($variant, $carla, $bruno);
        self::assertSame('waiting', $this->referral($second)->status, 'o cancelamento libera a pessoa');

        // O primeiro pedido é pago depois do cancelamento: não gera o segundo crédito.
        Orders::transition((int)$first->id, 'paid');
        self::assertSame('cancelled', $this->referral($first)->status);
    }

    public function testLatePaymentBringsTheReferralBack(): void
    {
        $order = $this->buy($this->variant());
        Orders::transition((int)$order->id, 'cancelled');
        self::assertSame(['cancelled', null], [$this->referral($order)->status, $this->referral($order)->friend_key]);
        Orders::transition((int)$order->id, 'paid');
        self::assertSame(['waiting', '52998224725'], [$this->referral($order)->status, $this->referral($order)->friend_key]);
    }

    public function testRefundBeforeAndAfterTakesTheCreditAway(): void
    {
        $variant = $this->variant(20);
        $order = $this->buy($variant);
        $this->deliver($order, 20);
        Orders::transition((int)$order->id, 'refunded');
        self::assertSame(0, Referrals::sweep());

        $order = $this->buy($variant);
        $this->deliver($order, 20);
        self::assertSame(1, Referrals::sweep());
        self::assertSame(1500, Credits::balance($this->ana));
        Orders::transition((int)$order->id, 'refunded');
        self::assertSame(0, Credits::balance($this->ana));
        self::assertSame('Compra desfeita', Referrals::state(Referrals::of($this->ana)[0]));
    }

    public function testReturnsHoldAndShrinkTheCredit(): void
    {
        $this->rules(['reward_type' => 'percent', 'reward_value' => '10.00']);
        $variant = $this->variant(20, '100.00');
        $order = $this->buy($variant, null, null, 4);
        self::assertSame('36.00', $this->referral($order)->reward, 'dez por cento do que foi pago');
        $this->deliver($order, 20);
        $return = Db::insert('shop_returns', ['order_id' => $order->id, 'number' => 'D1', 'reason' => 'regret', 'resolution' => 'refund', 'status' => 'received', 'money' => '90.00', 'moved_at' => date('Y-m-d H:i:s')]);
        self::assertSame(0, Referrals::sweep(), 'espera a devolução terminar');
        Db::run("UPDATE shop_returns SET status='done' WHERE id=:id", ['id' => $return]);
        self::assertSame(1, Referrals::sweep());
        self::assertSame(2700, Credits::balance($this->ana));

        // Comprou muito para chegar ao mínimo e devolveu quase tudo.
        $this->rules(['min_total' => '150.00']);
        $order = $this->buy($variant, self::friend('davi', '86288366757', '31944440000'), null, 2);
        $this->deliver($order, 20);
        Db::insert('shop_returns', ['order_id' => $order->id, 'number' => 'D2', 'reason' => 'regret', 'resolution' => 'refund', 'status' => 'done', 'money' => '90.00', 'moved_at' => date('Y-m-d H:i:s')]);
        self::assertSame(0, Referrals::sweep());
        self::assertSame('returned', $this->referral($order)->reason);
    }

    public function testProductsOutsidePromotionsDoNotCount(): void
    {
        $in = $this->variant(9, '100.00');
        $out = $this->variant(9, '300.00');
        Db::run('UPDATE shop_products SET no_promo=1 WHERE id=(SELECT product_id FROM shop_variants WHERE id=:v)', ['v' => $out]);
        Exclusions::forget();
        $this->refuses(fn() => $this->buy($out), 'não participam');
        $this->rules(['reward_type' => 'percent', 'reward_value' => '10.00']);
        $cart = Cart::current();
        $cart->set($out, 1);
        $cart->set($in, 1);
        $cart->applyCoupon($this->code);
        $order = Orders::place($cart, self::friend(), Freight::quotes('30130010', $cart->summary())[0], bin2hex(random_bytes(16)), null);
        self::assertSame('10.00', $order->discount);
        self::assertSame(['100.00', '9.00'], [$this->referral($order)->base, $this->referral($order)->reward]);
    }

    public function testTheLinkAppliesItselfAndRespectsThePersonsChoice(): void
    {
        $variant = $this->variant(9, '40.00');
        Referrals::remember($this->code);
        $cart = Cart::current();
        Referrals::apply($cart);
        $cart->add($variant, 1);
        Referrals::apply($cart);
        self::assertNull($cart->couponCode(), 'abaixo do mínimo');
        $cart->add($variant, 1);
        Referrals::apply($cart);
        self::assertSame([$this->code, 800], [$cart->couponCode(), $cart->summary()->coupon_discount]);

        Db::insert('shop_coupons', ['code' => 'MEU', 'type' => 'percent', 'value' => '5.00']);
        $cart->applyCoupon('MEU');
        Referrals::apply($cart);
        self::assertSame('MEU', $cart->couponCode());
        $cart->applyCoupon(null);
        $_SESSION['referral_off'] = true;
        Referrals::apply($cart);
        self::assertNull($cart->couponCode());
    }

    public function testSettingsChangeNewPurchasesAndKeepThePromise(): void
    {
        $variant = $this->variant(20, '100.00');
        $order = $this->buy($variant);
        $this->rules(['friend_type' => 'fixed', 'friend_value' => '20.00', 'reward_value' => '5.00']);
        $other = $this->buy($variant, self::friend('davi', '86288366757', '31944440000'));
        self::assertSame(['15.00', '5.00', '20.00'], [$this->referral($order)->reward, $this->referral($other)->reward, $other->discount]);

        $this->rules(['enabled' => '0']);
        $this->refuses(fn() => $this->buy($variant, self::friend('eva', '39053344705', '31955550000')), 'não encontrado');
        self::assertNull(Referrals::owner($this->code));
        $this->deliver($order, 20);
        self::assertSame(1, Referrals::sweep(), 'desligar não apaga o que já foi prometido');
    }

    public function testTheStoreCanRefuseAndThatIsFinal(): void
    {
        $order = $this->buy($this->variant());
        $this->deliver($order, 20);
        Referrals::sweep();
        $id = (int)$this->referral($order)->id;
        Referrals::refuse($id);
        self::assertSame([0, 0], [Credits::balance($this->ana), Referrals::sweep()]);
        self::assertTrue((bool)Referrals::rows(20, 0)[0]->id);
        $this->refuses(static fn() => Referrals::refuse($id), 'já não vale');
    }

    public function testWhoMayReferAndTheSameLinkAlways(): void
    {
        self::assertFalse(Referrals::may($this->ana), 'ainda não comprou');
        $this->gift(self::friend('ana', '11144477735', '31911110000'), $this->ana);
        self::assertFalse(Referrals::may($this->ana), 'só comprou um vale-presente');
        $order = $this->buy($this->variant(), self::friend('ana', '11144477735', '31911110000'), '', 1, $this->ana);
        Orders::transition((int)$order->id, 'paid');
        self::assertTrue(Referrals::may($this->ana));
        self::assertSame($this->code, Referrals::code(Db::one('SELECT id, first_name FROM users WHERE id=:id', ['id' => $this->ana])));
        self::assertMatchesRegularExpression('/^ANA-[A-Z2-9]{5}$/', $this->code);
        self::assertSame('Ana', Referrals::owner(strtolower($this->code))->first_name);
    }

    public function testNamesStayOutOfMeasurementAndRulesReachThePolicies(): void
    {
        $order = $this->buy($this->variant());
        Orders::transition((int)$order->id, 'paid');
        $order = Orders::find((int)$order->id);
        self::assertSame('indicacao', Tracking::purchase($order, Orders::items((int)$order->id))['data']['coupon']);
        self::assertSame('/indique', Tracking::publicPath('/indique/ana-abcde'));
        self::assertStringContainsString('Indique e ganhe', Policies::html('termos'));
        self::assertStringContainsString('indicacao:', Policies::html('cookies'));
        $this->rules(['enabled' => '0']);
        self::assertStringNotContainsString('Indique e ganhe', Policies::html('termos'));
    }
}
