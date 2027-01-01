<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Cart;
use Source\Services\Shop\Customers;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\SaleLinks;
use Source\Services\Shop\Shipping\Quote;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

final class SaleLinkTest extends ShopTestCase
{
    private static int $seller;

    protected function setUp(): void
    {
        parent::setUp();
        self::$seller = Db::insert('users', ['first_name' => 'Bia', 'last_name' => 'Vendas', 'email' => 'bia@venda.test', 'document' => '80000000002', 'password' => 'x']);
    }

    protected function tearDown(): void
    {
        Db::run("DELETE FROM users WHERE email LIKE '%@venda.test'");
        parent::tearDown();
    }

    private static function form(array $items, array $more = []): array
    {
        return $more + ['form_key' => bin2hex(random_bytes(16)), 'items' => $items, 'mode' => 'link', 'origin' => 'whatsapp', 'delivery' => 'choose', 'hours' => '24', 'hold' => '1'];
    }

    private static function make(array $items, array $more = [], bool $free = true): object
    {
        return SaleLinks::create(self::form($items, $more), self::$seller, 'Bia Vendas', $free);
    }

    private static function buy(object $link, string $email = 'ana@example.com'): object
    {
        $cart = SaleLinks::cart($link);
        $quote = SaleLinks::quoteOf($link) ?? Freight::quotes('30130010', $cart->summary())[0];
        return Orders::place($cart, self::customer($email), $quote, $link->form_key, null, null, $cart->summary()->total, $link);
    }

    private static function fails(callable $work, string $message): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
            return;
        }
        self::fail("Devia ter recusado: {$message}");
    }

    public function testTheLinkHoldsThePiecesAndTurnsIntoOneOrder(): void
    {
        $variant = $this->variant(3);
        $link = self::make([$variant => 3], ['discount' => '10', 'discount_kind' => 'percent']);
        self::assertSame([3, 3], $this->stock($variant), 'As peças ficam presas.');
        $summary = SaleLinks::cart($link)->summary();
        self::assertTrue($summary->sellable, 'A reserva é de quem tem o link.');
        self::assertSame([30000, 3000, 27000], [$summary->subtotal, $summary->manual, $summary->total]);
        self::fails(fn() => $this->order($variant), 'sem estoque');

        $order = self::buy($link);
        self::assertSame([3, 3], $this->stock($variant), 'A reserva passa para o pedido, sem contar duas vezes.');
        self::assertSame(['conversa', 'whatsapp', '30.00', '290.00'], [$order->channel, $order->sale_origin, $order->manual_discount, $order->total]);
        self::assertSame(['Desconto combinado' => 3000], Orders::discounts($order));
        self::assertSame(['ordered', (int)$order->id], [SaleLinks::find((int)$link->id)->status, (int)SaleLinks::find((int)$link->id)->order_id]);
        self::assertSame((int)$order->id, (int)self::buy(SaleLinks::find((int)$link->id))->id, 'Enviar de novo chega ao mesmo pedido.');
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM mail_queue'));
        Orders::transition((int)$order->id, 'cancelled');
        self::assertSame([3, 0], $this->stock($variant));
    }

    public function testTheAgreedPriceNeverGoesUp(): void
    {
        $variant = $this->variant(5);
        $link = self::make([$variant => 2]);
        Db::update('shop_variants', $variant, ['price' => '150.00']);
        self::assertSame(20000, SaleLinks::cart($link)->summary()->total);
        Db::update('shop_variants', $variant, ['price' => '80.00']);
        self::assertSame(16000, SaleLinks::cart($link)->summary()->total, 'Se o preço cair, o cliente paga o menor.');
    }

    public function testUsesTheSamePromotionsAsTheStore(): void
    {
        [$top, $bottom] = [$this->variant(5, '100.00'), $this->variant(5, '60.00')];
        $kit = Db::insert('shop_bundles', ['name' => 'Conjunto', 'slug' => 'conjunto', 'percent' => 10]);
        foreach ([$top, $bottom] as $i => $variant) {
            Db::insert('shop_bundle_items', ['bundle_id' => $kit, 'product_id' => Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variant]), 'position' => $i]);
        }
        $cart = Cart::current();
        $cart->add($top, 1);
        $cart->add($bottom, 1);
        $link = self::make([$top => 1, $bottom => 1], ['discount' => '4,00', 'discount_kind' => 'fixed']);
        $order = self::buy($link);
        self::assertSame($cart->summary()->total - 400, Money::cents($order->subtotal) - Money::cents($order->discount));
        self::assertSame(['Conjunto' => 1600, 'Desconto combinado' => 400], Orders::discounts($order));
        $found = SaleLinks::search('Conjunto', 0);
        self::assertSame(['Conjunto', 2], [$found[0]['name'], count($found[0]['parts'])]);
    }

    public function testTheGiftCountsWhatIsLeftAfterTheAgreedDiscount(): void
    {
        [$variant, $gift] = [$this->variant(5), $this->variant(5, '20.00')];
        Db::insert('shop_gifts', ['variant_id' => $gift, 'minimum' => '90.00', 'active' => 1, 'max_orders' => 1]);
        self::assertSame([], SaleLinks::cart(self::make([$variant => 1], ['discount' => '15']))->summary()->gifts);
        $order = self::buy(self::make([$variant => 1], ['discount' => '5']));
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_order_items WHERE order_id=:o AND gift=1', ['o' => $order->id]));
        self::assertSame(['5', '1'], [(string)Db::value('SELECT stock FROM shop_variants WHERE id=:v', ['v' => $gift]), (string)Db::value('SELECT reserved FROM shop_variants WHERE id=:v', ['v' => $gift])]);
    }

    public function testErasingTheCustomerClosesTheLinkAndForgetsTheData(): void
    {
        $user = Db::insert('users', ['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => 'ana@venda.test', 'document' => '80000000003', 'password' => 'x', 'level' => 1]);
        $variant = $this->variant(5);
        $data = ['name' => 'Ana Souza', 'email' => 'ana@venda.test'];
        $sold = self::make([$variant => 1], $data);
        Db::run("UPDATE shop_orders SET status='delivered' WHERE id=:id", ['id' => self::buy($sold)->id]);
        $open = self::make([$variant => 2], $data);
        $other = self::make([$variant => 1], ['email' => 'outra@venda.test']);
        self::assertSame([5, 4], $this->stock($variant));
        Customers::erase($user);
        self::assertSame([5, 2], $this->stock($variant), 'As peças do link aberto voltam.');
        self::assertNull(SaleLinks::find((int)$open->id));
        self::assertSame('{}', SaleLinks::find((int)$sold->id)->customer_json);
        self::assertSame('open', SaleLinks::find((int)$other->id)->status);
    }

    public function testACompanyWithLettersInItsNumberCanBuy(): void
    {
        $link = self::make([$this->variant(5) => 1], ['name' => 'Ana Souza', 'document' => '12.abc.345/01de-35']);
        self::assertSame('12ABC34501DE35', SaleLinks::customerOf($link)['document']);
        self::assertSame('CNPJ final 35', SaleLinks::documentHint(SaleLinks::customerOf($link)['document']));
    }

    public function testCancelAndExpiryGiveThePiecesBackOnce(): void
    {
        $variant = $this->variant(5);
        $link = self::make([$variant => 2]);
        SaleLinks::cancel((int)$link->id, self::$seller);
        self::assertSame([5, 0], $this->stock($variant));
        self::fails(static fn() => SaleLinks::cancel((int)$link->id, self::$seller), 'já foi usado');
        self::fails(static fn() => self::buy($link), 'não vale mais');
        self::assertSame([5, 0], $this->stock($variant));

        $late = self::make([$variant => 2]);
        Db::run('UPDATE shop_sale_links SET expires_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id=:id', ['id' => $late->id]);
        self::fails(static fn() => self::buy($late), 'não vale mais');
        self::assertSame([5, 2], $this->stock($variant), 'A tentativa vencida não mexe na reserva.');
        self::assertSame([1, 0], [SaleLinks::expire(), SaleLinks::expire()]);
        self::assertSame([5, 0], $this->stock($variant));
    }

    public function testWithoutHoldingThePiecesStayOnSale(): void
    {
        $variant = $this->variant(1);
        $link = self::make([$variant => 1], ['hold' => '']);
        self::assertSame([1, 0], $this->stock($variant));
        $this->order($variant);
        self::assertFalse(SaleLinks::cart($link)->summary()->sellable);
        self::fails(static fn() => self::buy($link), 'estoque');
        self::assertSame('open', SaleLinks::find((int)$link->id)->status);
    }

    public function testTheDiscountLimitFollowsTheProfile(): void
    {
        $variant = $this->variant(5);
        Store::set('sales.max_discount', '15');
        self::fails(static fn() => self::make([$variant => 1], ['discount' => '15,01', 'discount_kind' => 'fixed'], false), 'limite de desconto é de 15%');
        self::fails(static fn() => self::make([$variant => 1], ['discount' => '20'], false), 'limite');
        self::fails(static fn() => self::make([$variant => 1], ['delivery' => 'agreed', 'agreed_price' => '0'], false), 'não pode combinar');
        self::fails(static fn() => self::make([$variant => 1], ['discount' => '101']), 'maior que o valor');
        self::assertSame([5, 0], $this->stock($variant));
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_carts'), 'Recusa não deixa sobra.');
        self::assertSame('15.00', self::make([$variant => 1], ['discount' => '15'], false)->manual_discount);
        self::assertSame('50.00', self::make([$variant => 1], ['discount' => '50'])->manual_discount);
        self::assertStringContainsString('limite', SaleLinks::preview(self::form([$variant => 1], ['discount' => '20']), false)['problem']);
    }

    public function testASaleAlreadyPaidIsRecordedWithWhoReceivedIt(): void
    {
        $variant = $this->variant(5);
        $data = ['mode' => 'paid', 'received' => 'cash', 'delivery' => 'handed', 'origin' => 'balcao'];
        $link = self::make([$variant => 2], $data);
        $order = Orders::find((int)$link->order_id);
        self::assertSame(['delivered', 'Cliente do balcão', '200.00'], [$order->status, $order->customer_name, $order->total]);
        self::assertSame([3, 0], $this->stock($variant));
        $payment = Db::one('SELECT * FROM shop_payments WHERE order_id=:o', ['o' => $order->id]);
        self::assertSame(['manual', 'cash', 'approved', '200.00'], [$payment->provider, $payment->method, $payment->status, $payment->amount]);
        self::assertStringContainsString('Bia Vendas', $payment->detail);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM mail_queue'));

        self::fails(static fn() => self::make([$variant => 1], ['delivery' => 'agreed', 'agreed_price' => '12'] + $data), 'o nome do cliente');
        self::fails(static fn() => self::make([$variant => 1], ['delivery' => 'choose'] + $data), 'escolha a entrega agora');
        self::fails(static fn() => self::make([$variant => 4], $data), 'só há 3');
        $sent = Orders::find((int)self::make([$variant => 1], ['delivery' => 'agreed', 'agreed_price' => '12', 'agreed_label' => 'Motoboy', 'name' => 'Ana Souza', 'email' => 'ana@example.com', 'phone' => '+55 31 98765-4321', 'zipcode' => '30130-010', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'Belo Horizonte'] + $data)->order_id);
        self::assertSame(['paid', 'Motoboy', '112.00', 'MG', '31987654321'], [$sent->status, $sent->shipping_label, $sent->total, $sent->ship_state, $sent->customer_phone]);
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM mail_queue'), 'Só o aviso de pagamento confirmado.');
    }

    public function testPixReceivedOutsideGetsThePixDiscount(): void
    {
        Store::set('payment.pix.enabled', '1');
        Store::set('payment.pix.key', 'loja@example.com');
        Store::set('payment.pix.discount', '5');
        $variant = $this->variant(5);
        $data = ['mode' => 'paid', 'received' => 'pix', 'delivery' => 'pickup'];
        self::assertSame('R$ 95,00', SaleLinks::preview(self::form([$variant => 1], $data), true)['total']);
        $order = Orders::find((int)self::make([$variant => 1], $data)->order_id);
        self::assertSame(['paid', '95.00', '5.00'], [$order->status, $order->total, $order->pix_discount]);
        self::assertSame('100.00', Orders::find((int)self::make([$variant => 1], ['received' => 'cash'] + $data)->order_id)->total);
    }

    public function testFreightChosenByTheTeamStaysAsAgreed(): void
    {
        $this->answer(static fn(): array => [500, []]);
        $variant = $this->variant(5);
        $quote = Freight::quotes('30130010', Cart::preview($variant))[0];
        $link = self::make([$variant => 1], ['delivery' => 'quoted', 'zipcode' => '30130-010', 'quote' => $quote->id()]);
        Db::run("UPDATE shop_shipping_rates SET price='90.00'");
        self::assertEquals(new Quote($quote->provider, $quote->service, $quote->label, 2000, $quote->days), SaleLinks::quoteOf($link));
        self::assertSame('120.00', self::buy($link)->total);
        self::fails(static fn() => self::make([$variant => 1], ['delivery' => 'quoted', 'zipcode' => '30130-010', 'quote' => 'nada:0']), 'opção de entrega');
    }

    public function testRepeatingTheFormDoesNotRepeatTheSale(): void
    {
        $variant = $this->variant(5);
        $form = self::form([$variant => 1], ['mode' => 'paid', 'received' => 'cash', 'delivery' => 'handed']);
        $first = SaleLinks::create($form, self::$seller, 'Bia', true);
        self::assertSame($first->id, SaleLinks::create($form, self::$seller, 'Bia', true)->id);
        self::assertSame([4, 0], $this->stock($variant));
    }

    public function testWholesalePriceComesFromTheCustomerAndNotFromWhoSells(): void
    {
        Store::set('wholesale.mode', 'only');
        Store::set('wholesale.percent', '30');
        $variant = $this->variant(5);
        self::fails(static fn() => self::make([$variant => 1]), 'só no atacado');
        $user = Db::insert('users', ['first_name' => 'Rê', 'last_name' => 'Venda', 'email' => 'revenda@venda.test', 'password' => 'x', 'document' => '11144477735', 'level' => 1, 'status' => 'confirmed']);
        Db::insert('shop_resellers', ['user_id' => $user, 'company' => 'Revenda', 'document' => '11222333000181', 'status' => 'approved']);
        self::assertSame('70.00', self::make([$variant => 1], ['account' => (string)$user])->products_total);
    }

    public function testThePreviewLeavesNothingBehindAndTheInviteCarriesTheLink(): void
    {
        $variant = $this->variant(2);
        $sum = SaleLinks::preview(self::form([$variant => 3]), true);
        self::assertSame('só há 2 livre(s)', $sum['lines'][0]['problem']);
        self::assertSame([0, 0], [(int)Db::value('SELECT COUNT(*) FROM shop_carts'), (int)Db::value('SELECT COUNT(*) FROM shop_cart_items')]);
        self::assertSame(['empty' => true], SaleLinks::preview(self::form(['x' => 'y', 999999 => 1]), true));
        $link = self::make([$variant => 1], ['name' => 'Ana Souza', 'phone' => '31987654321']);
        self::assertStringContainsString(SaleLinks::url($link), SaleLinks::invite($link));
        self::assertStringStartsWith('https://wa.me/5531987654321?text=Oi%2C%20Ana', SaleLinks::whatsapp($link));
        SaleLinks::opened($link, 'WhatsApp/2.24');
        self::assertNull(SaleLinks::find((int)$link->id)->opened_at);
        SaleLinks::opened($link, 'Mozilla/5.0 (iPhone)');
        self::assertNotNull(SaleLinks::find((int)$link->id)->opened_at);
    }
}
