<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Condições de pagamento mostradas ao lado do preço. Só aparecem quando a loja aceita aquele meio. */
final class Pricing
{
    public const MAX_PIX_PERCENT = 50;

    /** Com $products, só vale se a loja aceita Pix nesse valor. */
    public static function pixPercent(?int $products = null): float
    {
        $percent = self::percent(Store::setting('payment.pix.discount'));
        if ($percent <= 0) {
            return 0.0;
        }
        $accepts = array_filter(array_keys(Payments::options($products)), self::isPix(...));
        return $accepts ? min((float)self::MAX_PIX_PERCENT, $percent) : 0.0;
    }

    public static function isPix(string $option): bool
    {
        return str_ends_with($option, ':pix');
    }

    /** Desconto do Pix sobre os produtos, já sem os outros descontos. O frete não entra. $open é a parte que recebe, quando não é tudo. */
    public static function pixDiscount(int $products, ?int $open = null): int
    {
        return Money::percent($open ?? $products, (string)self::pixPercent($products));
    }

    /** @return array{count:int,value:int}|null maior parcelamento sem juros para este valor */
    public static function installments(int $cents): ?array
    {
        if (!Store::enabled('payment.mercadopago.enabled') && !Store::enabled('payment.asaas.enabled')) {
            return null;
        }
        $limit = min((int)Store::setting('payment.installments_free', '0'), max(1, (int)Store::setting('payment.installments', '12')));
        $minimum = max(1, Money::parse(Store::setting('payment.installment_min')) ?? 500);
        $count = min($limit, intdiv($cents, $minimum));
        return $count >= 2 ? ['count' => $count, 'value' => intdiv($cents, $count)] : null;
    }

    /**
     * @param int ...$products produtos deste preço, para quando a loja tira o Pix de quem está fora das promoções
     * @return array{pix:string,installments:string} textos prontos; vazios quando a condição não existe
     */
    public static function labels(int $cents, int ...$products): array
    {
        $discount = Exclusions::pix(...$products) ? self::pixDiscount($cents) : 0;
        $plan = self::installments($cents);
        return [
            'pix' => $discount ? Money::format($cents - $discount) . ' no Pix' : '',
            'installments' => $plan ? "até {$plan['count']}x de " . Money::format($plan['value']) . ' sem juros' : '',
        ];
    }

    public static function percent(?string $typed): float
    {
        return max(0.0, (Money::parse($typed) ?? 0) / 100);
    }
}
