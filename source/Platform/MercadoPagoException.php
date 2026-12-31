<?php

declare(strict_types=1);

namespace Source\Platform;

/** Resposta de erro do Mercado Pago. O código é o HTTP. */
final class MercadoPagoException extends \RuntimeException
{
    public function refused(): bool
    {
        return $this->code < 500 && !in_array($this->code, [401, 403, 408, 429], true);
    }
}
