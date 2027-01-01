<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Cashback: parte do que o cliente pagou volta como saldo para a próxima compra.
 *
 * Cada compra paga vira um crédito com prazo próprio. O uso sai primeiro do
 * crédito que vence antes, e cada uso fica ligado ao pedido para poder voltar.
 * O vale de uma devolução (ver Returns) e o vale-presente (ver Vouchers) são mais um crédito do mesmo saldo. A diferença é que vale é
 * dinheiro do cliente: paga também a entrega e conta para o cashback da compra.
 */
final class Credits
{
    /** Saldo dado pela loja. O resto é vale, dinheiro que o cliente já pagou. */
    private const GIVEN = "('cashback','" . Referrals::SOURCE . "')";
    private const OPEN = 'cancelled=0 AND available_at<=NOW() AND expires_at>NOW() AND amount>used';

    /** Porcentagem que as compras de agora devolvem. No atacado não há cashback. */
    public static function percent(): float
    {
        return Store::enabled('cashback.enabled') && !Wholesale::active() ? min(50.0, Pricing::percent(Store::setting('cashback.percent'))) : 0.0;
    }

    public static function earning(int $products): int
    {
        return Money::percent($products, (string)self::percent());
    }

    public static function balance(?int $userId): int
    {
        return $userId ? Money::cents(Db::value('SELECT COALESCE(SUM(amount-used),0) FROM shop_credits WHERE user_id=:u AND ' . self::OPEN, ['u' => $userId])) : 0;
    }

    /** A parte do saldo que é vale. @param list<int> $except créditos já contados, como os digitados no carrinho */
    public static function vouchers(?int $userId, array $except = []): int
    {
        return $userId ? Money::cents(Db::value("SELECT COALESCE(SUM(amount-used),0) FROM shop_credits WHERE user_id=:u AND source NOT IN " . self::GIVEN . ' AND ' . self::OPEN . self::without($except), ['u' => $userId])) : 0;
    }

    /** @param list<int> $ids */
    private static function without(array $ids): string
    {
        return $ids ? ' AND id NOT IN (' . implode(',', array_map('intval', $ids)) . ')' : '';
    }

    /** @return list<object> créditos do cliente que ainda valem ou vão valer */
    public static function of(int $userId): array
    {
        return Db::all('SELECT c.*, o.number, c.available_at>NOW() waiting FROM shop_credits c JOIN shop_orders o ON o.id=c.order_id WHERE c.user_id=:u AND c.cancelled=0 AND c.expires_at>NOW() AND c.amount>c.used ORDER BY c.expires_at', ['u' => $userId]);
    }

    /**
     * Tira do saldo o que o pedido usou. Chamado dentro da transação do pedido.
     *
     * @param ?bool $vouchers true só de vales, false só de cashback, null dos dois
     * @param list<int> $typed vales digitados no carrinho: saem primeiro, mesmo sem conta
     * @param bool $account usa também o saldo guardado na conta
     * @return int o que faltou, em centavos
     */
    public static function spend(?int $userId, int $orderId, int $cents, ?bool $vouchers = null, array $typed = [], bool $account = true): int
    {
        $mine = 'user_id=' . ($account ? (int)$userId : 0) . ($vouchers === null ? '' : ' AND source ' . ($vouchers ? 'NOT ' : '') . 'IN ' . self::GIVEN);
        $codes = $typed ? 'id IN (' . implode(',', array_map('intval', $typed)) . ') AND (user_id IS NULL OR user_id=' . (int)$userId . ')' : '0';
        // Trava todos numa ordem só, para dois pedidos não esperarem um pelo outro. Depois gasta: códigos primeiro, e o que vence antes.
        $credits = Db::all("SELECT id, amount, used, expires_at, {$codes} typed FROM shop_credits WHERE (({$mine}) OR ({$codes})) AND " . self::OPEN . ' ORDER BY id FOR UPDATE');
        usort($credits, static fn(object $a, object $b): int => [$b->typed, $a->expires_at, $a->id] <=> [$a->typed, $b->expires_at, $b->id]);
        foreach ($credits as $credit) {
            $part = min($cents, Money::cents($credit->amount) - Money::cents($credit->used));
            if ($part <= 0) {
                break;
            }
            Db::run('UPDATE shop_credits SET used=used+:v WHERE id=:id', ['v' => Money::decimal($part), 'id' => $credit->id]);
            Db::insert('shop_credit_uses', ['credit_id' => $credit->id, 'order_id' => $orderId, 'amount' => Money::decimal($part)]);
            $cents -= $part;
        }
        return $cents;
    }

    /** Devolve ao saldo o que o pedido usou. */
    public static function giveBack(int $orderId): void
    {
        foreach (Db::all('SELECT * FROM shop_credit_uses WHERE order_id=:o AND amount>0 ORDER BY credit_id FOR UPDATE', ['o' => $orderId]) as $use) {
            self::restore($use, Money::cents($use->amount));
        }
    }

    /** Um crédito vencido no meio do caminho ganha mais sete dias, e o vale, que foi comprado, mais trinta. */
    private static function restore(object $use, int $cents): void
    {
        Db::run("UPDATE shop_credits SET used=GREATEST(used-:v,0), expires_at=GREATEST(expires_at, DATE_ADD(NOW(), INTERVAL IF(source IN " . self::GIVEN . ",7,30) DAY)) WHERE id=:id", ['v' => Money::decimal($cents), 'id' => $use->credit_id]);
        Db::run('UPDATE shop_credit_uses SET amount=amount-:v, returned=returned+:v WHERE id=:id', ['v' => Money::decimal($cents), 'id' => $use->id]);
    }

    /** O pagamento chegou depois do cancelamento: o pedido usa de novo os mesmos créditos e, se faltar, o resto do saldo. @return int o que faltou */
    public static function spendAgain(object $order): int
    {
        $userId = (int)$order->user_id ?: null;
        $vouchers = Money::cents($order->voucher_products) + Money::cents($order->voucher_shipping);
        $cashback = Money::cents($order->credit_used) - Money::cents($order->voucher_products);
        $before = array_map('intval', array_column(Db::all("SELECT DISTINCT u.credit_id FROM shop_credit_uses u JOIN shop_credits c ON c.id=u.credit_id WHERE u.order_id=:o AND c.source NOT IN " . self::GIVEN, ['o' => $order->id]), 'credit_id'));
        return ($cashback ? self::spend($userId, (int)$order->id, $cashback, false) : 0) + ($vouchers ? self::spend($userId, (int)$order->id, $vouchers, true, $before) : 0);
    }

    /** O que sobrou de um vale digitado fica guardado na conta de quem usou. @param list<int> $ids */
    public static function keep(array $ids, int $userId): void
    {
        if ($ids) {
            Db::run('UPDATE shop_credits SET user_id=:u WHERE user_id IS NULL AND id IN (' . implode(',', array_map('intval', $ids)) . ')', ['u' => $userId]);
        }
    }

    /** Quanto um pedido devolve, sem a parte dos produtos fora das promoções. */
    public static function promised(object $order, int $products): int
    {
        return Money::percent((int)round(max(0, $products) * (float)$order->cashback_share), (string)$order->cashback_percent);
    }

    /** O pedido foi pago: o cashback prometido na compra vira crédito. */
    public static function grant(object $order): void
    {
        $amount = self::promised($order, Money::cents($order->subtotal) - Money::cents($order->discount) + Money::cents($order->voucher_products));
        if ($amount <= 0) {
            return;
        }
        $wait = self::days('cashback.wait_days', 7, 0);
        Db::run(
            'INSERT INTO shop_credits (user_id, order_id, amount, available_at, expires_at) VALUES (:u, :o, :a, DATE_ADD(NOW(), INTERVAL :w DAY), DATE_ADD(NOW(), INTERVAL :e DAY))
             ON DUPLICATE KEY UPDATE cancelled=0, amount=VALUES(amount), available_at=VALUES(available_at), expires_at=VALUES(expires_at)',
            ['u' => self::owner($order), 'o' => $order->id, 'a' => Money::decimal($amount), 'w' => $wait, 'e' => $wait + self::days('cashback.valid_days', 60, 1)]
        );
    }

    public static function revoke(int $orderId): void
    {
        Db::run("UPDATE shop_credits SET cancelled=1 WHERE order_id=:o AND source='cashback'", ['o' => $orderId]);
    }

    /** Parte do pedido voltou: o cashback dela deixa de valer. O que já foi gasto não é cobrado de volta. */
    public static function trim(int $orderId, int $cents): void
    {
        Db::run("UPDATE shop_credits SET amount=GREATEST(used, amount-:v) WHERE order_id=:o AND source='cashback'", ['v' => Money::decimal($cents), 'o' => $orderId]);
    }

    /** Devolve ao saldo só uma parte do que o pedido usou, começando pelo crédito usado por último. */
    public static function giveBackPart(int $orderId, int $cents): void
    {
        foreach (Db::all('SELECT * FROM shop_credit_uses WHERE order_id=:o AND amount>0 ORDER BY id DESC FOR UPDATE', ['o' => $orderId]) as $use) {
            $part = min($cents, Money::cents($use->amount));
            if ($part <= 0) {
                break;
            }
            self::restore($use, $part);
            $cents -= $part;
        }
    }

    /** Vale de uma devolução. Entra no mesmo saldo do cashback e já pode ser usado. */
    public static function issue(object $order, string $source, int $cents, int $days): void
    {
        if ($cents <= 0) {
            return;
        }
        self::give(self::owner($order), (int)$order->id, $source, $cents, $days);
    }

    /** Crédito que já pode ser usado. $userId vazio espera a conta de quem comprou. */
    public static function give(?int $userId, int $orderId, string $source, int $cents, int $days): void
    {
        Db::insert('shop_credits', [
            'user_id' => $userId, 'order_id' => $orderId, 'source' => $source, 'amount' => Money::decimal($cents), 'available_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d H:i:s', time() + $days * 86400),
        ]);
    }

    /** De onde veio o crédito, para o cliente. Na indicação, o pedido é de outra pessoa e não aparece. */
    public static function label(object $credit): string
    {
        return match ($credit->source) {
            'cashback' => "Cashback do pedido {$credit->number}",
            Referrals::SOURCE => 'Indicação de amigo',
            Vouchers::SOURCE => 'Vale-presente',
            default => "Vale da devolução {$credit->source}",
        };
    }

    /** Vale que ainda não está em nenhuma conta, porque a compra foi feita sem entrar. */
    public static function unclaimed(int $orderId): int
    {
        return Money::cents(Db::value("SELECT COALESCE(SUM(amount-used),0) FROM shop_credits WHERE order_id=:o AND source NOT IN ('cashback','presente') AND user_id IS NULL AND cancelled=0 AND expires_at>NOW()", ['o' => $orderId]));
    }

    /** Quem comprou sem entrar recebe na conta que tem o mesmo e-mail e o mesmo documento. */
    private static function owner(object $order): ?int
    {
        return (int)($order->user_id ?? Db::value('SELECT id FROM users WHERE email=:e AND document=:d', ['e' => $order->customer_email, 'd' => $order->customer_document])) ?: null;
    }

    /** O pedido entrou em uma conta criada depois da compra. O vale-presente fica de fora: é de quem tem o código. */
    public static function claim(int $orderId, int $userId): void
    {
        Db::run('UPDATE shop_credits SET user_id=:u WHERE order_id=:o AND user_id IS NULL AND source<>\'presente\'', ['u' => $userId, 'o' => $orderId]);
    }

    public static function days(string $setting, int $default, int $minimum): int
    {
        return max($minimum, min(730, (int)Store::setting($setting, (string)$default)));
    }
}
