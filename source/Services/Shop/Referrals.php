<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Models\Auth;

/**
 * Indique e ganhe: cada cliente tem um link, quem chega por ele tem desconto na primeira compra e quem indicou ganha crédito.
 *
 * Nada aqui é uma carteira nova. O link é um cupom com dono, então obedece às mesmas regras de todo cupom (um por compra,
 * produtos fora das promoções, metas), e o crédito é mais um crédito do saldo que já existe (ver Credits).
 */
final class Referrals
{
    public const ON = 'referral.enabled';
    public const SOURCE = 'indicacao';
    private const COOKIE = 'indicacao';
    private const COOKIE_DAYS = 30;
    private const LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    /** Loja que não marca a entrega: o pedido conta como recebido depois destes dias do pagamento. */
    public const ASSUME_DAYS = 30;
    private const REMOVE = ' Volte ao carrinho e remova o cupom para continuar.';
    /** Pedidos que são compra de verdade. */
    private const BOUGHT = "status IN ('paid','processing','shipped','delivered')";

    public static function active(): bool
    {
        return Store::enabled(self::ON) && !Layouts::quotes();
    }

    /** @return object{friend_type:string,friend:int,minimum:int,reward_type:string,reward:int,days:int,buyers:bool} valores em centavos; porcentagem também vem vezes cem */
    public static function rules(): object
    {
        $type = static fn(string $name): string => Store::setting($name) === 'fixed' ? 'fixed' : 'percent';
        $cents = static fn(string $name, string $default): int => Money::cents(Store::setting($name) ?: $default);
        return (object)[
            'friend_type' => $type('referral.friend_type'), 'friend' => $cents('referral.friend_value', '10'), 'minimum' => $cents('referral.min_total', '0'),
            'reward_type' => $type('referral.reward_type'), 'reward' => $cents('referral.reward_value', '10'),
            'days' => Credits::days('referral.valid_days', 90, 1), 'buyers' => Store::setting('referral.buyers_only', '1') === '1',
        ];
    }

    public static function label(string $type, int $value): string
    {
        return $type === 'fixed' ? Money::format($value) : Promotions::percentLabel(Money::decimal($value));
    }

    /** Este cliente já pode indicar? Comprar um vale-presente não conta como compra, aqui nem na primeira compra de quem chega. */
    public static function may(int $userId): bool
    {
        return self::active() && !Wholesale::active() && (!self::rules()->buyers || Db::value('SELECT 1 FROM shop_orders WHERE user_id=:u AND voucher=0 AND ' . self::BOUGHT . ' LIMIT 1', ['u' => $userId]));
    }

    /** O código do cliente, criado na primeira vez. */
    public static function code(object $customer): string
    {
        for ($try = 0; $try < 6; $try++) {
            if ($code = Db::value('SELECT code FROM shop_coupons WHERE referrer_id=:u', ['u' => $customer->id])) {
                return $code;
            }
            $name = substr(preg_replace('/[^A-Z]/', '', strtoupper((string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$customer->first_name))), 0, 10) ?: 'AMIGO';
            $code = $name . '-';
            for ($i = 0; $i < 5; $i++) {
                $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
            // Dois acessos juntos, ou um código repetido: o banco recusa e a próxima volta lê o que ficou.
            Db::run("INSERT IGNORE INTO shop_coupons (code, type, referrer_id) VALUES (:c, 'percent', :u)", ['c' => $code, 'u' => $customer->id]);
        }
        throw new ShopException('Não foi possível criar o link agora. Tente de novo.');
    }

    public static function link(string $code): string
    {
        return url('/indique/' . strtolower($code));
    }

    /** Dono de um código que vale agora. */
    public static function owner(string $code): ?object
    {
        return self::active() ? Db::one('SELECT u.id, u.first_name, c.code FROM shop_coupons c JOIN users u ON u.id=c.referrer_id WHERE c.code=:c AND c.active=1', ['c' => Coupons::normalize($code)]) : null;
    }

    /** Guarda no navegador quem indicou, para o carrinho aplicar o desconto. */
    public static function remember(string $code): void
    {
        $_COOKIE[self::COOKIE] = $code;
        unset($_SESSION['referral_off']);
        if (!headers_sent()) {
            setcookie(self::COOKIE, $code, ['expires' => time() + self::COOKIE_DAYS * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => str_starts_with(url(), 'https://')]);
        }
    }

    /** Indicação guardada neste navegador. */
    public static function waiting(): ?object
    {
        $code = $_COOKIE[self::COOKIE] ?? '';
        return is_string($code) && $code !== '' && strlen($code) <= 40 ? self::owner($code) : null;
    }

    /** Quem chegou pelo link não precisa digitar nada. Não troca um cupom que a pessoa já escolheu nem volta depois de retirado. */
    public static function apply(Cart $cart): void
    {
        if ($cart->couponCode() !== null || !empty($_SESSION['referral_off']) || !$cart->count() || !($owner = self::waiting())) {
            return;
        }
        try {
            $cart->applyCoupon($owner->code);
        } catch (ShopException) {
            // Ainda não chegou ao mínimo, ou não é a primeira compra: o carrinho segue sem o desconto.
        }
    }

    /** Valor e mínimo do cupom saem dos ajustes de agora, e não da linha dele. False quando o programa está desligado. */
    public static function terms(object $coupon): bool
    {
        if (!self::active()) {
            return false;
        }
        $rules = self::rules();
        [$coupon->type, $coupon->value, $coupon->min_subtotal] = [$rules->friend_type, Money::decimal($rules->friend), Money::decimal($rules->minimum)];
        return true;
    }

    /** No carrinho, com a conta aberta, já dá para dizer que não vale. Sem conta, quem confere é o fechamento. */
    public static function early(object $coupon): void
    {
        if ($user = Auth::user()) {
            self::first($coupon, ['customer_email' => $user->email, 'customer_document' => $user->document, 'customer_phone' => $user->phone_cell], (int)$user->id);
        }
    }

    /**
     * O pedido nasceu com o cupom de alguém: confere quem compra e registra a indicação. Dentro da transação do pedido.
     *
     * @param array<string,?string> $customer
     * @param int $base produtos que participam das promoções, antes do cupom
     * @param int $paid o mesmo, já com todos os descontos, sem o saldo usado
     */
    public static function start(object $coupon, int $orderId, array $customer, ?int $userId, int $base, int $paid): void
    {
        self::first($coupon, $customer, $userId, $orderId);
        $rules = self::rules();
        try {
            Db::insert('shop_referrals', [
                'referrer_id' => $coupon->referrer_id, 'order_id' => $orderId, 'friend_key' => self::key($customer), 'base' => Money::decimal($base), 'minimum' => Money::decimal($rules->minimum),
                'reward_type' => $rules->reward_type, 'reward' => Money::decimal($rules->reward_type === 'fixed' ? $rules->reward : Money::percent($paid, Money::decimal($rules->reward))),
            ]);
        } catch (\PDOException $exception) {
            if ((string)$exception->getCode() === '23000') {
                throw self::notFirst(true);
            }
            throw $exception;
        }
    }

    /** O pedido foi desfeito: a indicação deixa de valer e a pessoa pode ser indicada de novo. O crédito já gasto não é cobrado. */
    public static function undo(int $orderId): void
    {
        if (Db::run("UPDATE shop_referrals SET status='cancelled', reason='order', friend_key=NULL, settled_at=NOW() WHERE order_id=:o AND status<>'cancelled'", ['o' => $orderId])->rowCount()) {
            self::withdraw($orderId);
        }
    }

    /** O pagamento chegou depois do cancelamento. Se a pessoa já usou outra indicação nesse meio tempo, esta não volta. */
    public static function reopen(object $order): void
    {
        Db::run(
            "UPDATE IGNORE shop_referrals SET status='waiting', reason=NULL, settled_at=NULL, friend_key=:k WHERE order_id=:o AND status='cancelled' AND reason='order'",
            ['k' => self::key(['customer_document' => $order->customer_document, 'customer_email' => $order->customer_email]), 'o' => $order->id]
        );
    }

    /** A loja viu algo errado e tirou o crédito. */
    public static function refuse(int $id): void
    {
        Db::transaction(static function () use ($id): void {
            $order = Db::value('SELECT order_id FROM shop_referrals WHERE id=:id', ['id' => $id]);
            Db::one('SELECT id FROM shop_orders WHERE id=:o FOR UPDATE', ['o' => (int)$order]);
            if (Db::run("UPDATE shop_referrals SET status='cancelled', reason='store', settled_at=NOW() WHERE id=:id AND status<>'cancelled'", ['id' => $id])->rowCount() !== 1) {
                throw new ShopException('Esta indicação já não vale.');
            }
            self::withdraw((int)$order);
        });
    }

    /** Dia em que o crédito sai: depois do prazo de desistência, que conta do recebimento. Null enquanto falta pagar. */
    public static function due(object $order): ?\DateTimeImmutable
    {
        $start = $order->delivered_at ?? ($order->paid_at ? date('Y-m-d H:i:s', strtotime($order->paid_at . ' +' . self::ASSUME_DAYS . ' days')) : null);
        return $start ? (new \DateTimeImmutable($start))->setTime(0, 0)->modify('+' . (ReturnRules::regretDays() + 1) . ' days') : null;
    }

    /** Libera os créditos de quem já passou do prazo. Roda no trabalho em segundo plano. @return int quantos saíram */
    public static function sweep(int $limit = 100): int
    {
        $count = 0;
        $rows = Db::all(
            "SELECT r.id, r.order_id FROM shop_referrals r JOIN shop_orders o ON o.id=r.order_id
             WHERE r.status='waiting' AND o." . self::BOUGHT . ' AND COALESCE(o.delivered_at, DATE_ADD(o.paid_at, INTERVAL ' . self::ASSUME_DAYS . ' DAY))<DATE_SUB(CURDATE(), INTERVAL ' . ReturnRules::regretDays() . " DAY)
               AND NOT EXISTS (SELECT 1 FROM shop_returns t WHERE t.order_id=o.id AND t.status NOT IN ('done','refused','cancelled'))
             ORDER BY r.id LIMIT " . $limit
        );
        foreach ($rows as $row) {
            $count += (int)Db::transaction(static fn(): bool => self::settle((int)$row->id, (int)$row->order_id));
        }
        return $count;
    }

    /** A trava é a do pedido, a mesma do reembolso e das devoluções. */
    private static function settle(int $id, int $orderId): bool
    {
        $order = Db::one('SELECT * FROM shop_orders WHERE id=:o AND ' . self::BOUGHT . ' FOR UPDATE', ['o' => $orderId]);
        $referral = Db::one("SELECT * FROM shop_referrals WHERE id=:id AND status='waiting' FOR UPDATE", ['id' => $id]);
        if (!$order || !$referral || Db::value("SELECT 1 FROM shop_returns WHERE order_id=:o AND status NOT IN ('done','refused','cancelled') LIMIT 1", ['o' => $orderId])) {
            return false;
        }
        // O que voltou para a loja não conta: nem para o valor mínimo nem para a porcentagem.
        $paid = Money::cents($order->subtotal) - Money::cents($order->discount) + Money::cents($order->credit_used);
        $back = Money::cents(Db::value("SELECT COALESCE(SUM(money+credit),0) FROM shop_returns WHERE order_id=:o AND status='done' AND resolution<>'exchange'", ['o' => $orderId]));
        $kept = $paid > 0 ? max(0, $paid - $back) / $paid : ($back ? 0 : 1);
        $reward = (int)round(Money::cents($referral->reward) * ($referral->reward_type === 'percent' ? $kept : 1));
        if ($kept <= 0 || $reward <= 0 || ($back && round(Money::cents($referral->base) * $kept) < Money::cents($referral->minimum))) {
            Db::update('shop_referrals', $id, ['status' => 'cancelled', 'reason' => 'returned', 'settled_at' => date('Y-m-d H:i:s')]);
            return false;
        }
        Credits::give((int)$referral->referrer_id, $orderId, self::SOURCE, $reward, self::rules()->days);
        Db::update('shop_referrals', $id, ['status' => 'granted', 'reward' => Money::decimal($reward), 'settled_at' => date('Y-m-d H:i:s')]);
        return true;
    }

    /** As indicações de um cliente, sem dizer quem comprou. @return list<object> */
    public static function of(int $userId): array
    {
        return array_map(self::dated(...), Db::all('SELECT r.*, o.status order_status, o.paid_at, o.delivered_at FROM shop_referrals r JOIN shop_orders o ON o.id=r.order_id WHERE r.referrer_id=:u ORDER BY r.id DESC LIMIT 50', ['u' => $userId]));
    }

    /** Para o painel. @return list<object> */
    public static function rows(int $limit, int $offset): array
    {
        return array_map(self::dated(...), Db::all(
            "SELECT r.*, o.number, o.status order_status, o.paid_at, o.delivered_at, o.customer_name, o.total, u.first_name, u.last_name,
                    EXISTS (SELECT 1 FROM shop_orders b WHERE b.user_id=r.referrer_id AND b.id<>o.id AND b.ship_zipcode=o.ship_zipcode AND b.ship_number=o.ship_number AND COALESCE(b.ship_complement,'')=COALESCE(o.ship_complement,'')) same_address
             FROM shop_referrals r JOIN shop_orders o ON o.id=r.order_id JOIN users u ON u.id=r.referrer_id ORDER BY r.id DESC LIMIT {$limit} OFFSET {$offset}"
        ));
    }

    /** @return object{total:int,orders:int,sales:string,waiting:string,granted:string} */
    public static function totals(): object
    {
        return Db::one(
            'SELECT COUNT(*) total, COALESCE(SUM(o.' . self::BOUGHT . '),0) orders, COALESCE(SUM(IF(o.' . self::BOUGHT . ",o.total,0)),0) sales,
                    COALESCE(SUM(IF(r.status='waiting' AND o." . self::BOUGHT . ",r.reward,0)),0) waiting, COALESCE(SUM(IF(r.status='granted',r.reward,0)),0) granted
             FROM shop_referrals r JOIN shop_orders o ON o.id=r.order_id"
        );
    }

    /** Situação em palavras, igual na conta do cliente e no painel. */
    public static function state(object $referral): string
    {
        return match (true) {
            $referral->status === 'granted' => 'Crédito liberado',
            $referral->status === 'cancelled' => ['order' => 'Compra desfeita', 'returned' => 'Compra devolvida'][$referral->reason] ?? 'Não aprovada pela loja',
            $referral->order_status === 'pending' => 'Aguardando o pagamento',
            $referral->delivered_at === null => 'Aguardando a entrega',
            default => 'Libera em ' . $referral->due->format('d/m/Y'),
        };
    }

    private static function dated(object $referral): object
    {
        $referral->due = self::due($referral);
        return $referral;
    }

    private static function withdraw(int $orderId): void
    {
        Db::run('UPDATE shop_credits SET cancelled=1 WHERE order_id=:o AND source=:s', ['o' => $orderId, 's' => self::SOURCE]);
    }

    /** O CPF identifica a pessoa. Só sem ele vale o e-mail. */
    private static function key(array $customer): string
    {
        return (string)($customer['customer_document'] ?? '') ?: mb_strtolower(trim((string)($customer['customer_email'] ?? '')));
    }

    /** Recusa quem indica a si mesmo e quem já comprou aqui. */
    private static function first(object $coupon, array $customer, ?int $userId, int $orderId = 0): void
    {
        $owner = Db::one('SELECT id, email, document, phone_cell FROM users WHERE id=:id', ['id' => $coupon->referrer_id]);
        $email = mb_strtolower(trim((string)($customer['customer_email'] ?? '')));
        $document = (string)($customer['customer_document'] ?? '');
        $digits = static fn(mixed $value): string => preg_replace('/\D/', '', (string)$value);
        $phone = $digits($customer['customer_phone'] ?? '');
        if (!$owner || $userId === (int)$owner->id || ($document !== '' && $document === (string)$owner->document) || ($phone !== '' && $phone === $digits($owner->phone_cell)) || ($email !== '' && self::mailbox($email) === self::mailbox((string)$owner->email))) {
            throw new ShopException('O link de indicação vale para outras pessoas, não para quem indica.' . ($orderId ? self::REMOVE : ''));
        }
        if (Db::value(
            'SELECT 1 FROM shop_orders WHERE id<>:o AND voucher=0 AND ' . self::BOUGHT . ' AND (customer_email=:e OR customer_document=:d OR user_id=:u) LIMIT 1',
            ['o' => $orderId, 'e' => $email, 'd' => $document === '' ? null : $document, 'u' => $userId]
        )) {
            throw self::notFirst($orderId > 0);
        }
    }

    private static function notFirst(bool $closing): ShopException
    {
        return new ShopException('O desconto de indicação só vale na primeira compra de cada pessoa.' . ($closing ? self::REMOVE : ''));
    }

    private static function mailbox(string $email): string
    {
        return WheelSpin::mailbox(mb_strtolower(trim($email)));
    }
}
