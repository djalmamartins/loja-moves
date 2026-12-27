<?php

declare(strict_types=1);

namespace Source\Services\Shop\Shipping;

final class CarrierException extends \RuntimeException
{
    /** @param bool $uncertain sem resposta clara: o pedido pode ter sido executado do outro lado */
    public function __construct(string $message, public readonly bool $uncertain = false, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}
