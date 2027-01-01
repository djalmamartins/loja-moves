<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Core\Session;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Customers;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Goals;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payment\PaymentResult;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Returns;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\Vouchers;

/** Vale-presente: nasce do pagamento, paga como dinheiro e nunca gasta nem perde um centavo a mais. */
final class VoucherTest extends ShopTestCase
{
    private const WHO = 1;
    private const FORM = ['value' => '10000', 'to_name' => 'Carla Souza', 'from_name' => 'Ana', 'send' => 'email', 'to_email' => 'Carla@Example.com', 'message' => 'Feliz aniversário!'];

    protected function setUp(): void
    {
        parent::setUp();
        Db::run("DELETE FROM users WHERE email LIKE '%@vale.test'");
        $this->login(null);
        Store::set('voucher.enabled', '1');
    }

    protected function tearDown(): void
    {
        $this->login(null);
        parent::tearDown();
    }

    private function login(?int $id): void
    {
        (new Session())->unset('authUser')->unset('authSecond');
        if ($id) {
            (new Session())->set('authUser', $id);
        }
    }

    private function user(string $name): int
    {
        return Db::insert('users', ['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => "{$name}@vale.test", 'document' => 'V' . substr(md5($name), 0, 12), 'password' => 'x', 'level' => 1]);
    }

    private function ordered(array $form = []): object
    {
        [$row, $errors] = Vouchers::check($form + self::FORM);
        self::assertSame([], $errors);
        $who = array_filter(self::customer(), static fn(string $key): bool => str_starts_with($key, 'customer_'), ARRAY_FILTER_USE_KEY);
        return Vouchers::order($row, $who, bin2hex(random_bytes(16)), null);
    }

    private function bought(int $cents = 10000): object
    {
        $order = $this->ordered($cents === 10000 ? [] : ['value' => 'outro', 'other' => number_format($cents / 100, 2, ',', '')]);
        Orders::transition((int)$order->id, 'paid');
        return Vouchers::ofOrder((int)$order->id);
    }

    private function cart(int $variant, int $quantity, object ...$vouchers): Cart
    {
        $_COOKIE = [];
        $cart = Cart::current();
        $cart->add($variant, $quantity);
        foreach ($vouchers as $voucher) {
            $cart->addVoucher(Vouchers::code($voucher));
        }
        return $cart;
    }

    private function close(Cart $cart, ?int $user = null): object
    {
        $sum = $cart->summary();
        return Orders::place($cart, self::customer(), Freight::quotes('30130010', $sum)[0], bin2hex(random_bytes(16)), $user, null, $sum->total, null, $sum->cover);
    }

    private function left(object $voucher): int
    {
        return Vouchers::left(Vouchers::find((int)$voucher->id));
    }

    private function refuses(string $message, callable $work): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
            return;
        }
        self::fail("Devia recusar com: {$message}");
    }

    public function testStartsOffAndChecksTheForm(): void
    {
        Store::set('voucher.enabled', '0');
        self::assertFalse(Vouchers::selling());
        self::assertFalse(Vouchers::accepting());
        Store::set('voucher.enabled', '1');
        [, $errors] = Vouchers::check(['value' => '12345', 'send' => 'email', 'to_email' => 'x']);
        self::assertSame(['value', 'to_name', 'to_email'], array_keys($errors));
        foreach (['10' => false, '20,00' => true, '1.000,00' => true, '1000,01' => false, '-50' => false, 'abc' => false] as $typed => $good) {
            self::assertSame($good, !isset(Vouchers::check(['value' => 'outro', 'other' => (string)$typed] + self::FORM)[1]['value']), (string)$typed);
        }
        self::assertNull(Vouchers::check(['send' => 'me'] + self::FORM)[0]['to_email']);
    }

    public function testCodeOnlyExistsAfterThePayment(): void
    {
        $order = $this->ordered();
        $voucher = Vouchers::ofOrder((int)$order->id);
        self::assertSame(['100.00', '0.00', 'pending'], [$order->total, $order->shipping, $order->status]);
        self::assertNull($voucher->code_hash);
        self::assertSame('pending', Vouchers::status($voucher));
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_credits'));
        $payment = Db::insert('shop_payments', ['order_id' => $order->id, 'provider' => 'demo', 'method' => 'pix', 'idempotency_key' => 'v', 'amount' => $order->total]);
        Payments::apply($payment, new PaymentResult('approved', 'x', 10000));
        $voucher = Vouchers::find((int)$voucher->id);
        self::assertSame(['delivered', 'open', 10000], [Orders::find((int)$order->id)->status, Vouchers::status($voucher), Vouchers::left($voucher)]);
        self::assertMatchesRegularExpression('/^([A-Z2-9]{4}-){3}[A-Z2-9]{4}$/', $code = Vouchers::code($voucher));
        self::assertStringNotContainsString(str_replace('-', '', $code), json_encode(Db::all('SELECT code_hash, code_sealed FROM shop_vouchers')), 'o código não fica legível no banco');
        self::assertSame((int)$voucher->id, (int)Vouchers::byCode(strtolower(str_replace('-', ' ', $code)))->id);
        self::assertSame((int)$voucher->id, (int)Vouchers::byLink(basename(Vouchers::link($voucher)))->id);
        self::assertNull(Vouchers::byLink($voucher->id . '-' . str_repeat('a', 40)));
        $mails = Db::all('SELECT * FROM mail_queue ORDER BY id');
        self::assertCount(3, $mails, 'pedido recebido, presente e confirmação');
        $found = array_filter($mails, static fn(object $mail): bool => str_contains(json_encode($mail), $code));
        self::assertCount(1, $found);
        self::assertStringContainsString('carla@example.com', json_encode(array_values($found)[0]));
        Payments::apply($payment, new PaymentResult('approved', 'x', 10000));
        self::assertSame(0, (int)Db::value("SELECT COUNT(*) FROM shop_order_events WHERE type='attention'"));
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_credits'), 'aviso repetido não cria outro vale');
    }

    public function testTheSameFormMakesOneOrder(): void
    {
        [$row] = Vouchers::check(self::FORM);
        $who = ['customer_name' => 'Ana Souza', 'customer_email' => 'ana@example.com', 'customer_document' => '52998224725', 'customer_phone' => '31987654321'];
        self::assertSame(Vouchers::order($row, $who, 'chave', null)->id, Vouchers::order($row, $who, 'chave', null)->id);
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_vouchers'));
    }

    public function testPaysPartOfThePurchaseAndKeepsTheRest(): void
    {
        $voucher = $this->bought(15000);
        $variant = $this->variant(9, '100.00');
        $cart = $this->cart($variant, 1, $voucher);
        $sum = $cart->summary();
        self::assertSame([0, 10000, 5000], [$sum->total, $sum->voucher, $sum->cover]);
        $order = $this->close($cart);
        // R$ 100 de produto e R$ 20 de entrega saem do vale.
        self::assertSame(['0.00', '100.00', '20.00', '20.00'], [$order->total, $order->voucher_products, $order->voucher_shipping, $order->shipping]);
        self::assertSame(12000, Orders::billed($order), 'a nota sai pelo valor da venda');
        self::assertSame(['Vale usado' => 12000], Orders::discounts($order));
        self::assertSame(3000, $this->left($voucher));
        $order = $this->close($this->cart($variant, 1, $voucher));
        self::assertSame(['90.00', '30.00', '0.00'], [$order->total, $order->voucher_products, $order->voucher_shipping]);
        self::assertSame('used', Vouchers::status(Vouchers::find((int)$voucher->id)));
        $this->refuses('já foi usado', fn() => $this->cart($variant, 1, $voucher));
    }

    public function testItIsPaymentAndNotDiscount(): void
    {
        Store::set('shipping.free_from', '150');
        Store::set('cashback.enabled', '1');
        Store::set('cashback.percent', '10');
        $variant = $this->variant(9, '100.00');
        $plain = $this->cart($variant, 2)->summary();
        $paid = $this->cart($variant, 2, $this->bought(20000))->summary();
        self::assertEquals(Goals::won($plain->goals), Goals::won($paid->goals));
        self::assertSame($plain->cashback, $paid->cashback, 'quem paga com vale ganha o mesmo cashback');
        self::assertSame(Freight::quotes('30130010', $plain)[0]->price, Freight::quotes('30130010', $paid)[0]->price);
        self::assertSame(0, (int)Db::value("SELECT COUNT(*) FROM shop_credits WHERE source='cashback'"), 'comprar o vale não dá cashback');
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_order_items WHERE gift=1'));
    }

    public function testAccountKeepsTheRestAndNobodyElseUsesIt(): void
    {
        [$carla, $bia] = [$this->user('carla'), $this->user('bia')];
        $voucher = $this->bought(20000);
        $variant = $this->variant(9, '100.00');
        $this->login($carla);
        $this->close($this->cart($variant, 1, $voucher), $carla);
        self::assertSame(8000, Credits::balance($carla));
        $cart = $this->cart($variant, 1);
        self::assertSame(8000, $cart->summary()->credit_balance);
        $cart->useCredit(true);
        self::assertSame([2000, 8000], [$cart->summary()->total, $cart->summary()->voucher]);
        $this->login($bia);
        $this->refuses('outra conta', fn() => $this->cart($variant, 1, $voucher));
        $this->login(null);
        $this->refuses('Entre nela', fn() => $this->cart($variant, 1, $voucher));
        $this->refuses('conta de um cliente', static fn() => Vouchers::send(Vouchers::find((int)$voucher->id), 'outro@example.com'));
    }

    public function testCashbackGoesBeforeAndStaysOutOfTheFreight(): void
    {
        $user = $this->user('carla');
        $this->login($user);
        Db::insert('shop_credits', ['user_id' => $user, 'order_id' => $this->order($this->variant())->id, 'amount' => '150.00', 'available_at' => date('Y-m-d H:i:s', time() - 60), 'expires_at' => date('Y-m-d H:i:s', time() + 3600)]);
        $cart = $this->cart($this->variant(9, '100.00'), 1, $voucher = $this->bought());
        $cart->useCredit(true);
        $sum = $cart->summary();
        self::assertSame([0, 10000, 0, 10000], [$sum->total, $sum->credit, $sum->voucher, $sum->cover]);
        $order = $this->close($cart, $user);
        self::assertSame(['0.00', '20.00'], [$order->total, $order->voucher_shipping]);
        self::assertSame(8000, $this->left($voucher));
        self::assertSame('100.00', Db::value("SELECT used FROM shop_credits WHERE source='cashback'"));
    }

    public function testCancelledPurchaseGivesTheMoneyBackAndLatePaymentTakesItAgain(): void
    {
        $voucher = $this->bought(5000);
        $order = $this->close($this->cart($this->variant(9, '100.00'), 1, $voucher));
        self::assertSame(0, $this->left($voucher));
        Orders::transition((int)$order->id, 'cancelled');
        self::assertSame(5000, $this->left($voucher));
        Orders::transition((int)$order->id, 'paid');
        self::assertSame(0, $this->left($voucher));
        self::assertSame('paid', Orders::find((int)$order->id)->status);
    }

    public function testReturnGoesBackToTheVoucherEvenExpired(): void
    {
        $voucher = $this->bought(15000);
        $variant = $this->variant(9, '100.00');
        $order = $this->close($this->cart($variant, 2, $voucher)); // 200 + 20: 150 do vale, 70 em dinheiro
        self::assertSame('70.00', $order->total);
        foreach (['paid', 'processing', 'shipped', 'delivered'] as $step) {
            Orders::transition((int)$order->id, $step);
        }
        Db::run("UPDATE shop_credits SET expires_at=DATE_SUB(NOW(), INTERVAL 1 DAY)");
        $item = (int)Orders::items((int)$order->id)[0]->id;
        $return = Returns::request(Orders::find((int)$order->id), ['reason' => 'regret', 'resolution' => 'refund', 'pieces' => [$item => 2]], []);
        self::assertSame([7000, '150.00'], [Returns::total($return), $return->credit]);
        Returns::approve((int)$return->id, ['send_code' => 'AB123'], self::WHO);
        Returns::receive((int)$return->id, [], self::WHO);
        Returns::finish((int)$return->id, ['paid_by' => 'pix'], self::WHO);
        self::assertSame([15000, 'open'], [$this->left($voucher), Vouchers::status(Vouchers::find((int)$voucher->id))]);
    }

    public function testFreightPaidWithVoucherReturnsToItAndNotInMoney(): void
    {
        $voucher = $this->bought(15000);
        $order = $this->close($this->cart($this->variant(9, '100.00'), 1, $voucher));
        Orders::transition((int)$order->id, 'paid');
        $return = Returns::request(Orders::find((int)$order->id), ['reason' => 'regret'], []);
        self::assertSame([0, '120.00'], [Returns::total($return), $return->credit]);
        Returns::finish((int)$return->id, [], self::WHO);
        self::assertSame(15000, $this->left($voucher));
    }

    public function testBuyerGivesUpOnlyBeforeUse(): void
    {
        $voucher = $this->bought();
        $order = Orders::find((int)$voucher->order_id);
        self::assertNull(Returns::blocked($order));
        $return = Returns::request($order, ['reason' => 'regret'], []);
        self::assertSame(10000, Returns::total($return));
        $this->refuses('dinheiro de volta', fn() => $this->cart($this->variant(), 1, $voucher));
        Returns::finish((int)$return->id, ['paid_by' => 'pix'], self::WHO);
        self::assertSame(['closed', 0, 'refunded'], [Vouchers::status(Vouchers::find((int)$voucher->id)), $this->left($voucher), Orders::find((int)$order->id)->status]);

        $used = $this->bought();
        $this->close($this->cart($this->variant(9, '30.00'), 1, $used));
        self::assertStringContainsString('já foi usado', (string)Returns::blocked(Orders::find((int)$used->order_id)));
        $this->refuses('já foram usados', static fn() => Payments::refund((int)$used->order_id, self::WHO));
    }

    public function testRefundByTheStoreCancelsTheUnusedVoucher(): void
    {
        $voucher = $this->bought();
        Payments::refund((int)$voucher->order_id, self::WHO);
        self::assertSame(['closed', 'refunded'], [Vouchers::status(Vouchers::find((int)$voucher->id)), Orders::find((int)$voucher->order_id)->status]);
        $this->refuses('cancelado', fn() => $this->cart($this->variant(), 1, $voucher));
    }

    public function testStoreCancelsWhatIsLeftAndLaterReturnsStillCount(): void
    {
        $voucher = $this->bought();
        $order = $this->close($this->cart($this->variant(9, '30.00'), 1, $voucher)); // 30 + 20
        $this->refuses('motivo', static fn() => Vouchers::close((int)$voucher->id, '', '', self::WHO));
        self::assertSame(5000, Vouchers::close((int)$voucher->id, 'Cliente pediu', 'pix', self::WHO));
        self::assertSame(['closed', 0], [Vouchers::status(Vouchers::find((int)$voucher->id)), $this->left($voucher)]);
        Orders::transition((int)$order->id, 'cancelled');
        self::assertSame([5000, 'open'], [$this->left($voucher), Vouchers::status(Vouchers::find((int)$voucher->id))]);
    }

    public function testNewAddressMakesANewCode(): void
    {
        $voucher = $this->bought();
        $old = Vouchers::code($voucher);
        $link = basename(Vouchers::link($voucher));
        $cart = $this->cart($this->variant(), 1, $voucher);
        self::assertSame($old, Vouchers::code(Vouchers::send($voucher)));
        $sent = Vouchers::send($voucher, 'certo@example.com');
        self::assertNotSame($old, Vouchers::code($sent));
        self::assertNull(Vouchers::byCode($old));
        self::assertNull(Vouchers::byLink($link));
        self::assertSame(0, $cart->summary()->voucher, 'o carrinho de quem tinha o código antigo perde o vale');
    }

    public function testValidityFollowsTheRuleOfTheDay(): void
    {
        $base = ['enabled' => true, 'values' => '50; 100', 'free' => true, 'min' => '20', 'max' => '500'];
        $this->refuses('12 a 60', static fn() => Vouchers::saveRules($base + ['months' => '6']));
        $forever = $this->bought();
        Vouchers::saveRules($base + ['months' => '12']);
        $year = $this->bought();
        self::assertSame('Sem prazo de validade', Vouchers::until(Vouchers::find((int)$forever->id)->expires_at));
        self::assertSame(date('Y-m-d 23:59:59', strtotime('+12 months')), $year->expires_at);
        Db::run('UPDATE shop_credits SET expires_at=DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id=:c', ['c' => $year->credit_id]);
        self::assertSame('expired', Vouchers::status(Vouchers::find((int)$year->id)));
        $this->refuses('venceu', fn() => $this->cart($this->variant(), 1, $year));
        Vouchers::extend((int)$year->id, date('Y-m-d', strtotime('+30 days')), self::WHO);
        self::assertSame(5000, $this->cart($this->variant(9, '50.00'), 1, $year)->summary()->voucher);
        self::assertSame([1, 1, 0], [Vouchers::count('open', 'carla') - 1, Vouchers::count('open', Vouchers::find((int)$year->id)->code_end), Vouchers::count('expired')]);
    }

    public function testGuessingStopsAfterSomeTries(): void
    {
        $cart = $this->cart($this->variant(), 1);
        for ($i = 0; $i < 15; $i++) {
            $this->refuses('Não encontramos', static fn() => $cart->addVoucher('AAAA-BBBB-CCCC-' . str_pad((string)(2222 + $i), 4, '2')));
        }
        $this->refuses('Muitas tentativas', fn() => $cart->addVoucher(Vouchers::code($this->bought())));
    }

    public function testErasingAnAccountTakesTheAddressAndKeepsTheMoney(): void
    {
        $voucher = $this->bought();
        $carla = $this->user('carla');
        Db::update('shop_vouchers', (int)$voucher->id, ['to_email' => 'carla@vale.test']);
        Credits::keep([(int)$voucher->credit_id], $carla);
        Customers::erase($carla);
        $after = Vouchers::find((int)$voucher->id);
        self::assertSame([null, null, null, 10000], [$after->to_email, $after->message, $after->user_id, Vouchers::left($after)]);
        self::assertNull(Vouchers::refusal($after, null));
    }

    public function testVoucherPurchasesStayOutOfDispatchAndCoupons(): void
    {
        $voucher = $this->bought();
        self::assertNull(Db::value('SELECT coupon_code FROM shop_orders WHERE id=:o', ['o' => $voucher->order_id]));
        self::assertSame(0, (int)Db::value("SELECT COUNT(*) FROM shop_orders WHERE status IN ('paid','processing')"));
        self::assertSame(['sold' => 10000, 'used' => 0, 'open' => 10000, 'expired' => 0], Vouchers::totals());
    }
}
