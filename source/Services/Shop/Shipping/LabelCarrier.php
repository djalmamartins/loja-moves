<?php

declare(strict_types=1);

namespace Source\Services\Shop\Shipping;

/** Transportadora que também vende a etiqueta. Só buy() gasta dinheiro. Falhas saem como CarrierException. */
interface LabelCarrier extends Carrier
{
    public function sandbox(): bool;

    /**
     * Reserva o envio, sem custo.
     *
     * @param list<object> $items itens do pedido
     * @return object{id:string,protocol:string,price:int}
     */
    public function prepare(object $order, array $items, ?string $invoiceKey): object;

    /** Preço atual do envio reservado, em centavos. */
    public function price(string $id): int;

    public function discard(string $id): void;

    public function buy(string $id): void;

    public function generate(string $id): void;

    /** Link de impressão de uma ou mais etiquetas já geradas. */
    public function printUrl(string ...$ids): string;

    public function cancel(string $id): void;

    /** @return object{status:?string,tracking:string,url:string} status de shop_shipments; null quando desconhecido */
    public function state(string $id): object;
}
