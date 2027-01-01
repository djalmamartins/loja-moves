<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Lembrete para quem deixou e-mail no fechamento e não terminou a compra. Um por pessoa a cada sete dias. */
final class CartReminders
{
    private const PAUSE_DAYS = 7;

    public static function enabled(): bool
    {
        return Store::enabled('cart.reminder.enabled');
    }

    public static function send(int $limit = 50): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $sent = 0;
        $pause = self::PAUSE_DAYS;
        $carts = Db::all(
            "SELECT c.id, c.email FROM shop_carts c WHERE c.email IS NOT NULL
             AND c.updated_at BETWEEN DATE_SUB(NOW(), INTERVAL {$pause} DAY) AND DATE_SUB(NOW(), INTERVAL :hours HOUR)
             AND NOT EXISTS (SELECT 1 FROM shop_carts o WHERE o.email=c.email AND o.reminded_at>DATE_SUB(NOW(), INTERVAL {$pause} DAY))
             AND NOT EXISTS (SELECT 1 FROM shop_orders o WHERE o.customer_email=c.email AND o.created_at>=DATE_SUB(NOW(), INTERVAL {$pause} DAY))
             AND NOT EXISTS (SELECT 1 FROM shop_whatsapp_notices n WHERE n.cart_id=c.id AND n.simulated=0 AND n.status IN ('queued','sending','sent','delivered','read') AND n.created_at>DATE_SUB(NOW(), INTERVAL {$pause} DAY))
             ORDER BY c.updated_at LIMIT " . $limit,
            ['hours' => self::hours()]
        );
        $done = [];
        foreach ($carts as $cart) {
            if (isset($done[$cart->email]) || StoreMailer::optedOut($cart->email)) {
                continue;
            }
            $items = self::items((int)$cart->id);
            if (!$items) {
                continue;
            }
            $token = bin2hex(random_bytes(32));
            $won = Db::run('UPDATE shop_carts SET reminded_at=NOW(), recover_hash=:h, updated_at=updated_at WHERE id=:id AND (reminded_at IS NULL OR reminded_at<DATE_SUB(NOW(), INTERVAL ' . $pause . ' DAY))', ['h' => hash('sha256', $token), 'id' => $cart->id])->rowCount();
            if (!$won) {
                continue;
            }
            $done[$cart->email] = true;
            $coupon = self::coupon();
            $texts = MailTexts::get('reminder');
            $sent += (int)StoreMailer::send($cart->email, '', $texts['subject'], [
                'title' => $texts['title'], 'text' => $texts['text'] . ($coupon ? " Use o cupom {$coupon} para fechar com desconto." : ''),
                'button' => 'Voltar ao carrinho', 'link' => url("/carrinho/retomar/{$token}"), 'items' => $items, 'optout' => true,
            ]);
        }
        return $sent;
    }

    public static function hours(): int
    {
        return max(1, min(72, (int)Store::setting('cart.reminder.hours', '4')));
    }

    public static function findByToken(string $token): ?int
    {
        $id = preg_match('/^[a-f0-9]{64}$/', $token) ? Db::value('SELECT id FROM shop_carts WHERE recover_hash=:h', ['h' => hash('sha256', $token)]) : null;
        return $id ? (int)$id : null;
    }

    /** Um cupom vencido ou apagado não é prometido no e-mail. */
    private static function coupon(): ?string
    {
        $code = trim((string)Store::setting('cart.reminder.coupon'));
        if ($code === '') {
            return null;
        }
        try {
            return Coupons::check($code, PHP_INT_MAX, null)->code;
        } catch (ShopException) {
            return null;
        }
    }

    /** @return list<object> só o que ainda dá para comprar */
    private static function items(int $cartId): array
    {
        $rows = Db::all(
            "SELECT p.name, v.options_json, i.quantity FROM shop_cart_items i JOIN shop_variants v ON v.id=i.variant_id AND v.active=1 AND v.stock>v.reserved
             JOIN shop_products p ON p.id=v.product_id AND p.status IN ('active','set') WHERE i.cart_id=:c ORDER BY i.added_at",
            ['c' => $cartId]
        );
        return array_map(static fn(object $r): object => (object)['name' => "{$r->quantity}x {$r->name}", 'detail' => Catalog::optionsLabel($r->options_json)], $rows);
    }
}
