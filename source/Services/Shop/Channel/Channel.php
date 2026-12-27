<?php

declare(strict_types=1);

namespace Source\Services\Shop\Channel;

interface Channel
{
    public function connected(): bool;

    /** @return array{external_id:string,permalink:?string} */
    public function publish(object $listing, object $product, object $variant): array;

    public function sync(object $listing, int $available, int $priceCents): void;

    /** Pedido do canal no formato da loja, ou null quando ainda não está pago. */
    public function order(string $externalId): ?array;
}
