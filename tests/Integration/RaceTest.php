<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Db;
use Source\Services\Shop\Orders;
use Source\Services\Shop\SaleLinks;
use Source\Services\Shop\Store;
use Source\Services\Shop\Vouchers;

/**
 * Compradores reais, em processos separados, fechando no mesmo instante.
 *
 * Cada caso roda com innodb_snapshot_isolation ligado, como no MariaDB 11.6 em diante, e desligado, como nos anteriores.
 */
final class RaceTest extends ShopTestCase
{
    private const BUY = '$cart = Cart::current(); $cart->add((int)$argv[2], 1); if ($argv[3]) { $cart->applyCoupon($argv[3]); }
        $seen = $cart->summary(); $quote = Freight::quotes("30130010", $seen)[0]; $wait();
        Orders::place($cart, $customer, $quote, uniqid("", true), null, Gifts::signature($seen->gifts), $seen->total);';

    /** @return array<string,array{int}> */
    public static function snapshots(): array
    {
        return ['foto ligada' => [1], 'foto desligada' => [0]];
    }

    /** @return array<string,int> quantos processos terminaram com cada resposta */
    private function race(int $snapshot, int $times, string $code, string|int ...$arguments): array
    {
        if ($snapshot && !Db::one("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'")) {
            self::markTestSkipped('Este banco não tem innodb_snapshot_isolation.');
        }
        $script = tempnam(sys_get_temp_dir(), 'loja');
        file_put_contents($script, '<?php require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';
            use Source\Services\Shop\{Cart,Credits,Db,Freight,Gifts,Orders,Payments,ShopException}; use Source\Services\Shop\Payment\PaymentResult;
            if (Db::one("SHOW VARIABLES LIKE \'innodb_snapshot_isolation\'")) { Db::run("SET SESSION innodb_snapshot_isolation=' . $snapshot . '"); }
            $customer = ["customer_email" => getmypid() . "@example.com"] + ' . var_export(self::customer(), true) . ';
            $wait = static function () use ($argv): void { while (microtime(true) < (float)$argv[1]) usleep(200); };
            try { ' . $code . ' echo "feito"; } catch (ShopException $e) { echo $e->getMessage(); }');
        $start = microtime(true) + 1.2;
        $processes = [];
        for ($i = 0; $i < $times; $i++) {
            $processes[] = [proc_open([PHP_BINARY, $script, (string)$start, ...array_map(static fn(string|int $a): string => str_replace('#', (string)$i, (string)$a), $arguments)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
        }
        $results = [];
        foreach ($processes as [$process, $pipes]) {
            $results[] = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            proc_close($process);
        }
        unlink($script);
        $tally = array_count_values($results);
        ksort($tally);
        return $tally;
    }

    #[DataProvider('snapshots')]
    public function testConcurrentBuyersNeverOversell(int $snapshot): void
    {
        $variant = $this->variant(2);
        self::assertSame(['O estoque de um dos itens acabou de mudar. Revise o carrinho.' => 6, 'feito' => 2], $this->race($snapshot, 8, self::BUY, $variant, ''));
        self::assertSame([2, 2], $this->stock($variant));
        self::assertSame(2, (int)Db::value('SELECT COUNT(*) FROM shop_orders'));
    }

    #[DataProvider('snapshots')]
    public function testLimitedGiftStopsAtTheLimit(int $snapshot): void
    {
        $gift = Db::insert('shop_gifts', ['variant_id' => $this->variant(50, '9.00'), 'minimum' => '0', 'max_orders' => 3]);
        $tally = $this->race($snapshot, 8, self::BUY, $this->variant(50), '');
        self::assertSame(['O brinde desta compra mudou ou acabou agora. Atualize a página e confira antes de fechar o pedido.' => 5, 'feito' => 3], $tally);
        self::assertSame([3, 3], [(int)Db::value('SELECT used FROM shop_gifts WHERE id=:g', ['g' => $gift]), (int)Db::value('SELECT COUNT(*) FROM shop_order_items WHERE gift=1')]);
    }

    #[DataProvider('snapshots')]
    public function testLimitedCouponNeverChangesThePriceInSilence(int $snapshot): void
    {
        Db::insert('shop_coupons', ['code' => 'TRES', 'type' => 'percent', 'value' => '10', 'max_uses' => 3]);
        $tally = $this->race($snapshot, 8, self::BUY, $this->variant(50), 'TRES');
        self::assertSame(3, $tally['feito'] ?? 0, json_encode($tally, JSON_UNESCAPED_UNICODE));
        self::assertSame(8, array_sum($tally));
        self::assertCount(0, preg_grep('/Exception|Error|SQLSTATE/', array_keys($tally)));
        self::assertSame([3, 3], [(int)Db::value('SELECT used FROM shop_coupons'), (int)Db::value("SELECT COUNT(*) FROM shop_orders WHERE coupon_code='TRES' AND discount>0")]);
    }

    #[DataProvider('snapshots')]
    public function testRepeatedClicksMakeOneOrder(int $snapshot): void
    {
        $variant = $this->variant(50);
        Cart::current()->add($variant, 1);
        $tally = $this->race($snapshot, 6, '$_COOKIE["cart"] = $argv[3]; $cart = Cart::current(); $quote = Freight::quotes("30130010", $cart->summary())[0]; $wait(); Orders::place($cart, $customer, $quote, "mesma-chave", null);', $variant, $_COOKIE['cart']);
        self::assertSame(['feito' => 6], $tally);
        self::assertSame([50, 1], $this->stock($variant));
        self::assertSame([1, 1], [(int)Db::value('SELECT COUNT(*) FROM shop_orders'), (int)Db::value('SELECT COUNT(*) FROM mail_queue')]);
    }

    /** Duas pessoas abrem o mesmo link e confirmam juntas, enquanto outras disputam a peça que sobrou na loja. */
    #[DataProvider('snapshots')]
    public function testASaleLinkBecomesOneOrderAndKeepsItsPieces(int $snapshot): void
    {
        $variant = $this->variant(3);
        $link = SaleLinks::create(['form_key' => bin2hex(random_bytes(16)), 'items' => [$variant => 2], 'origin' => 'whatsapp', 'delivery' => 'choose', 'hours' => '24', 'hold' => '1', 'discount' => '10'], 0, 'Bia', true);
        $tally = $this->race($snapshot, 6, 'if ((int)$argv[3] < 3) { $link = \Source\Services\Shop\SaleLinks::find((int)$argv[4]); $cart = \Source\Services\Shop\SaleLinks::cart($link); $sum = $cart->summary();
            $quote = Freight::quotes("30130010", $sum)[0]; $wait(); Orders::place($cart, $customer, $quote, $link->form_key, null, Gifts::signature($sum->gifts), $sum->total, $link); echo "link "; }
            else { $argv[3] = ""; ' . self::BUY . ' }', $variant, '#', (int)$link->id);
        self::assertSame(['O estoque de um dos itens acabou de mudar. Revise o carrinho.' => 2, 'feito' => 1, 'link feito' => 3], $tally);
        self::assertSame([3, 3], $this->stock($variant));
        self::assertSame(2, (int)Db::value('SELECT COUNT(*) FROM shop_orders'));
    }

    #[DataProvider('snapshots')]
    public function testCashbackIsSpentOnce(int $snapshot): void
    {
        Db::run("DELETE FROM users WHERE email='ana@corrida.test'");
        $user = Db::insert('users', ['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => 'ana@corrida.test', 'document' => 'T-corrida', 'password' => 'x', 'level' => 1]);
        $order = (int)$this->order($this->variant(50))->id;
        $credit = Db::insert('shop_credits', ['user_id' => $user, 'order_id' => $order, 'amount' => '50.00', 'available_at' => date('Y-m-d H:i:s', time() - 60), 'expires_at' => date('Y-m-d H:i:s', time() + 3600)]);
        $tally = $this->race($snapshot, 6, '$wait(); Db::transaction(static function () use ($argv): void { Credits::balance((int)$argv[2]); usleep(20000); if (Credits::spend((int)$argv[2], (int)$argv[3], 2000)) { throw new ShopException("sem saldo"); } });', $user, $order);
        self::assertSame(['feito' => 2, 'sem saldo' => 4], $tally);
        self::assertSame('40.00', Db::value('SELECT used FROM shop_credits WHERE id=:c', ['c' => $credit]));
        Db::run('DELETE FROM users WHERE id=:u', ['u' => $user]);
    }

    /** Seis pessoas com o mesmo código fecham juntas: o saldo paga uma compra, e as outras são avisadas. */
    #[DataProvider('snapshots')]
    public function testAGiftVoucherIsNeverSpentTwice(int $snapshot): void
    {
        Store::set('voucher.enabled', '1');
        $who = array_filter(self::customer(), static fn(string $key): bool => str_starts_with($key, 'customer_'), ARRAY_FILTER_USE_KEY);
        $gift = Vouchers::order(Vouchers::check(['value' => '5000', 'to_name' => 'Carla', 'from_name' => 'Ana', 'send' => 'me'])[0], $who, 'vale', null);
        Orders::transition((int)$gift->id, 'paid');
        $voucher = Vouchers::ofOrder((int)$gift->id);
        $tally = $this->race($snapshot, 6, '$cart = Cart::current(); $cart->add((int)$argv[2], 1); $cart->addVoucher($argv[3]); $seen = $cart->summary(); $quote = Freight::quotes("30130010", $seen)[0]; $wait();
            Orders::place($cart, $customer, $quote, uniqid("", true), null, null, $seen->total, null, $seen->cover);', $this->variant(50, '30.00'), Vouchers::code($voucher));
        self::assertSame(1, $tally['feito'] ?? 0, json_encode($tally, JSON_UNESCAPED_UNICODE));
        self::assertCount(0, preg_grep('/Exception|Error|SQLSTATE/', array_keys($tally)));
        self::assertSame(['50.00', '50.00'], [Db::value('SELECT used FROM shop_credits WHERE id=:c', ['c' => $voucher->credit_id]), Db::value('SELECT SUM(amount) FROM shop_credit_uses')]);
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_orders WHERE voucher=0'));
    }

    #[DataProvider('snapshots')]
    public function testTwoPaymentsApprovedTogetherAreNoticed(int $snapshot): void
    {
        Store::set('payment.pix.enabled', '1');
        $variant = $this->variant(5);
        $order = $this->order($variant);
        foreach (['pix', 'card'] as $method) {
            $ids[] = Db::insert('shop_payments', ['order_id' => $order->id, 'provider' => 'mercadopago', 'method' => $method, 'idempotency_key' => $method, 'amount' => $order->total]);
        }
        self::assertSame(['feito' => 2], $this->race($snapshot, 2, '$id = (int)explode(",", $argv[2])[(int)$argv[3]]; $wait(); Payments::apply($id, new PaymentResult("approved", "x$id", null));', implode(',', $ids), '#'));
        self::assertSame('paid', Orders::find((int)$order->id)->status);
        self::assertSame([4, 0], $this->stock($variant));
        self::assertSame(1, (int)Db::value("SELECT COUNT(*) FROM shop_order_events WHERE type='attention'"), 'o pagamento repetido precisa aparecer para a loja');
    }
}
