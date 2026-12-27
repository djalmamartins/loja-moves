<?php

declare(strict_types=1);

namespace Source\Services\Shop\Shipping;

interface Carrier
{
    /**
     * @param list<object> $items itens do carrinho, com peso (g) e medidas (cm) por unidade
     * @return list<Quote>
     */
    public function quote(string $zipcode, string $state, array $items): array;
}
