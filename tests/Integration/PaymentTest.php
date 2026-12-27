<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payment\MercadoPagoGateway;
use Source\Services\Shop\Payment\PaymentResult;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

final class PaymentTest extends ShopTestCase
{
    private function remote(string $status, string $total, ?string $paid = null): array
    {
        return ['id' => 'ORD01ABC', 'status' => $status, 'total_amount' => $total, 'total_paid_amount' => $paid, 'transactions' => ['payments' => [['payment_method' => ['qr_code' => '000201PIX']]]]];
    }

    public function testPixIsCreatedOnceAndConfirmedByTheWorker(): void
    {
        $this->mercadoPago();
        $variant = $this->variant(5);
        $order = $this->order($variant);
        $status = 'action_required';
        $this->answer(function () use (&$status, $order): array {
            return [200, $this->remote($status, $order->total, $status === 'processed' ? $order->total : null)];
        });
        $payment = Payments::start($order, 'mercadopago:pix');
        self::assertSame('000201PIX', $payment->pix_code);
        Payments::start($order, 'mercadopago:pix');
        self::assertCount(1, $this->requests);
        self::assertSame($payment->idempotency_key, $this->requests[0]['headers']['X-Idempotency-Key']);
        self::assertSame('120.00', $this->requests[0]['body']['total_amount']);

        $status = 'processed';
        Jobs::push('payment.refresh', ['provider' => 'mercadopago', 'external_id' => 'ORD01ABC'], 'a');
        Jobs::push('payment.refresh', ['provider' => 'mercadopago', 'external_id' => 'ORD01ABC'], 'b');
        self::assertSame(2, Jobs::work()['done']);
        self::assertSame('paid', Orders::find((int)$order->id)->status);
        self::assertSame([4, 0], $this->stock($variant));
    }

    public function testProviderFailureKeepsTheOrder(): void
    {
        $this->mercadoPago();
        $order = $this->order($this->variant());
        $this->answer(static fn(): array => [500, ['message' => 'fora do ar']]);
        try {
            Payments::start($order, 'mercadopago:pix');
            self::fail();
        } catch (ShopException) {
            self::assertSame('pending', Orders::find((int)$order->id)->status);
        }
        $this->answer(fn(): array => [200, $this->remote('action_required', $order->total)]);
        Payments::start($order, 'mercadopago:pix');
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_payments'));
        self::assertSame($this->requests[0]['headers']['X-Idempotency-Key'], $this->requests[1]['headers']['X-Idempotency-Key']);
    }

    public function testUnderpaymentDoesNotReleaseTheOrder(): void
    {
        $this->mercadoPago();
        $order = $this->order($this->variant());
        $this->answer(fn(): array => [200, $this->remote('action_required', $order->total)]);
        $payment = Payments::start($order, 'mercadopago:pix');
        Payments::apply((int)$payment->id, new PaymentResult('approved', 'ORD01ABC', 100));
        self::assertSame('pending', Orders::find((int)$order->id)->status);
        self::assertSame(1, (int)Db::value("SELECT COUNT(*) FROM shop_order_events WHERE type='attention'"));
    }

    public function testLatePaymentReopensOnlyWithStock(): void
    {
        Store::set('payment.demo.enabled', '1');
        $variant = $this->variant(1);
        $order = $this->order($variant);
        $payment = Payments::start($order, 'demo:demo');
        Orders::transition((int)$order->id, 'cancelled');
        $approved = new PaymentResult('approved', $payment->external_id, Money::cents($order->total));
        Payments::apply((int)$payment->id, $approved);
        self::assertSame('paid', Orders::find((int)$order->id)->status);
        self::assertSame([0, 0], $this->stock($variant));

        $other = $this->variant(1);
        $late = $this->order($other);
        $latePayment = Payments::start($late, 'demo:demo');
        Orders::transition((int)$late->id, 'cancelled');
        $this->order($other);
        Payments::apply((int)$latePayment->id, $approved);
        self::assertSame('cancelled', Orders::find((int)$late->id)->status);
        self::assertSame([1, 1], $this->stock($other));
        self::assertSame(1, (int)Db::value("SELECT COUNT(*) FROM shop_order_events WHERE type='attention'"));
    }

    public function testRefundCallsTheProviderAndRestocks(): void
    {
        $this->mercadoPago();
        $variant = $this->variant(5);
        $order = $this->order($variant);
        $this->answer(fn(string $method, string $url): array => [200, $this->remote(str_ends_with($url, '/refund') ? 'refunded' : 'processed', $order->total, $order->total)]);
        Payments::start($order, 'mercadopago:pix');
        self::assertTrue(Payments::refund((int)$order->id, 1));
        self::assertStringEndsWith('/v1/orders/ORD01ABC/refund', end($this->requests)['url']);
        self::assertSame('refunded', Orders::find((int)$order->id)->status);
        self::assertSame([5, 0], $this->stock($variant));
    }

    public function testManualPixConfirmation(): void
    {
        Store::set('payment.pix.enabled', '1');
        Store::set('payment.pix.key', 'loja@example.com');
        $order = $this->order($this->variant());
        self::assertStringContainsString('5406120.00', Payments::start($order, 'pix:pix')->pix_code);
        Payments::confirmManually((int)$order->id, 1);
        self::assertSame('paid', Orders::find((int)$order->id)->status);
    }

    public function testWebhookSignature(): void
    {
        $this->mercadoPago();
        $time = (string)time();
        $sign = static fn(string $ts, string $secret = 'segredo'): string => "ts={$ts},v1=" . hash_hmac('sha256', "id:ord01abc;request-id:req-1;ts:{$ts};", $secret);
        self::assertTrue(MercadoPagoGateway::validSignature($sign($time), 'req-1', 'ORD01ABC'));
        self::assertFalse(MercadoPagoGateway::validSignature($sign($time), 'req-1', 'OUTRO'));
        self::assertFalse(MercadoPagoGateway::validSignature($sign($time, 'errado'), 'req-1', 'ORD01ABC'));
        self::assertFalse(MercadoPagoGateway::validSignature($sign((string)(time() - 3600)), 'req-1', 'ORD01ABC'));
        self::assertFalse(MercadoPagoGateway::validSignature('', '', ''));
    }

    public function testCredentialsAreEncryptedAtRest(): void
    {
        $this->mercadoPago();
        self::assertStringNotContainsString('TEST-token', (string)Db::value('SELECT payload FROM shop_credentials'));
        self::assertSame('TEST-token', Secrets::get('mercadopago')['access_token']);
    }
}
