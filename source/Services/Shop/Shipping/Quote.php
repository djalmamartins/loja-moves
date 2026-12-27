<?php

declare(strict_types=1);

namespace Source\Services\Shop\Shipping;

final class Quote
{
    public function __construct(
        public readonly string $provider,
        public readonly string $service,
        public readonly string $label,
        public readonly int $price,
        public readonly int $days,
        public readonly bool $pickup = false,
    ) {
    }

    public function id(): string
    {
        return "{$this->provider}:{$this->service}";
    }

    public function withPrice(int $price): self
    {
        return new self($this->provider, $this->service, $this->label, $price, $this->days, $this->pickup);
    }

    public function deadline(): string
    {
        if ($this->pickup) {
            return $this->days <= 1 ? 'Pronto em 1 dia útil' : "Pronto em {$this->days} dias úteis";
        }
        return $this->days <= 1 ? 'Até 1 dia útil' : "Até {$this->days} dias úteis";
    }
}
