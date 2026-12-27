<?php

declare(strict_types=1);

namespace Source\Services\Shop\Shipping;

use Source\Services\Shop\Db;
use Source\Services\Shop\Money;

/** Tabela própria do lojista, por UF e peso. Funciona sem conta em nenhuma transportadora. */
final class TableCarrier implements Carrier
{
    /** Divisor de cubagem usual das transportadoras: cm³ por kg. */
    private const CUBIC_DIVISOR = 6000;

    public function quote(string $zipcode, string $state, array $items): array
    {
        $grams = 0;
        $cubicGrams = 0.0;
        foreach ($items as $item) {
            $grams += (int)$item->weight_g * (int)$item->quantity;
            $cubicGrams += $item->length_cm * $item->width_cm * $item->height_cm / self::CUBIC_DIVISOR * 1000 * (int)$item->quantity;
        }
        $grams = (int)max($grams, ceil($cubicGrams));
        $quotes = [];
        foreach (Db::all('SELECT * FROM shop_shipping_rates WHERE active=1 AND max_weight_g>=:g ORDER BY position, price', ['g' => $grams]) as $rate) {
            $states = array_filter(array_map('trim', explode(',', strtoupper((string)$rate->states))));
            if ($states && !in_array($state, $states, true)) {
                continue;
            }
            $extraKg = max(0, (int)ceil($grams / 1000) - 1);
            $quotes[] = new Quote('tabela', (string)$rate->id, $rate->name, Money::cents($rate->price) + $extraKg * Money::cents($rate->price_per_kg), (int)$rate->days);
        }
        return $quotes;
    }
}
