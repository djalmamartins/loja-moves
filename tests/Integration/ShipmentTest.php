<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Http;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\Shipments;
use Source\Services\Shop\Shipping\MelhorEnvio;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** O Melhor Envio é simulado, com o formato de resposta que o plugin oficial deles para WooCommerce lê. */
final class ShipmentTest extends ShopTestCase
{
    private const KEY = '31261211222333000181550010000001231000001239';

    /** @var array<string,array{0:int,1:array}> respostas trocadas por um teste */
    private array $replies = [];

    protected function setUp(): void
    {
        parent::setUp();
        Store::set('store.document', '11222333000181');
        Store::set('store.state_register', '0623079040081');
        Store::set('shipping.origin_zipcode', '30130010');
        Secrets::put('melhorenvio', ['token' => 't']);
        $this->replies = [];
        $this->answer(function (string $method, string $url): array {
            $path = substr((string)parse_url($url, PHP_URL_PATH), strlen('/api/v2/me'));
            return $this->replies["{$method} {$path}"] ?? match ("{$method} {$path}") {
                'POST /shipment/calculate' => [200, ['id' => 3, 'name' => '.Package', 'price' => '18.40', 'company' => ['id' => 2, 'name' => 'Jadlog'], 'packages' => [['weight' => '0.60', 'dimensions' => ['height' => 8, 'width' => 20, 'length' => 25]]]]],
                'POST /cart' => [201, ['id' => 'uuid-1', 'protocol' => 'ORD-1', 'price' => 18.4, 'status' => 'pending']],
                'GET /cart/uuid-1' => [200, ['id' => 'uuid-1', 'price' => 18.4]],
                'POST /shipment/checkout' => [200, ['purchase' => ['id' => 'p', 'status' => 'paid', 'orders' => [['id' => 'uuid-1']]]]],
                'POST /shipment/generate' => [200, ['uuid-1' => ['status' => true, 'message' => 'Envio gerado com sucesso']]],
                'POST /shipment/print' => [200, ['url' => 'https://melhorenvio.com.br/imprimir/abc']],
                'POST /shipment/cancel' => [200, ['uuid-1' => ['canceled' => true]]],
                'GET /orders/uuid-1' => [200, ['id' => 'uuid-1', 'status' => 'released', 'tracking' => 'JD123', 'self_tracking' => 'ME1']],
                'DELETE /cart/uuid-1' => [204, []],
            };
        });
    }

    private function paidOrder(): int
    {
        $order = $this->order($this->variant(5, '100.00'), 2);
        Orders::transition((int)$order->id, 'paid');
        Db::update('shop_orders', (int)$order->id, ['shipping_provider' => 'melhorenvio', 'shipping_service' => '3', 'shipping_label' => 'Jadlog .Package']);
        return (int)$order->id;
    }

    private function shipment(): object
    {
        return Db::one('SELECT * FROM shop_shipments ORDER BY id DESC LIMIT 1');
    }

    private function calls(string $end): array
    {
        return array_values(array_filter($this->requests, static fn(array $r): bool => str_ends_with($r['url'], $end)));
    }

    private function refused(callable $work, string $message): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
            return;
        }
        self::fail("Deveria recusar: {$message}");
    }

    public function testPreparingCostsNothingAndUsesTheQuotedPackage(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, '', 1);
        $body = $this->calls('/me/cart')[0]['body'];
        self::assertSame(3, $body['service']);
        self::assertEquals([['height' => 8, 'width' => 20, 'length' => 25, 'weight' => 0.6]], $body['volumes']);
        self::assertSame('11222333000181', $body['from']['company_document']);
        self::assertSame('52998224725', $body['to']['document']);
        self::assertTrue($body['options']['non_commercial']);
        self::assertArrayNotHasKey('invoice', $body['options']);
        self::assertArrayNotHasKey('state_register', $body['from']);
        self::assertArrayNotHasKey('agency', $body);
        self::assertSame(['cart', '18.40'], [$this->shipment()->status, $this->shipment()->price]);
        self::assertSame([], $this->calls('/shipment/checkout'));
        $this->refused(static fn() => Shipments::prepare($id, '', 1), 'já tem uma etiqueta');
    }

    public function testCompanyNumberWithLettersGoesWhole(): void
    {
        Store::set('store.document', '12.ABC.345/01DE-35');
        $id = $this->paidOrder();
        Db::update('shop_orders', $id, ['customer_document' => '12ABC34501DE35']);
        Shipments::prepare($id, '', 1);
        $body = $this->calls('/me/cart')[0]['body'];
        self::assertSame(['12ABC34501DE35', '12ABC34501DE35'], [$body['from']['company_document'], $body['to']['company_document']]);
    }

    public function testInvoiceKeyMakesTheShipmentCommercial(): void
    {
        $id = $this->paidOrder();
        $this->refused(static fn() => Shipments::prepare($id, substr(self::KEY, 0, 43) . '0', 1), '44 números');
        self::assertSame([], $this->requests);
        Shipments::prepare($id, chunk_split(self::KEY, 4, ' '), 1);
        $body = $this->calls('/me/cart')[0]['body'];
        self::assertSame(['key' => self::KEY], $body['options']['invoice']);
        self::assertFalse($body['options']['non_commercial']);
        self::assertSame('0623079040081', $body['from']['state_register']);
    }

    public function testBuysOnceGeneratesAndPrints(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, null, 1);
        Shipments::buy($id, 1840, 1);
        self::assertSame(['generated', 'JD123'], [$this->shipment()->status, $this->shipment()->tracking_code]);
        self::assertSame('paid', Orders::find($id)->status);
        $this->refused(static fn() => Shipments::buy($id, 1840, 1), 'Não há etiqueta aguardando compra');
        self::assertCount(1, $this->calls('/shipment/checkout'));
        self::assertSame('https://melhorenvio.com.br/imprimir/abc', Shipments::printUrl($id));
        self::assertSame('private', $this->calls('/shipment/print')[0]['body']['mode']);
        $this->replies['POST /shipment/print'] = [200, ['url' => 'https://melhorenvio.com.br.exemplo.com/x']];
        $this->refused(static fn() => Shipments::printUrl($id), 'link de impressão');
    }

    public function testChangedPriceIsNeverBought(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, null, 1);
        $this->replies['GET /cart/uuid-1'] = [200, ['id' => 'uuid-1', 'price' => 25]];
        $this->refused(static fn() => Shipments::buy($id, 1840, 1), 'R$ 25,00');
        self::assertSame([], $this->calls('/shipment/checkout'));
        self::assertSame(['cart', '25.00'], [$this->shipment()->status, $this->shipment()->price]);
    }

    public function testRefusedPurchaseCanBeTriedAgain(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, null, 1);
        $this->replies['POST /shipment/checkout'] = [422, ['message' => 'Saldo insuficiente']];
        $this->refused(static fn() => Shipments::buy($id, 1840, 1), 'Saldo insuficiente');
        self::assertSame('cart', $this->shipment()->status);
    }

    public function testLostAnswerIsResolvedWithoutBuyingAgain(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, null, 1);
        $this->replies['POST /shipment/checkout'] = [504, []];
        $this->refused(static fn() => Shipments::buy($id, 1840, 1), 'Não compre outra etiqueta');
        self::assertSame('buying', $this->shipment()->status);
        $this->refused(static fn() => Shipments::buy($id, 1840, 1), 'Não há etiqueta aguardando compra');
        $this->refused(static fn() => Shipments::cancel($id, 1), 'não pode ser cancelada');
        self::assertSame(1, Shipments::poll());
        self::assertSame('paid', $this->shipment()->status);
        self::assertCount(1, $this->calls('/shipment/checkout'));
        Shipments::printUrl($id);
        self::assertSame('generated', $this->shipment()->status);
    }

    public function testPurchaseThatNeverHappenedGoesBackToTheCart(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, null, 1);
        $this->replies['POST /shipment/checkout'] = [504, []];
        $this->refused(static fn() => Shipments::buy($id, 1840, 1), 'sem confirmação');
        $this->replies['GET /orders/uuid-1'] = [404, []];
        Shipments::refresh($id);
        self::assertSame('buying', $this->shipment()->status);
        Db::run('UPDATE shop_shipments SET bought_at=DATE_SUB(NOW(), INTERVAL 5 MINUTE)');
        Shipments::refresh($id);
        self::assertSame('cart', $this->shipment()->status);
    }

    public function testPostingAndDeliveryMoveTheOrderOnce(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, null, 1);
        Shipments::buy($id, 1840, 1);
        $mails = (int)Db::value('SELECT COUNT(*) FROM mail_queue');
        $this->replies['GET /orders/uuid-1'] = [200, ['status' => 'posted', 'tracking' => 'JD123']];
        self::assertSame(1, Shipments::poll());
        self::assertSame(0, Shipments::poll());
        $order = Orders::find($id);
        self::assertSame(['shipped', 'JD123', 'https://melhorrastreio.com.br/rastreio/JD123'], [$order->status, $order->tracking_code, $order->tracking_url]);
        Shipments::refresh($id);
        self::assertSame($mails + 1, (int)Db::value('SELECT COUNT(*) FROM mail_queue'));
        // Uma consulta atrasada não volta a etiqueta para trás.
        $this->replies['GET /orders/uuid-1'] = [200, ['status' => 'released']];
        Shipments::refresh($id);
        self::assertSame(['posted', 'JD123'], [$this->shipment()->status, $this->shipment()->tracking_code]);
        $this->replies['GET /orders/uuid-1'] = [200, ['status' => 'delivered', 'tracking' => 'JD123']];
        Shipments::refresh($id);
        self::assertSame(['delivered', 'delivered'], [$this->shipment()->status, Orders::find($id)->status]);
    }

    public function testCancelledLabelAllowsAnother(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, null, 1);
        Shipments::cancel($id, 1);
        self::assertSame([], $this->calls('/shipment/cancel'));
        $this->replies['POST /cart'] = [201, ['id' => 'uuid-2', 'protocol' => 'ORD-2', 'price' => 18.4]];
        Shipments::prepare($id, null, 1);
        self::assertSame(['uuid-2', 'cart'], [$this->shipment()->external_id, $this->shipment()->status]);
    }

    public function testRefundedOrderKeepsTheLabelCancellable(): void
    {
        $id = $this->paidOrder();
        Shipments::prepare($id, null, 1);
        Shipments::buy($id, 1840, 1);
        Orders::transition($id, 'refunded');
        $this->replies['POST /shipment/cancel'] = [200, ['uuid-1' => ['canceled' => false, 'message' => 'Já postada']]];
        $this->refused(static fn() => Shipments::cancel($id, 1), 'Já postada');
        self::assertSame('generated', $this->shipment()->status);
        unset($this->replies['POST /shipment/cancel']);
        Shipments::cancel($id, 1);
        self::assertSame('cancelled', $this->shipment()->status);
        $this->refused(static fn() => Shipments::prepare($id, null, 1), 'pedido pago');
    }

    public function testSandboxLabelDoesNotBlockTheRealOne(): void
    {
        $id = $this->paidOrder();
        Store::set('shipping.melhorenvio.sandbox', '1');
        Shipments::prepare($id, null, 1);
        self::assertStringStartsWith('https://sandbox.', $this->requests[0]['url']);
        Store::set('shipping.melhorenvio.sandbox', '0');
        self::assertNull(Shipments::current(Orders::find($id)));
    }

    public function testServiceThatNeedsAnAgencyIsRefusedBeforeAnyCall(): void
    {
        $id = $this->paidOrder();
        Db::update('shop_orders', $id, ['shipping_service' => '27', 'shipping_label' => 'Jadlog .Package Centralizado']);
        $this->refused(static fn() => Shipments::prepare($id, null, 1), 'agência');
        self::assertSame([], $this->requests);
    }

    public function testServiceListComesFromTheCarrier(): void
    {
        self::assertSame('Jadlog .Package', MelhorEnvio::services()[3]);
        $this->replies['GET /shipment/services'] = [200, [['id' => 3, 'name' => '.Package', 'company' => ['name' => 'Jadlog']], ['id' => 90, 'name' => 'Novo', 'company' => ['name' => 'Outra']]]];
        (new MelhorEnvio())->refreshServices();
        self::assertSame([3 => 'Jadlog .Package', 90 => 'Outra Novo'], MelhorEnvio::services());
    }

    public function testManyLabelsOpenInOneLink(): void
    {
        $first = $this->paidOrder();
        Shipments::prepare($first, null, 1);
        Shipments::buy($first, 1840, 1);
        $second = $this->paidOrder();
        $orders = [Orders::find($first), Orders::find($second)];
        $this->refused(static fn() => Shipments::printMany($orders), $orders[1]->number);
        self::assertSame([], $this->calls('/shipment/print'));
        Db::insert('shop_shipments', ['order_id' => $second, 'provider' => 'melhorenvio', 'external_id' => 'uuid-2', 'service' => '3', 'label' => 'Jadlog', 'status' => 'paid', 'price' => '18.40']);
        self::assertSame('https://melhorenvio.com.br/imprimir/abc', Shipments::printMany($orders));
        self::assertSame(['uuid-1', 'uuid-2'], $this->calls('/shipment/print')[0]['body']['orders']);
        self::assertSame('generated', $this->shipment()->status);
    }

    public function testConnectionFailureIsReportedToTheShop(): void
    {
        $id = $this->paidOrder();
        Http::fake(static fn() => throw new \RuntimeException('Sem resposta de melhorenvio.com.br'));
        $this->refused(static fn() => Shipments::prepare($id, null, 1), 'Sem resposta');
        self::assertNull(Shipments::current(Orders::find($id)));
    }
}
