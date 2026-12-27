<?php

declare(strict_types=1);

namespace Source\Services\Shop\Payment;

/** Situação de uma cobrança, traduzida do vocabulário de cada provedor. */
final class PaymentResult
{
    /** @param 'pending'|'approved'|'rejected'|'cancelled'|'refunded'|'expired' $status */
    public function __construct(
        public readonly string $status,
        public readonly ?string $externalId = null,
        public readonly ?int $amount = null,
        public readonly ?string $pixCode = null,
        public readonly ?string $redirectUrl = null,
        public readonly ?string $detail = null,
        public readonly ?string $reference = null,
    ) {
    }
}
