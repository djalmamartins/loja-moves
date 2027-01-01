<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Shop\Shipping\Quote;
use Source\Services\Shop\WhatsApp\Notices as WhatsAppNotices;

/** Criação e ciclo de vida dos pedidos. Toda mudança de status passa por aqui, junto com o estoque. */
final class Orders
{
    public const LABELS = [
        'pending' => 'Aguardando pagamento', 'paid' => 'Pago', 'processing' => 'Em separação', 'shipped' => 'Enviado',
        'delivered' => 'Entregue', 'cancelled' => 'Cancelado', 'refunded' => 'Reembolsado',
    ];

    private const FLOW = [
        'pending' => ['paid', 'cancelled'],
        'paid' => ['processing', 'shipped', 'delivered', 'refunded'],
        'processing' => ['shipped', 'delivered', 'refunded'],
        'shipped' => ['delivered', 'refunded'],
        'delivered' => ['refunded'],
        'cancelled' => ['paid'],
        'refunded' => [],
    ];

    /**
     * Fecha o pedido: confere estoque e preços travados, reserva as peças e grava tudo de uma vez.
     *
     * @param array<string,?string> $customer campos customer_* e ship_* já validados
     * @param string $checkoutKey chave do formulário; repetir o envio devolve o mesmo pedido
     * @param ?string $expectedGifts brindes que o cliente viu, como em Gifts::signature(); null não confere
     * @param ?int $expectedCover vale que sobrava para a entrega, como em Cart::summary(); null não confere
     * @param ?int $expectedTotal total dos produtos que o cliente aceitou, em centavos, como em Cart::summary(); null não confere
     * @param ?object $sale linha de shop_sale_links, quando a venda foi montada pela equipe
     */
    public static function place(Cart $cart, array $customer, Quote $quote, string $checkoutKey, ?int $userId, ?string $expectedGifts = null, ?int $expectedTotal = null, ?object $sale = null, ?int $expectedCover = null): object
    {
        if ($existing = self::byCheckoutKey($checkoutKey)) {
            return $existing;
        }
        $key = hash('sha256', $checkoutKey);
        $repeated = false;
        $id = Db::transaction(static function () use ($cart, $customer, $quote, $key, $userId, $expectedGifts, $expectedTotal, $sale, $expectedCover, &$repeated): int {
            // A trava no carrinho faz o segundo clique esperar o primeiro terminar.
            Db::one('SELECT id FROM shop_carts WHERE id=:id FOR UPDATE', ['id' => $cart->id() ?? 0]);
            if ($placed = Db::value('SELECT id FROM shop_orders WHERE checkout_key=:k', ['k' => $key])) {
                $repeated = true;
                return (int)$placed;
            }
            if ($sale) {
                SaleLinks::claim($sale, $cart);
            }
            $chosen = $quantities = array_map('intval', array_column($cart->items(), 'quantity', 'variant_id'));
            if (!$quantities) {
                throw new ShopException('Seu carrinho está vazio.');
            }
            // O brinde é escolhido antes da reserva: depois dela a última peça já não apareceria livre.
            $gifts = $cart->summary()->gifts;
            if (($expectedGifts !== null && Gifts::signature($gifts) !== $expectedGifts) || Gifts::claim(array_filter(array_column($gifts, 'gift_id')))) {
                throw new ShopException('O brinde desta compra mudou ou acabou agora. Atualize a página e confira antes de fechar o pedido.');
            }
            foreach ($gifts as $gift) {
                $quantities[(int)$gift->variant_id] = ($quantities[(int)$gift->variant_id] ?? 0) + 1;
            }
            Stock::reserve($quantities);

            // Com as peças presas, tudo sai desta única leitura: itens, preços e descontos do mesmo momento.
            $summary = $cart->summary();
            $items = $summary->items;
            if (array_map('intval', array_column($items, 'quantity', 'variant_id')) != $chosen || ($expectedTotal !== null && $summary->total !== $expectedTotal) || ($expectedCover !== null && $summary->cover < min($expectedCover, $quote->price))) {
                throw new ShopException('O carrinho ou o total mudou agora. Atualize a página para conferir antes de fechar.');
            }
            foreach ($items as $item) {
                if (!$item->active || !in_array($item->status, ['active', 'set'], true)) {
                    throw new ShopException("{$item->name} não está mais à venda.");
                }
                if ($item->loose) {
                    throw new ShopException("{$item->name} só é vendido no conjunto. Volte ao carrinho e confira as peças.");
                }
            }
            if ($summary->blocks) {
                throw new ShopException($summary->blocks[0]);
            }
            if (!$quote->pickup && !PurchaseRules::delivers((string)($customer['ship_state'] ?? ''))) {
                throw new ShopException('Não entregamos neste estado.');
            }
            $subtotal = $summary->subtotal;
            $discount = $summary->discount;
            $byVoucher = min($summary->cover, $quote->price); // o vale que sobrou paga a entrega
            $coupon = null;
            if ($summary->coupon) {
                $coupon = Coupons::check($summary->coupon->code, array_sum(array_column(Exclusions::open($items), 'total')), $customer['customer_email'], true, $customer['customer_document'] ?? null);
                if ($coupon->type === 'gift' && !Coupons::hasGift($coupon, $gifts)) {
                    throw new ShopException('O brinde do seu cupom está sem estoque agora. Fale com a gente ou tire o cupom para continuar.');
                }
                Db::run('UPDATE shop_coupons SET used=used+1 WHERE id=:id', ['id' => $coupon->id]);
            }
            $hours = max(1, (int)Store::setting('order.pending_hours', '48'));
            $id = Db::insert('shop_orders', $customer + ($sale ? ['channel' => 'conversa', 'sale_origin' => $sale->origin, 'created_by' => $sale->created_by] : []) + [
                'manual_discount' => Money::decimal($summary->manual),
                'public_token' => bin2hex(random_bytes(20)), 'checkout_key' => $key, 'user_id' => $userId,
                'subtotal' => Money::decimal($subtotal), 'discount' => Money::decimal($discount),
                'promo_discount' => Money::decimal($summary->promo->discount), 'promo_label' => $summary->promo->label, 'sets_json' => $summary->promo->sets ? json_encode($summary->promo->sets, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null, 'pix_offer' => Money::decimal($summary->pix_offer),
                'recovered' => $cart->recovered() ? 1 : 0, 'credit_used' => Money::decimal($summary->credit), 'cashback_percent' => Credits::percent(), 'pix_promo' => Store::enabled(Exclusions::PIX) ? 1 : 0, 'cashback_share' => number_format($summary->share, 6, '.', ''), 'wholesale' => $summary->wholesale ? 1 : 0, 'shipping' => Money::decimal($quote->price),
                'total' => Money::decimal($subtotal - $discount + $quote->price - $byVoucher), 'voucher_products' => Money::decimal($summary->voucher), 'voucher_shipping' => Money::decimal($byVoucher), 'coupon_code' => $coupon->code ?? null,
                'shipping_provider' => $quote->provider, 'shipping_service' => $quote->service, 'shipping_label' => $quote->label, 'shipping_days' => $quote->days,
                'expires_at' => date('Y-m-d H:i:s', time() + $hours * 3600),
            ]);
            Db::update('shop_orders', $id, ['number' => self::number($id)]);
            if (isset($coupon->referrer_id)) {
                $products = $summary->total + $summary->credit;
                Referrals::start($coupon, $id, $customer, $userId, array_sum(array_column(Exclusions::open($items), 'total')), (int)round($products * $summary->share));
            }
            $cashback = $summary->credit - $summary->voucher;
            $typed = array_column($summary->vouchers, 'id');
            if (($cashback && Credits::spend($userId, $id, $cashback, false)) || ($summary->voucher + $byVoucher && Credits::spend($userId, $id, $summary->voucher + $byVoucher, true, $typed, $summary->by_account))) {
                throw new ShopException('Seu saldo mudou. Atualize a página para conferir o total.');
            }
            if ($userId) {
                Credits::keep($typed, $userId);
            }
            foreach ($items as $item) {
                Db::insert('shop_order_items', [
                    'order_id' => $id, 'variant_id' => $item->variant_id, 'product_id' => $item->product_id, 'name' => $item->name, 'sku' => $item->sku,
                    'options_label' => $item->options_label, 'image' => $item->image, 'quantity' => $item->quantity,
                    'unit_price' => Money::decimal($item->unit), 'total' => Money::decimal($item->total), 'promo' => $item->promo ? 1 : 0,
                ]);
            }
            foreach ($gifts as $gift) {
                Db::insert('shop_order_items', [
                    'order_id' => $id, 'variant_id' => $gift->variant_id, 'product_id' => $gift->product_id, 'name' => $gift->name, 'sku' => $gift->sku,
                    'options_label' => $gift->options_label, 'image' => $gift->image, 'quantity' => 1, 'unit_price' => '0.00', 'total' => '0.00', 'gift' => 1, 'gift_id' => $gift->gift_id,
                ]);
            }
            self::event($id, 'created', 'Pedido recebido.');
            if ($sale) {
                SaleLinks::ordered($sale, $id);
            }
            $cart->clear();
            return $id;
        });
        $order = self::find($id);
        // Na venda já recebida, o aviso que interessa é o de pagamento confirmado.
        if (!$repeated && empty($sale->received)) {
            OrderMailer::send($order, 'created');
        }
        return $order;
    }

    public static function number(int $id): string
    {
        return Store::profile('order_prefix', 'P') . str_pad((string)(1000 + $id), 5, '0', STR_PAD_LEFT);
    }

    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM shop_orders WHERE id=:id', ['id' => $id]);
    }

    public static function byCheckoutKey(string $checkoutKey): ?object
    {
        return Db::one('SELECT * FROM shop_orders WHERE checkout_key=:k', ['k' => hash('sha256', $checkoutKey)]);
    }

    public static function byToken(string $token): ?object
    {
        return preg_match('/^[a-f0-9]{40}$/', $token) ? Db::one('SELECT * FROM shop_orders WHERE public_token=:t', ['t' => $token]) : null;
    }

    /** @return list<object> */
    public static function items(int $orderId): array
    {
        return Db::all('SELECT * FROM shop_order_items WHERE order_id=:o ORDER BY id', ['o' => $orderId]);
    }

    /** @return list<object> */
    public static function events(int $orderId, bool $publicOnly = true): array
    {
        return Db::all('SELECT * FROM shop_order_events WHERE order_id=:o' . ($publicOnly ? ' AND is_public=1' : '') . ' ORDER BY id DESC', ['o' => $orderId]);
    }

    /** @return list<string> */
    public static function nextStatuses(object $order): array
    {
        // Só um pagamento que chegou tarde reabre um pedido cancelado; não é uma escolha do painel.
        $next = $order->status === 'cancelled' ? [] : self::FLOW[$order->status];
        // O dinheiro desta venda está no canal, e é lá que ela é desfeita.
        return $order->stock_elsewhere ? array_values(array_diff($next, ['refunded'])) : $next;
    }

    /**
     * Muda o status com a linha travada e movimenta o estoque na mesma transação.
     * Repetir o status atual não faz nada, então avisos duplicados são inofensivos.
     *
     * @param array{tracking_code?:?string,tracking_url?:?string} $extra
     * @param bool $quiet não manda o e-mail desta mudança, quando outro já conta a mesma coisa
     */
    public static function transition(int $orderId, string $to, ?int $userId = null, array $extra = [], ?string $message = null, bool $quiet = false): bool
    {
        $changed = Db::transaction(static function () use ($orderId, $to, $userId, $extra, $message): bool {
            $order = Db::one('SELECT * FROM shop_orders WHERE id=:id FOR UPDATE', ['id' => $orderId]);
            if (!$order || $order->status === $to) {
                return false;
            }
            if (!in_array($to, self::FLOW[$order->status], true)) {
                throw new ShopException('O pedido está ' . mb_strtolower(self::LABELS[$order->status]) . ' e não pode passar para ' . mb_strtolower(self::LABELS[$to]) . '.');
            }
            if (in_array($to, ['shipped', 'delivered'], true) && ($stop = Returns::stopping($orderId))) {
                if ($userId) {
                    throw new ShopException("O pedido {$order->number} não deve sair: o cliente desistiu da compra ({$stop->number}).");
                }
                Returns::leftAnyway($orderId);
            }
            $items = self::items($orderId);
            $gone = self::moveGifts($order, $to, array_filter($items, static fn(object $i): bool => (bool)$i->gift_id));
            $quantities = [];
            foreach ($items as $item) {
                if ($item->variant_id && !in_array($item, $gone, true)) {
                    $quantities[(int)$item->variant_id] = ($quantities[(int)$item->variant_id] ?? 0) + (int)$item->quantity;
                }
            }
            // Venda de canal ligado ao ERP: as peças saem e voltam por lá, e a loja recebe o saldo.
            if ($quantities && !$order->stock_elsewhere) {
                if ($to === 'cancelled') {
                    Stock::release($quantities);
                } elseif ($to === 'paid' && $order->status === 'pending') {
                    Stock::commit($quantities, $order->number);
                } elseif ($to === 'paid' && !Stock::take($quantities, $order->number)) {
                    throw new ShopException('O pagamento chegou depois do cancelamento e não há mais estoque.');
                } elseif ($to === 'refunded' && in_array($order->status, ['paid', 'processing'], true)) {
                    Stock::restock($quantities, $order->number);
                }
            }
            if ($to === 'cancelled' && $order->coupon_code) {
                Db::run('UPDATE shop_coupons SET used=GREATEST(CAST(used AS SIGNED)-1,0) WHERE code=:c', ['c' => $order->coupon_code]);
            }
            if (in_array($to, ['cancelled', 'refunded'], true)) {
                Credits::giveBack($orderId);
                Credits::revoke($orderId);
                Referrals::undo($orderId);
                Returns::settle($orderId);
            } elseif ($to === 'paid') {
                // Um pagamento que chegou depois do cancelamento usa o cashback de novo.
                if ($order->status === 'cancelled' && ($short = Credits::spendAgain($order))) {
                    self::event($orderId, 'attention', 'O pagamento chegou depois do cancelamento e faltaram ' . Money::format($short) . ' no saldo do cliente.', null, false);
                }
                Credits::grant($order);
                Referrals::reopen($order);
            }
            $stamp = ['paid' => 'paid_at', 'shipped' => 'shipped_at', 'delivered' => 'delivered_at', 'cancelled' => 'cancelled_at'][$to] ?? null;
            $now = $order->voucher && $to === 'paid' ? ['status' => 'delivered', 'delivered_at' => date('Y-m-d H:i:s')] : ['status' => $to]; // o vale é entregue na hora, por e-mail
            Db::update('shop_orders', $orderId, $now + $extra + ($stamp ? [$stamp => date('Y-m-d H:i:s')] : []));
            if ($order->voucher) {
                match ($to) {
                    'paid' => Vouchers::issue($order),
                    'refunded' => Vouchers::void($orderId),
                    default => null,
                };
            } elseif (in_array($to, ['shipped', 'delivered'], true)) {
                Dispatch::left($orderId, $userId);
            }
            self::event($orderId, $to, $message ?? self::LABELS[$to] . '.', $userId);
            return true;
        });
        if ($changed && !$quiet) {
            $order = self::find($orderId);
            OrderMailer::send($order, $to);
            WhatsAppNotices::order($order, $to);
        }
        return $changed;
    }

    /**
     * A vaga do brinde volta quando o pedido é desfeito antes de sair da loja, junto com o estoque. Se o pagamento chega
     * depois do cancelamento, o pedido tenta de novo, e sem vaga segue sem o brinde.
     *
     * @param list<object> $items brindes do pedido que vieram de uma promoção
     * @return list<object> os que saíram do pedido
     */
    private static function moveGifts(object $order, string $to, array $items): array
    {
        $ids = array_map(static fn(object $i): int => (int)$i->gift_id, $items);
        if ($to === 'cancelled' || ($to === 'refunded' && in_array($order->status, ['paid', 'processing'], true))) {
            Gifts::giveBack($ids);
        }
        if ($to !== 'paid' || $order->status !== 'cancelled') {
            return [];
        }
        $full = Gifts::claim($ids);
        $gone = array_values(array_filter($items, static fn(object $i): bool => in_array((int)$i->gift_id, $full, true)));
        foreach ($gone as $item) {
            Db::run('DELETE FROM shop_order_items WHERE id=:id', ['id' => $item->id]);
            self::event((int)$order->id, 'attention', "O pagamento chegou depois do cancelamento e as vagas do brinde {$item->name} já tinham acabado. O pedido segue sem ele.", null, false);
        }
        return $gone;
    }

    /** O Pix foi aprovado com o valor menor: o desconto prometido passa a fazer parte do pedido. */
    public static function settlePix(object $order, int $paid): void
    {
        $gain = Money::cents($order->total) - $paid;
        if ($gain > 0) {
            Db::update('shop_orders', (int)$order->id, [
                'pix_discount' => Money::decimal($gain), 'discount' => Money::decimal(Money::cents($order->discount) + $gain), 'total' => Money::decimal($paid),
            ]);
        }
    }

    /** @return array<string,int> de onde veio cada parte do desconto, para mostrar ao cliente e à loja */
    public static function discounts(object $order): array
    {
        $promo = Money::cents($order->promo_discount);
        $pix = Money::cents($order->pix_discount);
        $credit = Money::cents($order->credit_used);
        $manual = Money::cents($order->manual_discount);
        return array_filter([
            (string)($order->promo_label ?: 'Promoção') => $promo,
            trim('Cupom ' . $order->coupon_code) => Money::cents($order->discount) - $promo - $pix - $credit - $manual,
            'Desconto combinado' => $manual,
            'Saldo usado' => $credit - Money::cents($order->voucher_products),
            'Vale usado' => Money::cents($order->voucher_products) + Money::cents($order->voucher_shipping),
            'Desconto no Pix' => $pix,
        ]);
    }

    /** @return list<array{name:string,quantity:int,pieces:list<array{name:string,options:string}>}> kits e conjuntos do pedido, com as peças como foram compradas */
    public static function sets(object $order): array
    {
        return json_decode((string)($order->sets_json ?? ''), true) ?: [];
    }

    /** O valor da venda para a nota fiscal. O vale é forma de pagamento, então o que ele pagou entra. */
    public static function billed(object $order): int
    {
        return Money::cents($order->total) + Money::cents($order->voucher_products) + Money::cents($order->voucher_shipping);
    }

    /** Quanto o cliente paga com este meio. Só o Pix tem valor diferente, e só enquanto o pedido está aberto. */
    public static function due(object $order, string $option): int
    {
        $settled = Money::cents($order->pix_discount) > 0;
        return Money::cents($order->total) - (Pricing::isPix($option) && !$settled ? Money::cents($order->pix_offer) : 0);
    }

    public static function event(int $orderId, string $type, string $message, ?int $userId = null, bool $public = true): void
    {
        Db::insert('shop_order_events', ['order_id' => $orderId, 'type' => $type, 'message' => mb_substr($message, 0, 500), 'is_public' => $public ? 1 : 0, 'user_id' => $userId]);
    }

    /** Cancela pedidos cujo prazo de pagamento passou. Antes confere no provedor se o pagamento não entrou. */
    public static function expire(int $limit = 100): int
    {
        $count = 0;
        foreach (Db::all("SELECT id FROM shop_orders WHERE status='pending' AND expires_at<NOW() ORDER BY expires_at LIMIT " . $limit) as $row) {
            if (!Payments::refreshOrder((int)$row->id)) {
                continue;
            }
            if (self::find((int)$row->id)->status === 'pending') {
                $count += (int)self::transition((int)$row->id, 'cancelled', null, [], 'Cancelado porque o prazo de pagamento terminou.');
            }
        }
        return $count;
    }
}
