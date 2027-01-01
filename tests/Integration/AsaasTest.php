<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payment\AsaasGateway;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** O Asaas daqui é simulado a partir da documentação: nenhum destes testes prova uma conta real. */
final class AsaasTest extends ShopTestCase
{
    /** @var array<string,array> cobranças por id */
    private array $charges = [];
    private int $customers = 0;
    private string $lose = '';

    protected function setUp(): void
    {
        parent::setUp();
        Store::set('payment.asaas.enabled', '1');
        Store::set('payment.installments_free', '3');
        Store::set('payment.installment_min', '10,00');
        Secrets::put('asaas', ['api_key' => '$aact_hmlg_teste', 'webhook_token' => 'senha-do-aviso']);
        $this->answer($this->asaas(...));
    }

    private function asaas(string $method, string $url, ?array $body): array
    {
        self::assertStringStartsWith('https://api-sandbox.asaas.com/v3/', $url);
        $headers = end($this->requests)['headers'];
        self::assertSame(['$aact_hmlg_teste', 'Moveshop'], [$headers['access_token'], $headers['User-Agent']]);
        $path = substr((string)parse_url($url, PHP_URL_PATH), 3);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $id = explode('/', $path)[2] ?? '';
        $answer = match (true) {
            $path === '/customers' && $method === 'GET' => [200, ['data' => $this->customers ? [['id' => 'cus_1']] : []]],
            $path === '/customers' => [200, ['id' => 'cus_' . ++$this->customers]],
            $path === '/payments' && $method === 'GET' => [200, ['data' => array_values(array_filter($this->charges, static fn(array $c): bool => ($c['externalReference'] ?? '') === ($query['externalReference'] ?? null) || ($c['checkoutSession'] ?? '') === ($query['checkoutSession'] ?? null)))]],
            $path === '/payments' => [200, $this->charge($body)],
            $path === '/checkouts' => [200, ['id' => 'c0ffee00-1111', 'link' => 'https://sandbox.asaas.com/checkoutSession/show/c0ffee00-1111']],
            str_ends_with($path, '/pixQrCode') => [200, ['payload' => '00020126PIX']],
            str_ends_with($path, '/refund') => [200, $this->refunded($path)],
            $method === 'DELETE' => [200, $this->charges[$id] = ['deleted' => true] + $this->charges[$id]],
            isset($this->charges[$id]) => [200, $this->charges[$id]],
            default => self::fail("Chamada inesperada: {$method} {$path}"),
        };
        if ($this->lose === "{$method} {$path}") {
            $this->lose = '';
            throw new \RuntimeException('Sem resposta');
        }
        return $answer;
    }

    private function charge(array $body): array
    {
        $id = 'pay_' . (100 + count($this->charges));
        return $this->charges[$id] = $body + ['id' => $id, 'status' => 'PENDING', 'invoiceUrl' => "https://sandbox.asaas.com/i/{$id}", 'deleted' => false];
    }

    private function refunded(string $path): array
    {
        foreach ($this->charges as $id => $charge) {
            if (str_contains($path, $id) || (isset($charge['installment']) && str_contains($path, $charge['installment']))) {
                $this->charges[$id]['status'] = 'REFUNDED';
            }
        }
        return [];
    }

    private function posts(string $path): int
    {
        return count(array_filter($this->requests, static fn(array $r): bool => $r['method'] === 'POST' && str_ends_with($r['url'], $path)));
    }

    private function notify(array $body): void
    {
        $id = AsaasGateway::subject($body);
        self::assertNotNull($id);
        Jobs::push('payment.refresh', ['provider' => 'asaas', 'external_id' => $id], "payment.refresh:{$id}");
        Jobs::work();
    }

    public function testPixIsCreatedOnceAndConfirmedByTheNotice(): void
    {
        Store::set('payment.pix.enabled', '1');
        Store::set('payment.pix.key', 'loja@example.com');
        self::assertSame(['asaas:pix', 'asaas:card', 'asaas:boleto'], array_slice(array_keys(Payments::options()), 0, 3));
        self::assertArrayNotHasKey('pix:pix', Payments::options());
        $order = $this->order($this->variant());
        $payment = Payments::start($order, 'asaas:pix');
        self::assertSame('00020126PIX', $payment->pix_code);
        self::assertSame($payment->id, Payments::start($order, 'asaas:pix')->id);
        self::assertSame(1, $this->posts('/payments'));

        // O aviso só diz para conferir: sem confirmação no Asaas, nada muda.
        $this->notify(['event' => 'PAYMENT_RECEIVED', 'payment' => $this->charges['pay_100']]);
        self::assertSame('pending', Orders::find((int)$order->id)->status);
        $this->charges['pay_100']['status'] = 'RECEIVED';
        $this->notify(['event' => 'PAYMENT_RECEIVED', 'payment' => $this->charges['pay_100']]);
        self::assertSame('paid', Orders::find((int)$order->id)->status);
    }

    public function testLostAnswerDoesNotChargeTwice(): void
    {
        $order = $this->order($this->variant());
        $this->lose = 'POST /payments';
        try {
            Payments::start($order, 'asaas:pix');
            self::fail('A falha deveria aparecer.');
        } catch (ShopException) {
        }
        self::assertSame('pay_100', Payments::start($order, 'asaas:pix')->external_id);
        self::assertCount(1, $this->charges);
    }

    public function testBoletoWaitsForTheBank(): void
    {
        $order = $this->order($this->variant());
        $payment = Payments::start($order, 'asaas:boleto');
        self::assertSame('https://sandbox.asaas.com/i/pay_100', $payment->redirect_url);
        self::assertSame(date('Y-m-d', strtotime($order->expires_at)), $this->charges['pay_100']['dueDate']);
        self::assertGreaterThan(strtotime($order->expires_at) + 3 * 86400, strtotime(Orders::find((int)$order->id)->expires_at));
        // Sem aviso nenhum, a consulta de tempos em tempos confirma.
        $this->charges['pay_100']['status'] = 'CONFIRMED';
        Db::run('UPDATE shop_payments SET updated_at=DATE_SUB(NOW(), INTERVAL 1 HOUR)');
        Payments::tidy();
        self::assertSame('paid', Orders::find((int)$order->id)->status);
        self::assertFalse(Payments::refund((int)$order->id, 1));
        self::assertSame(0, $this->posts('/refund'));
    }

    public function testCardInstallmentsCountAsOnePurchase(): void
    {
        $order = $this->order($this->variant());
        $payment = Payments::start($order, 'asaas:card');
        self::assertStringContainsString('checkoutSession', $payment->redirect_url);
        $sent = end($this->requests)['body'];
        self::assertSame(['maxInstallmentCount' => 3], $sent['installment']);
        self::assertSame(120.0, (float)$sent['items'][0]['value']);
        foreach ([1, 2, 3] as $n) {
            $this->charges["pay_{$n}"] = ['id' => "pay_{$n}", 'status' => 'CONFIRMED', 'value' => 40.0, 'installment' => 'ins_9', 'checkoutSession' => 'c0ffee00-1111', 'externalReference' => null];
        }
        $this->notify(['event' => 'PAYMENT_CONFIRMED', 'payment' => $this->charges['pay_2']]);
        self::assertSame('paid', Orders::find((int)$order->id)->status);
        self::assertTrue(Payments::refund((int)$order->id, 1));
        self::assertStringEndsWith('/installments/ins_9/refund', end($this->requests)['url']);
        self::assertSame('refunded', Orders::find((int)$order->id)->status);
    }

    public function testExpiredCardPageIsReplaced(): void
    {
        $order = $this->order($this->variant());
        $first = Payments::start($order, 'asaas:card');
        Db::run('UPDATE shop_payments SET created_at=DATE_SUB(NOW(), INTERVAL 25 HOUR), external_id=\'antiga\'');
        self::assertNotSame($first->id, Payments::start($order, 'asaas:card')->id);
    }

    public function testChargeOfACancelledOrderIsRemoved(): void
    {
        $order = $this->order($this->variant());
        Payments::start($order, 'asaas:pix');
        Orders::transition((int)$order->id, 'cancelled');
        Db::run('UPDATE shop_payments SET updated_at=DATE_SUB(NOW(), INTERVAL 1 HOUR)');
        Payments::tidy();
        self::assertTrue($this->charges['pay_100']['deleted']);
        self::assertSame('cancelled', Db::value('SELECT status FROM shop_payments'));
    }

    public function testNoticesOfOthersAreIgnored(): void
    {
        self::assertNull(AsaasGateway::subject(['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'externalReference' => 'mensalidade 12']]));
        self::assertSame('c0ffee', AsaasGateway::subject(['event' => 'CHECKOUT_PAID', 'checkout' => ['id' => 'c0ffee']]));
        self::assertTrue(AsaasGateway::validToken('senha-do-aviso'));
        self::assertFalse(AsaasGateway::validToken(''));
        Secrets::put('asaas', []);
        self::assertFalse(AsaasGateway::validToken(''));
    }

    public function testNoticeAddressIsRegisteredWithItsOwnPassword(): void
    {
        $this->answer(static fn(string $method): array => [200, $method === 'GET' ? ['data' => [['id' => 'wh_1', 'url' => 'https://loja.test/webhooks/asaas']]] : []]);
        (new AsaasGateway())->listen('dona@example.com');
        $request = end($this->requests);
        self::assertSame(['PUT', 'https://api-sandbox.asaas.com/v3/webhooks/wh_1'], [$request['method'], $request['url']]);
        self::assertNotSame('senha-do-aviso', $request['body']['authToken']);
        self::assertTrue(AsaasGateway::validToken($request['body']['authToken']));
        self::assertTrue(Secrets::get('asaas')['listening']);
    }
}
