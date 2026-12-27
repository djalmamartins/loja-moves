<?php

declare(strict_types=1);

namespace Source\Services\Shop\Payment;

interface Gateway
{
    /** @return array<string,array{label:string,hint:string}> métodos que o cliente pode escolher */
    public function methods(): array;

    public function create(object $order, array $items, string $method, string $idempotencyKey): PaymentResult;

    /** Consulta a cobrança no provedor. Null quando o provedor não tem consulta (Pix direto na chave). */
    public function fetch(string $externalId): ?PaymentResult;

    /** Devolve o valor total. False quando o reembolso precisa ser feito fora da loja. */
    public function refund(object $payment, string $idempotencyKey): bool;
}
