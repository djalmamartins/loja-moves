<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Cart;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Customers;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\ReturnMath;
use Source\Services\Shop\ReturnRules;
use Source\Services\Shop\Returns;
use Source\Services\Shop\SaleLinks;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** Trocas e devoluções: a conta de cada peça, os prazos, o estoque e quem pode o quê. */
final class ReturnsTest extends ShopTestCase
{
    private const WHO = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Db::run("DELETE FROM users WHERE email LIKE '%@troca.test'");
    }

    private function user(string $name = 'ana'): int
    {
        return Db::insert('users', ['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => "{$name}@troca.test", 'document' => 'R' . substr(md5($name), 0, 12), 'password' => 'x', 'level' => 1]);
    }

    /** @param array<int,int> $variants variação => unidades */
    private function bought(array $variants, string $status = 'delivered', ?string $coupon = null, ?int $user = null, array $change = []): object
    {
        $_COOKIE = [];
        $cart = Cart::current();
        foreach ($variants as $variant => $quantity) {
            $cart->add($variant, $quantity);
        }
        $coupon && $cart->applyCoupon($coupon);
        $order = Orders::place($cart, self::customer(), Freight::quotes('30130010', $cart->summary())[0], bin2hex(random_bytes(16)), $user);
        $change && Db::update('shop_orders', (int)$order->id, $change);
        foreach (['paid', 'processing', 'shipped', 'delivered'] as $step) {
            Orders::transition((int)$order->id, $step);
            if ($step === $status) {
                break;
            }
        }
        return Orders::find((int)$order->id);
    }

    private function late(object $order, int $days): object
    {
        Db::update('shop_orders', (int)$order->id, ['delivered_at' => date('Y-m-d H:i:s', strtotime("-{$days} days"))]);
        return Orders::find((int)$order->id);
    }

    /** @return array<int,int> variação => item do pedido */
    private static function lines(object $order): array
    {
        return array_map('intval', array_column(Orders::items((int)$order->id), 'id', 'variant_id'));
    }

    private function ask(object $order, array $variants, string $resolution = 'refund', string $reason = 'regret', array $more = [], array $photos = []): object
    {
        $lines = self::lines($order);
        $pieces = [];
        foreach ($variants as $variant => $quantity) {
            $pieces[$lines[$variant]] = $quantity;
        }
        return Returns::request($order, ['reason' => $reason, 'resolution' => $resolution, 'pieces' => $pieces] + $more, $photos);
    }

    private function arrive(object $return, bool $restock = true): void
    {
        Returns::approve((int)$return->id, ['send_code' => 'AB123'], self::WHO);
        Returns::receive((int)$return->id, $restock ? array_column(Returns::items((int)$return->id), 'quantity', 'id') : [], self::WHO);
    }

    private function refuses(string $message, callable $work): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
            return;
        }
        self::fail("Deveria recusar: {$message}");
    }

    private function category(string $name, int $variant): int
    {
        $id = Db::insert('shop_categories', ['name' => $name, 'slug' => strtolower($name)]);
        Db::insert('shop_product_categories', ['product_id' => Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variant]), 'category_id' => $id]);
        return $id;
    }

    public function testEveryCentIsSharedAmongThePieces(): void
    {
        self::assertSame(['a' => 34, 'b' => 33, 'c' => 33], ReturnMath::spread(100, ['a' => 50, 'b' => 50, 'c' => 50]));
        self::assertSame(['a' => 0, 'b' => 30], ReturnMath::spread(99, ['a' => 0, 'b' => 30]));
    }

    public function testOnePieceOfASetReturnsWhatWasPaidForIt(): void
    {
        [$top, $bottom, $extra] = [$this->variant(5, '120.00'), $this->variant(5, '80.00'), $this->variant(5, '50.00')];
        $set = Db::insert('shop_bundles', ['name' => 'Conjunto verão', 'slug' => 'verao', 'percent' => '10']);
        foreach ([$this->category('Tops', $top), $this->category('Calcinhas', $bottom)] as $i => $category) {
            Db::insert('shop_bundle_slots', ['bundle_id' => $set, 'label' => "Parte {$i}", 'category_id' => $category, 'position' => $i]);
        }
        $order = $this->bought([$top => 1, $bottom => 1, $extra => 1]);
        self::assertSame('20.00', $order->promo_discount);
        $return = $this->ask($order, [$top => 1]);
        self::assertSame(['108.00', '0.00', '0.00'], [$return->money, $return->credit, $return->shipping], 'O conjunto deu 10% só nas duas partes, e o frete fica porque o resto ficou.');
        self::assertSame(10800, Returns::total($return));
        $rest = $this->ask($order, [$bottom => 1, $extra => 1]);
        self::assertSame(['122.00', '20.00'], [$rest->money, $rest->shipping], 'Com o resto, o pedido inteiro voltou e o frete vem junto.');
        self::assertSame(Money::cents($order->total), Returns::total($return) + Returns::total($rest));
    }

    public function testCouponPixAndUsedCreditAreSharedAndCreditGoesBack(): void
    {
        $user = $this->user();
        [$a, $b] = [$this->variant(5, '100.00'), $this->variant(5, '50.00')];
        $old = $this->bought([$this->variant(5, '10.00') => 1], 'delivered', null, $user);
        Db::insert('shop_credits', ['user_id' => $user, 'order_id' => $old->id, 'amount' => '30.00', 'used' => '30.00', 'available_at' => '2020-01-01 00:00:00', 'expires_at' => date('Y-m-d H:i:s', time() + 9999)]);
        // 150 em produtos: 15 de cupom, 30 de saldo e 10,50 de Pix. Foram pagos 94,50 em dinheiro.
        $order = $this->bought([$a => 1, $b => 1], 'delivered', null, $user, ['discount' => '55.50', 'pix_discount' => '10.50', 'credit_used' => '30.00', 'total' => '114.50', 'cashback_percent' => '10']);
        Db::insert('shop_credit_uses', ['credit_id' => Db::value('SELECT id FROM shop_credits WHERE order_id=:o', ['o' => $old->id]), 'order_id' => $order->id, 'amount' => '30.00']);
        $promised = Money::cents(Db::value("SELECT amount FROM shop_credits WHERE order_id=:o AND source='cashback'", ['o' => $order->id]));
        $return = $this->ask($order, [$a => 1]);
        self::assertSame(['63.00', '20.00', '6.30'], [$return->money, $return->credit, $return->cashback]);
        $this->arrive($return);
        Returns::finish((int)$return->id, ['paid_by' => 'pix'], self::WHO);
        self::assertSame('10.00', Db::value('SELECT used FROM shop_credits WHERE order_id=:o', ['o' => $old->id]), 'O saldo usado na peça voltou.');
        self::assertSame($promised - 630, Money::cents(Db::value("SELECT amount FROM shop_credits WHERE order_id=:o AND source='cashback'", ['o' => $order->id])));
        self::assertSame('delivered', Orders::find((int)$order->id)->status);
    }

    public function testTheAgreedDiscountOfAConversationIsSharedByEveryPiece(): void
    {
        [$a, $b] = [$this->variant(5, '150.00'), $this->variant(5, '50.00')];
        Db::run('UPDATE shop_products SET no_promo=1 WHERE id=(SELECT product_id FROM shop_variants WHERE id=:v)', ['v' => $b]);
        $link = SaleLinks::create(['form_key' => bin2hex(random_bytes(16)), 'items' => [$a => 1, $b => 1], 'mode' => 'link', 'origin' => 'whatsapp', 'delivery' => 'agreed', 'agreed_label' => 'Motoboy', 'agreed_price' => '10,00', 'hours' => '24', 'discount' => '20,00', 'discount_kind' => 'fixed'], self::WHO, 'Bia', true);
        $cart = SaleLinks::cart($link);
        $order = Orders::place($cart, self::customer(), SaleLinks::quoteOf($link), $link->form_key, null, null, $cart->summary()->total, $link);
        foreach (['paid', 'processing', 'shipped', 'delivered'] as $step) {
            Orders::transition((int)$order->id, $step);
        }
        $order = Orders::find((int)$order->id);
        $first = $this->ask($order, [$b => 1]);
        self::assertSame(['45.00', '0.00'], [$first->money, $first->shipping]);
        $second = $this->ask($order, [$a => 1]);
        self::assertSame(['135.00', '10.00'], [$second->money, $second->shipping]);
        // No balcão o cliente viu a peça: a desistência da lei é só para compra à distância. Defeito e tamanho continuam.
        $order->sale_origin = 'balcao';
        self::assertSame(['size', 'defect', 'wrong'], array_keys(Returns::reasons($order)));
    }

    public function testErasingTheCustomerWaitsForTheReturnAndDropsPhotosAndNotes(): void
    {
        $user = $this->user();
        $variant = $this->variant(5);
        $order = $this->bought([$variant => 1], 'delivered', null, $user);
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagepng($image);
        $return = $this->ask($order, [$variant => 1], 'refund', 'defect', ['note' => 'Rasgou na minha mão', 'pay_key' => 'ana@troca.test'], [(string)ob_get_clean()]);
        $this->refuses('ainda está em andamento', static fn() => Customers::erase($user));
        $this->arrive($return, false);
        Returns::finish((int)$return->id, ['paid_by' => 'pix'], self::WHO);
        Customers::erase($user);
        $return = Returns::find((int)$return->id);
        self::assertSame([null, null, []], [$return->note, $return->pay_key, Returns::photos((int)$return->id)]);
        self::assertSame('done', $return->status);
    }

    public function testRepeatedPiecesNeverReturnMoreThanWasPaid(): void
    {
        $variant = $this->variant(9, '33.33');
        $order = $this->bought([$variant => 3], 'delivered', null, null, ['discount' => '10.00', 'total' => '109.99']);
        $returns = array_map(fn(): object => $this->ask($order, [$variant => 1]), range(1, 3));
        self::assertSame(8999, array_sum(array_map(static fn(object $r): int => Money::cents($r->money), $returns)));
        self::assertSame(['0.00', '0.00', '20.00'], array_column($returns, 'shipping'));
        $this->refuses('Todas as peças', fn() => $this->ask($order, [$variant => 1]));
        Returns::cancel((int)$returns[1]->id);
        self::assertSame($returns[1]->money, $this->ask($order, [$variant => 1])->money, 'A peça liberada vale o mesmo no pedido novo.');
    }

    public function testGiftComesBackWhenTheRestDoesNotReachItsMinimum(): void
    {
        [$a, $b, $gift] = [$this->variant(9, '100.00'), $this->variant(9, '60.00'), $this->variant(9, '15.00')];
        Db::insert('shop_gifts', ['variant_id' => $gift, 'minimum' => '150.00']);
        $order = $this->bought([$a => 1, $b => 1]);
        $names = static fn(object $return): array => array_map('intval', array_column(Returns::items((int)$return->id), 'variant_id'));
        $line = self::lines($order);
        $quote = Returns::quote($order, 'defect', 'refund', [$line[$a] => 1]);
        self::assertCount(1, $quote->lines, 'Com defeito, o brinde fica.');
        self::assertSame([$b, $gift], $names($this->ask($order, [$b => 1])));
        $big = $this->bought([$a => 3]);
        self::assertSame([$a], $names($this->ask($big, [$a => 1])), 'Ficaram R$ 200, que ainda dão direito ao brinde.');
        self::assertSame([$a], $names($this->ask($this->bought([$a => 2]), [$a => 1], 'credit', 'defect')));
    }

    public function testPieceOutsidePromotionsReturnsItsFullPrice(): void
    {
        [$open, $out] = [$this->variant(9, '100.00'), $this->variant(9, '100.00')];
        $product = (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $out]);
        Db::update('shop_products', $product, ['no_promo' => 1]);
        Db::insert('shop_discount_tiers', ['kind' => 'quantity', 'minimum' => 1, 'percent' => '10']);
        Store::forget();
        $order = $this->bought([$open => 1, $out => 1], 'delivered', null, null, ['cashback_percent' => '10']);
        self::assertSame('10.00', $order->promo_discount);
        // Mudar o cadastro depois da compra não muda a conta dela.
        Db::update('shop_products', $product, ['no_promo' => 0]);
        $line = self::lines($order);
        $quote = static fn(int $variant): object => Returns::quote($order, 'regret', 'refund', [$line[$variant] => 1]);
        self::assertSame([9000, 900], [$quote($open)->money, $quote($open)->cashback]);
        self::assertSame([10000, 0], [$quote($out)->money, $quote($out)->cashback]);
    }

    public function testDeadlinesCountFromTheDeliveryAndTheLawIsTheMinimum(): void
    {
        $order = $this->bought([$this->variant(9) => 1]);
        self::assertSame(['regret', 'size', 'defect', 'wrong'], array_keys(Returns::reasons($this->late($order, 7))));
        $order = $this->late($order, 8);
        self::assertSame(['size', 'defect', 'wrong'], array_keys(Returns::reasons($order)));
        self::assertSame(['exchange', 'credit'], array_keys(Returns::resolutions($order, 'size')), 'Fora do arrependimento, tamanho não dá dinheiro.');
        self::assertSame(['exchange', 'credit', 'refund'], array_keys(Returns::resolutions($order, 'defect')));
        self::assertSame(['defect', 'wrong'], array_keys(Returns::reasons($this->late($order, 31))));
        self::assertNotNull(Returns::blocked($this->late($order, 91)));
        $good = ['regret_days' => '15', 'defect_days' => '90', 'size_days' => '0', 'credit_days' => '365', 'size_freight' => 'customer'];
        $this->refuses('7 a 365', static fn() => ReturnRules::save(['regret_days' => '6'] + $good));
        ReturnRules::save($good);
        self::assertSame(['regret', 'defect', 'wrong'], array_keys(Returns::reasons($this->late($order, 15))));
        self::assertSame('customer', ReturnRules::sizeFreight());
        Store::set('returns.regret_days', '1');
        self::assertSame(7, ReturnRules::regretDays(), 'Nem um valor gravado por fora fica abaixo da lei.');
    }

    public function testExchangeReservesTheNewPieceAndMovesTheStock(): void
    {
        $small = $this->variant(3, '100.00', ['Tamanho' => 'P']);
        $product = (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $small]);
        $large = $this->variant(1, '100.00', ['Tamanho' => 'G'], $product);
        $dear = $this->variant(5, '140.00', ['Tamanho' => 'GG'], $product);
        $order = $this->bought([$small => 1]);
        $line = self::lines($order)[$small];
        $this->refuses('Escolha a nova opção', fn() => $this->ask($order, [$small => 1], 'exchange', 'size', ['swap' => [$line => $dear]]));
        $return = $this->ask($order, [$small => 1], 'exchange', 'size', ['swap' => [$line => $large]]);
        self::assertSame(['0.00', '0.00', 'store'], [$return->money, $return->shipping, $return->freight_by]);
        Returns::approve((int)$return->id, ['instructions' => 'Leve na loja'], self::WHO);
        self::assertSame([1, 1], $this->stock($large));
        $this->refuses('aprovada', static fn() => Returns::finish((int)$return->id, [], self::WHO));
        Returns::posted((int)$return->id, 'BR1');
        Returns::receive((int)$return->id, array_column(Returns::items((int)$return->id), 'quantity', 'id'), self::WHO);
        self::assertSame([3, 0], $this->stock($small), 'A devolvida voltou à venda.');
        Returns::finish((int)$return->id, ['sent_code' => 'BR2'], self::WHO);
        self::assertSame([0, 0], $this->stock($large));
        $done = Returns::find((int)$return->id);
        self::assertSame(['done', 'BR2'], [$done->status, $done->sent_code]);
        self::assertNull(Returns::refundBlock((int)$order->id), 'Troca concluída não impede um reembolso depois.');
        $this->refuses('concluída', static fn() => Returns::finish((int)$return->id, [], self::WHO));
    }

    public function testExchangeWithoutStockIsRefusedAndCanBecomeCredit(): void
    {
        $small = $this->variant(3, '100.00', ['Tamanho' => 'P']);
        $large = $this->variant(1, '100.00', ['Tamanho' => 'G'], (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $small]));
        $order = $this->bought([$small => 1]);
        $return = $this->ask($order, [$small => 1], 'exchange', 'size', ['swap' => [self::lines($order)[$small] => $large]]);
        $this->bought([$large => 1], 'paid');
        $this->refuses('sem estoque', static fn() => Returns::approve((int)$return->id, ['send_code' => 'A'], self::WHO));
        Returns::change((int)$return->id, 'credit', self::WHO);
        $return = Returns::find((int)$return->id);
        self::assertSame(['credit', 12000], [$return->resolution, Returns::total($return)], 'No prazo de arrependimento, o pedido inteiro volta com o frete.');
        self::assertSame([0, 0], $this->stock($large));
    }

    public function testCreditGoesToTheSameBalanceAndAGuestClaimsIt(): void
    {
        $variant = $this->variant(5);
        $order = $this->bought([$variant => 2]);
        $return = $this->ask($order, [$variant => 1], 'credit', 'defect');
        $this->arrive($return, false);
        self::assertSame([3, 0], $this->stock($variant), 'Peça com defeito não volta à venda.');
        Returns::finish((int)$return->id, ['adjustment' => '12,50', 'adjustment_note' => 'Postagem'], self::WHO);
        self::assertSame(11250, Credits::unclaimed((int)$order->id));
        $user = $this->user();
        Credits::claim((int)$order->id, $user);
        self::assertSame([11250, 0], [Credits::balance($user), Credits::unclaimed((int)$order->id)]);
        Credits::revoke((int)$order->id);
        self::assertSame(11250, Credits::balance($user), 'Cancelar o cashback não tira o vale.');
    }

    public function testFullRefundClosesTheOrderAndIsNeverPaidTwice(): void
    {
        $variant = $this->variant(5);
        $order = $this->bought([$variant => 1]);
        $return = $this->ask($order, [$variant => 1], 'refund', 'regret', ['pay_key' => 'ana@example.com']);
        self::assertSame('120.00', Money::decimal(Returns::total($return)));
        $this->refuses('não deixa recusar', static fn() => Returns::refuse((int)$return->id, 'Não queremos', self::WHO));
        $this->refuses('devolver duas vezes', static fn() => Payments::refund((int)$order->id, self::WHO));
        $this->arrive($return);
        $this->refuses('como o dinheiro', static fn() => Returns::finish((int)$return->id, [], self::WHO));
        $this->refuses('só pode somar', static fn() => Returns::finish((int)$return->id, ['paid_by' => 'pix', 'adjustment' => '-5', 'adjustment_note' => 'Uso'], self::WHO));
        Returns::finish((int)$return->id, ['paid_by' => 'pix'], self::WHO);
        $return = Returns::find((int)$return->id);
        self::assertSame(['done', null, 'refunded'], [$return->status, $return->pay_key, Orders::find((int)$order->id)->status]);
        self::assertSame([5, 0], $this->stock($variant), 'A peça voltou uma vez só.');
        self::assertNotNull(Returns::blocked(Orders::find((int)$order->id)));
    }

    public function testRefusedReturnGivesThePieceBackToTheCustomer(): void
    {
        $variant = $this->variant(5);
        $order = $this->late($this->bought([$variant => 1]), 20);
        $return = $this->ask($order, [$variant => 1], 'credit', 'size');
        $this->arrive($return);
        self::assertSame([5, 0], $this->stock($variant));
        $this->refuses('Escreva o motivo', static fn() => Returns::refuse((int)$return->id, '', self::WHO));
        Returns::refuse((int)$return->id, 'A peça veio usada.', self::WHO);
        self::assertSame([4, 0], $this->stock($variant));
        self::assertSame([self::lines($order)[$variant] => 1], Returns::left($order), 'A peça pode entrar em outro pedido.');
    }

    public function testWithdrawalBeforeShippingStopsTheDelivery(): void
    {
        $variant = $this->variant(5);
        $order = $this->bought([$variant => 2], 'paid');
        $return = Returns::request($order, []);
        self::assertSame(['1', 'regret', 'refund', 22000], [(string)$return->unsent, $return->reason, $return->resolution, Returns::total($return)]);
        $this->refuses('desist', static fn() => Orders::transition((int)$order->id, 'shipped', self::WHO));
        $this->refuses('já está com a loja', static fn() => Returns::request($order, []));
        Returns::finish((int)$return->id, ['paid_by' => 'pix'], self::WHO);
        self::assertSame('refunded', Orders::find((int)$order->id)->status);
        self::assertSame([5, 0], $this->stock($variant));
        $other = $this->bought([$variant => 1], 'paid');
        $open = Returns::request($other, []);
        Orders::transition((int)$other->id, 'refunded');
        self::assertSame('done', Returns::find((int)$open->id)->status, 'O reembolso do pedido fecha a desistência.');
    }

    public function testWholesaleAndMarketplaceFollowTheirOwnRules(): void
    {
        $order = $this->bought([$this->variant(5) => 1], 'delivered', null, null, ['wholesale' => 1]);
        self::assertSame(['size', 'defect', 'wrong'], array_keys(Returns::reasons($order)));
        self::assertArrayNotHasKey('credit', Returns::resolutions($order, 'defect'));
        Db::update('shop_orders', (int)$order->id, ['channel' => 'mercadolivre']);
        self::assertStringContainsString('outro site', (string)Returns::blocked(Orders::find((int)$order->id)));
    }

    public function testPhotosAreRebuiltAndOnlyPicturesEnter(): void
    {
        $variant = $this->variant(5);
        $order = $this->bought([$variant => 1]);
        $canvas = imagecreatetruecolor(2400, 1200);
        ob_start();
        imagepng($canvas);
        $png = (string)ob_get_clean();
        $this->refuses('não abriu', fn() => $this->ask($order, [$variant => 1], 'refund', 'defect', [], ['<?php echo 1;']));
        $this->refuses('até 4 fotos', fn() => $this->ask($order, [$variant => 1], 'refund', 'defect', [], array_fill(0, 5, $png)));
        $return = $this->ask($order, [$variant => 1], 'refund', 'defect', [], [$png]);
        $size = getimagesizefromstring((string)Db::value('SELECT content FROM shop_return_photos WHERE return_id=:r', ['r' => $return->id]));
        self::assertSame([1600, 800, IMAGETYPE_JPEG], [$size[0], $size[1], $size[2]]);
        self::assertFalse(Returns::sendPhoto((int)$return->id + 1, Returns::photos((int)$return->id)[0]));
    }

    public function testEachStepWritesToTheCustomer(): void
    {
        $variant = $this->variant(5);
        $order = $this->bought([$variant => 1]);
        Db::run('DELETE FROM mail_queue');
        $return = $this->ask($order, [$variant => 1]);
        Returns::approve((int)$return->id, ['send_code' => 'AB123', 'send_until' => date('Y-m-d', time() + 86400 * 9)], self::WHO);
        Returns::posted((int)$return->id, '');
        Returns::receive((int)$return->id, [], self::WHO);
        Returns::finish((int)$return->id, ['paid_by' => 'pix'], self::WHO);
        $mails = Db::all('SELECT * FROM mail_queue ORDER BY id');
        self::assertCount(5, $mails, 'Um aviso por etapa, sem repetir o do pedido.');
        $body = json_encode($mails[1], JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('AB123', $body);
        self::assertStringContainsString($return->number, $body);
    }
}
