<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Shop\Shipping\Carrier;
use Source\Services\Shop\Shipping\MelhorEnvio;
use Source\Services\Shop\Shipping\Quote;
use Source\Services\Shop\Shipping\TableCarrier;
use Source\Support\AppLogger;

/** Reúne as opções de entrega ligadas na loja. O preço é sempre recalculado no servidor. */
final class Freight
{
    /** Primeira faixa de CEP de cada UF, na ordem crescente. Cada faixa termina onde a próxima começa. */
    private const STATES = [
        1000 => 'SP', 20000 => 'RJ', 29000 => 'ES', 30000 => 'MG', 40000 => 'BA', 49000 => 'SE', 50000 => 'PE', 57000 => 'AL', 58000 => 'PB', 59000 => 'RN',
        60000 => 'CE', 64000 => 'PI', 65000 => 'MA', 66000 => 'PA', 68900 => 'AP', 69000 => 'AM', 69300 => 'RR', 69400 => 'AM', 69900 => 'AC', 70000 => 'DF',
        72800 => 'GO', 73000 => 'DF', 73700 => 'GO', 76800 => 'RO', 77000 => 'TO', 78000 => 'MT', 79000 => 'MS', 80000 => 'PR', 88000 => 'SC', 90000 => 'RS',
    ];

    public static function zipcode(?string $typed): string
    {
        $zipcode = preg_replace('/\D/', '', (string)$typed);
        if (strlen($zipcode) !== 8 || self::state($zipcode) === null) {
            throw new ShopException('Informe um CEP válido, com 8 números.');
        }
        return $zipcode;
    }

    public static function state(string $zipcode): ?string
    {
        $prefix = (int)substr($zipcode, 0, 5);
        $found = null;
        foreach (self::STATES as $start => $state) {
            if ($prefix < $start) {
                break;
            }
            $found = $state;
        }
        return $found;
    }

    /** @return list<Quote> da mais barata para a mais cara */
    public static function quotes(string $zipcode, object $summary): array
    {
        $state = (string)self::state($zipcode);
        // O brinde vai na mesma caixa, então pesa na cotação.
        $parcel = [...$summary->items, ...$summary->gifts];
        $quotes = [];
        $delivers = PurchaseRules::delivers($state);
        if ($delivers && Store::enabled('shipping.melhorenvio.enabled')) {
            $quotes = self::attempt(new MelhorEnvio(), $zipcode, $state, $parcel);
        }
        // Com a transportadora fora do ar, a tabela própria mantém a loja vendendo.
        if ($delivers && (Store::enabled('shipping.table.enabled') || (!$quotes && Store::enabled('shipping.melhorenvio.enabled')))) {
            array_push($quotes, ...(new TableCarrier())->quote($zipcode, $state, $parcel));
        }
        usort($quotes, static fn(Quote $a, Quote $b): int => [$a->price, $a->days] <=> [$b->price, $b->days]);

        $freeOver = self::freeOver();
        $free = ($freeOver && $summary->reached >= $freeOver) || ($summary->coupon->type ?? null) === 'free_shipping';
        if ($free && $quotes) {
            $quotes[0] = $quotes[0]->withPrice(0);
        }
        if (Store::enabled('shipping.pickup.enabled')) {
            $quotes[] = new Quote('retirada', 'loja', (string)Store::setting('shipping.pickup.label', 'Retirar na loja'), 0, 1, true);
        }
        return $quotes;
    }

    /** Valor em produtos que dá frete grátis na entrega mais barata. Zero quando a loja não oferece. */
    public static function freeOver(): int
    {
        return max(0, Money::parse(Store::setting('shipping.free_over')) ?? 0);
    }

    /** @return list<array> a meta do frete grátis, no formato de Goals */
    public static function goals(int $reached): array
    {
        $minimum = self::freeOver();
        $delivers = Store::enabled('shipping.table.enabled') || Store::enabled('shipping.melhorenvio.enabled');
        return $minimum && $delivers ? [Goals::goal('freight', 'freight', 'frete grátis', $minimum, $reached)] : [];
    }

    public static function pick(string $id, string $zipcode, object $summary): Quote
    {
        foreach (self::quotes($zipcode, $summary) as $quote) {
            if ($quote->id() === $id) {
                return $quote;
            }
        }
        throw new ShopException('Escolha uma opção de entrega.');
    }

    /** @return list<Quote> */
    private static function attempt(Carrier $carrier, string $zipcode, string $state, array $items): array
    {
        try {
            return $carrier->quote($zipcode, $state, $items);
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'freight_quote_failed']);
            return [];
        }
    }
}
