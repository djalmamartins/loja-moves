<?php

declare(strict_types=1);

namespace Source\Services\Shop;

final class Coupons
{
    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /** Confere se o cupom vale agora. Com $lock, trava a linha para o fechamento do pedido. */
    public static function check(string $code, int $subtotal, ?string $email, bool $lock = false, ?string $document = null): object
    {
        $coupon = Db::one(
            'SELECT *, (starts_at IS NOT NULL AND starts_at>NOW()) not_started, (ends_at IS NOT NULL AND ends_at<NOW()) ended FROM shop_coupons WHERE code=:c AND active=1' . ($lock ? ' FOR UPDATE' : ''),
            ['c' => self::normalize($code)]
        );
        if (!$coupon || $coupon->not_started || ($coupon->referrer_id !== null && !Referrals::terms($coupon))) {
            throw new ShopException('Cupom não encontrado.');
        }
        if ($coupon->ended || ($coupon->max_uses !== null && $coupon->used >= $coupon->max_uses)) {
            throw new ShopException('Este cupom não está mais disponível.');
        }
        if ($subtotal < Money::cents($coupon->min_subtotal)) {
            throw new ShopException('Este cupom vale para compras a partir de ' . Money::format(Money::cents($coupon->min_subtotal)) . '.');
        }
        if ($coupon->referrer_id !== null && $email === null) {
            Referrals::early($coupon); // no fechamento, quem confere é Referrals::start()
        }
        if ($email !== null && $coupon->max_per_customer !== null) {
            $used = (int)Db::value(
                "SELECT COUNT(*) FROM shop_orders WHERE coupon_code=:c AND customer_email=:e AND status NOT IN ('cancelled','refunded')",
                ['c' => $coupon->code, 'e' => $email]
            );
            if ($used >= $coupon->max_per_customer) {
                throw new ShopException('Você já usou este cupom.');
            }
        }
        if ($email !== null && $coupon->wheel_id !== null) {
            WheelSpin::claim($coupon, $email, $document);
        }
        return $coupon;
    }

    /** O brinde que o cupom promete está entre os desta compra. @param list<object> $gifts */
    public static function hasGift(object $coupon, array $gifts): bool
    {
        return (bool)array_filter($gifts, static fn(object $gift): bool => $gift->gift_id === null && (int)$gift->variant_id === (int)$coupon->gift_variant_id);
    }

    public static function discount(object $coupon, int $subtotal): int
    {
        return match ($coupon->type) {
            'percent' => min($subtotal, Money::percent($subtotal, $coupon->value)),
            'fixed' => min($subtotal, Money::cents($coupon->value)),
            default => 0,
        };
    }
}
