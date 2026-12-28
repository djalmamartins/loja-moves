<?php

declare(strict_types=1);

namespace Source\Services\Shop\Payment;

use Source\Services\Shop\Db;
use Source\Services\Shop\Money;

/** Pagamento de mentira para demonstração e testes. Payments não o oferece em produção. */
final class DemoGateway implements Gateway
{
    public function methods(): array
    {
        return [
            'demo' => ['label' => 'Pagamento de demonstração', 'hint' => 'Simula a aprovação. Não cobra nada.'],
            'pix' => ['label' => 'Pix de demonstração', 'hint' => 'Simula um Pix, com o desconto da loja. Não cobra nada.'],
        ];
    }

    public function create(object $order, array $items, string $method, string $idempotencyKey): PaymentResult
    {
        return new PaymentResult('pending', 'demo-' . $idempotencyKey, Money::cents($order->total));
    }

    public function fetch(string $externalId): ?PaymentResult
    {
        $payment = Db::one("SELECT * FROM shop_payments WHERE provider='demo' AND external_id=:e", ['e' => $externalId]);
        return $payment ? new PaymentResult($payment->status, $externalId, Money::cents($payment->amount)) : null;
    }

    public function refund(object $payment, string $idempotencyKey): bool
    {
        return true;
    }
}
