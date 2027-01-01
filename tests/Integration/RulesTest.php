<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Core\Session;
use Source\Models\Auth;
use Source\Services\Shop\CustomerList;
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\PurchaseRules;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\Wholesale;
use Source\Support\TwoStep;

/** Cashback, atacado, limites de compra e segunda etapa do login. */
final class RulesTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // O nome de cada usuário de teste não se repete, e o que sobrou de outra execução sai.
        Db::run("DELETE FROM users WHERE email LIKE '%@regras.test'");
    }

    private function user(string $name = 'ana', bool $enter = true): int
    {
        $id = Db::insert('users', ['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => "{$name}@regras.test", 'document' => 'T' . substr(md5($name), 0, 12), 'password' => 'x', 'level' => 1]);
        if ($enter) {
            $this->enter($id);
        }
        return $id;
    }

    private function enter(?int $id): void
    {
        (new Session())->unset('authUser')->unset('authSecond');
        if ($id) {
            (new Session())->set('authUser', $id);
        }
    }

    private function buy(int $variant, ?int $user, int $quantity = 1, bool $credit = false): object
    {
        $_COOKIE = [];
        $cart = Cart::current();
        $cart->add($variant, $quantity);
        $cart->useCredit($credit);
        return Orders::place($cart, self::customer(), Freight::quotes('30130010', $cart->summary())[0], bin2hex(random_bytes(16)), $user);
    }

    private function cashback(int $wait = 0): void
    {
        Store::set('cashback.enabled', '1');
        Store::set('cashback.percent', '10');
        Store::set('cashback.wait_days', (string)$wait);
    }

    private function refuses(callable $work, string $message): void
    {
        try {
            $work();
            self::fail("Deveria recusar: {$message}");
        } catch (ShopException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testCashbackIsEarnedUsedAndReturned(): void
    {
        $this->cashback();
        $user = $this->user();
        $variant = $this->variant(10, '100.00');
        $first = $this->buy($variant, $user);
        self::assertSame(0, Credits::balance($user), 'só depois do pagamento');
        Orders::transition((int)$first->id, 'paid');
        self::assertSame(1000, Credits::balance($user));

        $second = $this->buy($variant, $user, 1, true);
        self::assertSame(['90.00', '110.00', '10.00'], [Money::decimal(Money::cents($second->subtotal) - Money::cents($second->discount)), $second->total, $second->credit_used]);
        self::assertSame(['Cashback usado' => 1000], Orders::discounts($second));
        self::assertSame(0, Credits::balance($user));
        Orders::transition((int)$second->id, 'cancelled');
        self::assertSame(1000, Credits::balance($user), 'o cancelamento devolve');

        $third = $this->buy($variant, $user, 1, true);
        Orders::transition((int)$third->id, 'paid');
        self::assertSame(900, Credits::balance($user), 'rende sobre o que foi pago');
        Orders::transition((int)$third->id, 'refunded');
        self::assertSame(1000, Credits::balance($user));
        Orders::transition((int)$first->id, 'refunded');
        self::assertSame(0, Credits::balance($user), 'o reembolso tira o cashback do pedido');
    }

    public function testCashbackWaitsExpiresAndSpendsTheOldestFirst(): void
    {
        $this->cashback(7);
        $user = $this->user();
        $variant = $this->variant(10, '100.00');
        $orders = [];
        foreach ([1, 2] as $n) {
            $orders[$n] = $this->buy($variant, $user);
            Orders::transition((int)$orders[$n]->id, 'paid');
        }
        self::assertSame(0, Credits::balance($user));
        self::assertCount(2, Credits::of($user));
        Db::run('UPDATE shop_credits SET available_at=NOW()');
        Db::run('UPDATE shop_credits SET expires_at=DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE order_id=:o', ['o' => $orders[2]->id]);
        self::assertSame(2000, Credits::balance($user));
        self::assertSame(0, Credits::spend($user, (int)$orders[1]->id, 1200));
        self::assertSame(['1' => '2.00', '2' => '10.00'], array_map(static fn(object $o): string => (string)Db::value('SELECT used FROM shop_credits WHERE order_id=:o', ['o' => $o->id]), $orders));
        Db::run('UPDATE shop_credits SET expires_at=NOW()');
        self::assertSame(0, Credits::balance($user));
    }

    public function testGuestCashbackGoesToTheAccountCreatedLater(): void
    {
        $this->cashback();
        $this->enter(null);
        $order = $this->buy($this->variant(5, '100.00'), null);
        Orders::transition((int)$order->id, 'paid');
        $user = $this->user('depois', false);
        self::assertSame(0, Credits::balance($user));
        Credits::claim((int)$order->id, $user);
        self::assertSame(1000, Credits::balance($user));
        Credits::claim((int)$order->id, $this->user('outra', false));
        self::assertSame(1000, Credits::balance($user));
    }

    public function testCashbackCannotBeSpentTwiceNorByAGuest(): void
    {
        $this->cashback();
        $user = $this->user();
        $variant = $this->variant(10, '100.00');
        Orders::transition((int)$this->buy($variant, $user)->id, 'paid');
        $_COOKIE = [];
        $cart = Cart::current();
        $cart->add($variant, 1);
        $cart->useCredit(true);
        self::assertSame(1000, $cart->summary()->credit);
        $this->enter(null);
        self::assertSame(0, $cart->summary()->credit);
        $this->enter($user);
        $quote = Freight::quotes('30130010', $cart->summary())[0];
        $this->refuses(static fn() => Orders::place($cart, self::customer(), $quote, bin2hex(random_bytes(16)), null), 'saldo de cashback mudou');
        self::assertSame(1000, Credits::balance($user));
    }

    public function testApprovedResellerPaysTheWholesalePrice(): void
    {
        Store::set('wholesale.mode', 'both');
        Store::set('wholesale.percent', '30');
        $own = $this->variant(50, '100.00');
        $general = $this->variant(50, '100.00');
        Db::update('shop_variants', $own, ['wholesale_price' => '60.00']);
        $user = $this->user();
        $price = static fn(int $variant): string => Catalog::listing(['ids' => [(int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variant])]])['items'][0]->price_min;
        Wholesale::ask($user = Db::one('SELECT * FROM users WHERE id=:u', ['u' => $user]), 'Loja Boa', '11.222.333/0001-81', '', '');
        self::assertSame('100.00', $price($own), 'pedido pendente não muda o preço');
        Wholesale::decide((int)$user->id, 'approved');
        self::assertSame(['60.00', '70.00'], [$price($own), $price($general)]);
        Db::insert('shop_campaigns', ['name' => 'Oferta', 'percent' => '35', 'scope' => 'all', 'starts_at' => date('Y-m-d H:i:s', time() - 60), 'ends_at' => date('Y-m-d H:i:s', time() + 60)]);
        self::assertSame(['60.00', '65.00'], [$price($own), $price($general)], 'vale o menor preço');

        $this->cashback();
        Db::insert('shop_coupons', ['code' => 'DEZ', 'type' => 'percent', 'value' => '10', 'active' => 1]);
        Db::insert('shop_discount_tiers', ['kind' => 'quantity', 'minimum' => 2, 'percent' => '10', 'active' => 1]);
        $order = $this->buy($own, (int)$user->id, 30);
        self::assertSame(['1800.00', '0.00', '0.00', 1], [$order->subtotal, $order->discount, $order->cashback_percent, (int)$order->wholesale]);
        $this->refuses(static fn() => Cart::current()->applyCoupon('DEZ'), 'atacado');
        Wholesale::decide((int)$user->id, 'rejected');
        self::assertSame('65.00', $price($own));
    }

    public function testWholesaleOnlyStoreShowsNoPriceToOthers(): void
    {
        Store::set('wholesale.mode', 'only');
        $variant = $this->variant(5, '100.00');
        $this->enter(null);
        $product = Catalog::product((string)Db::value('SELECT p.slug FROM shop_products p JOIN shop_variants v ON v.product_id=p.id WHERE v.id=:v', ['v' => $variant]));
        self::assertSame('0.00', $product->variants[0]->price);
        self::assertSame('100.00', Catalog::productById((int)$product->id)->variants[0]->price, 'o painel continua vendo');
        self::assertFalse(Bundles::any());
        $this->refuses(static fn() => Cart::current()->add($variant, 1), 'revendedor');
        self::assertFalse(Cart::current()->summary()->sellable);
    }

    public function testResellerNeedsAValidCompanyNumber(): void
    {
        Store::set('wholesale.mode', 'both');
        $user = Db::one('SELECT * FROM users WHERE id=:u', ['u' => $this->user()]);
        $this->refuses(static fn() => Wholesale::ask($user, 'Loja Boa', '529.982.247-25', '', ''), 'CNPJ');
        Wholesale::ask($user, 'Loja Boa', '11.222.333/0001-81', '', '');
        $this->refuses(static fn() => Wholesale::ask($user, 'Loja Boa', '11.222.333/0001-81', '', ''), 'já está com a loja');
    }

    public function testCompanyNumberWithLettersIsKeptAndFound(): void
    {
        Store::set('wholesale.mode', 'both');
        $id = $this->user();
        Wholesale::ask(Db::one('SELECT * FROM users WHERE id=:u', ['u' => $id]), 'Loja Nova', '12.abc.345/01de-35', '', '');
        self::assertSame('12ABC34501DE35', Wholesale::request($id)->document);
        Db::update('users', $id, ['document' => '12ABC34501DE35', 'password' => password_hash('senha-de-teste-1', PASSWORD_DEFAULT)]);
        foreach (['12.ABC.345', '12abc34501de35'] as $typed) {
            self::assertSame([$id], array_map(static fn(object $c): int => (int)$c->account, CustomerList::rows(CustomerList::clean(['q' => $typed]), 10, 0)), $typed);
        }
        $auth = new Auth();
        self::assertSame($id, (int)$auth->attempt('12.ABC.345/01DE-35', 'senha-de-teste-1')?->id);
    }

    public function testCartLimitsBlockTheOrder(): void
    {
        $this->enter(null);
        $variant = $this->variant(20, '50.00');
        $product = (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variant]);
        Store::set('rules.min_total', '120.00');
        Store::set('rules.max_items', '5');
        $cart = Cart::current();
        $cart->add($variant, 2);
        self::assertSame(['O pedido mínimo é de R$ 120,00. Faltam R$ 20,00.'], array_map(static fn(string $t): string => str_replace("\u{a0}", ' ', $t), $cart->summary()->blocks));
        self::assertFalse($cart->summary()->sellable);
        $quote = Freight::quotes('30130010', $cart->summary())[0];
        $this->refuses(static fn() => Orders::place($cart, self::customer(), $quote, bin2hex(random_bytes(16)), null), 'pedido mínimo');
        self::assertSame([20, 0], $this->stock($variant), 'a reserva é desfeita');
        $cart->set($variant, 4);
        self::assertTrue($cart->summary()->sellable);
        Db::update('shop_products', $product, ['min_quantity' => 5, 'max_quantity' => null]);
        self::assertStringContainsString('pelo menos 5', $cart->summary()->blocks[0]);
        Db::update('shop_products', $product, ['min_quantity' => null, 'max_quantity' => 3]);
        self::assertStringContainsString('limite é de 3', $cart->summary()->blocks[0]);
        $cart->set($variant, 6);
        self::assertCount(2, $cart->summary()->blocks);
    }

    public function testPaymentAndStateLimits(): void
    {
        $this->enter(null);
        Store::set('payment.demo.enabled', '0');
        Store::set('payment.pix.enabled', '1');
        Store::set('payment.pix.key', 'loja@example.com');
        Store::set('payment.pix.discount', '10');
        $pix = array_values(array_filter(array_keys(Payments::options()), static fn(string $k): bool => str_starts_with($k, 'pix:')))[0];
        Store::set('rules.payments', json_encode([$pix => ['min' => 5000, 'max' => 15000]]));
        self::assertArrayHasKey($pix, Payments::options(10000));
        self::assertArrayNotHasKey($pix, Payments::options(15001));
        $order = $this->buy($this->variant(5, '100.00'), null, 2);
        self::assertSame('0.00', $order->pix_offer, 'sem Pix nesse valor não há desconto a prometer');
        $this->refuses(static fn() => Payments::start($order, $pix), 'Escolha uma forma');

        Store::set('rules.states_blocked', 'MG,SP');
        self::assertFalse(PurchaseRules::delivers('MG'));
        $cart = Cart::current();
        $cart->add($this->variant(5, '100.00'), 1);
        self::assertSame([], Freight::quotes('30130010', $cart->summary()));
        self::assertNotSame([], Freight::quotes('80010000', $cart->summary()));
        Store::set('shipping.pickup.enabled', '1');
        self::assertTrue(Freight::quotes('30130010', $cart->summary())[0]->pickup);
    }

    public function testTwoStepFollowsTheStandard(): void
    {
        // Vetores da RFC 6238 para SHA-1, com os seis últimos números.
        $key = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        self::assertSame(['287082', '081804', '005924'], [TwoStep::code($key, intdiv(59, 30)), TwoStep::code($key, intdiv(1111111109, 30)), TwoStep::code($key, intdiv(1234567890, 30))]);
    }

    public function testTwoStepAsksOncePerLoginAndNeverRepeatsACode(): void
    {
        $user = $this->user();
        self::assertTrue(TwoStep::passed($user));
        $key = TwoStep::prepare($user, 'ana@regras.test', 'Loja')['key'];
        self::assertTrue(TwoStep::passed($user), 'só vale depois de confirmada');
        self::assertNotSame($key, Db::value('SELECT secret FROM user_two_step WHERE user_id=:u', ['u' => $user]));
        $step = intdiv(time(), 30);
        $codes = TwoStep::confirm($user, TwoStep::code($key, $step));
        self::assertCount(8, $codes);
        self::assertTrue(TwoStep::passed($user));

        $this->enter($user);
        self::assertFalse(TwoStep::passed($user));
        $this->refuses(static fn() => TwoStep::check($user, TwoStep::code($key, $step)), 'já foi usado');
        $this->refuses(static fn() => TwoStep::check($user, '000000x'), 'não confere');
        TwoStep::check($user, strtoupper($codes[0]));
        self::assertTrue(TwoStep::passed($user));
        self::assertSame(7, TwoStep::recoveryLeft($user));
        $this->enter($user);
        $this->refuses(static fn() => TwoStep::check($user, $codes[0]), 'não confere');
        foreach ([1, 2, 3] as $try) {
            try {
                TwoStep::check($user, 'errado');
            } catch (ShopException $exception) {
                $last = $exception->getMessage();
            }
        }
        self::assertStringContainsString('Muitas tentativas', $last);
        self::assertFalse(TwoStep::passed($user));
        self::assertSame('abc', Secrets::unseal(Secrets::seal('abc')));
    }
}
