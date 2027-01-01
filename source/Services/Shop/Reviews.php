<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Avaliações de quem comprou e recebeu. Aparecem na loja depois de aprovadas no painel. */
final class Reviews
{
    public const LABELS = ['pending' => 'Esperando você', 'approved' => 'Na loja', 'rejected' => 'Recusada'];

    /** @return array{average:float,count:int,items:list<object>} */
    public static function of(int $productId, int $limit = 20): array
    {
        $total = Db::one("SELECT COUNT(*) quantity, COALESCE(AVG(rating),0) average FROM shop_reviews WHERE product_id=:p AND status='approved'", ['p' => $productId]);
        return [
            'average' => round((float)$total->average, 1), 'count' => (int)$total->quantity,
            'items' => $total->quantity ? Db::all("SELECT * FROM shop_reviews WHERE product_id=:p AND status='approved' ORDER BY id DESC LIMIT " . $limit, ['p' => $productId]) : [],
        ];
    }

    /** As avaliações aprovadas mais novas com texto e nota 4 ou 5, para a página inicial. @return list<array> */
    public static function best(int $limit): array
    {
        return array_map(static fn(object $r): array => ['text' => $r->body, 'name' => $r->author, 'detail' => $r->name, 'rating' => (int)$r->rating, 'link' => "/produto/{$r->slug}", 'date' => (string)$r->created_at, 'image' => $r->image], Db::all(
            "SELECT r.author, r.body, r.rating, r.created_at, p.name, p.slug, (SELECT i.path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY i.position, i.id LIMIT 1) image FROM shop_reviews r JOIN shop_products p ON p.id=r.product_id AND p.status='active'
             WHERE r.status='approved' AND r.rating>=4 AND r.body IS NOT NULL AND r.body<>'' ORDER BY r.id DESC LIMIT " . $limit
        ));
    }

    /** Nota média e quantidade de todas as avaliações aprovadas da loja. @return array{average:float,count:int} */
    public static function total(): array
    {
        $total = Db::one("SELECT COUNT(*) quantity, COALESCE(AVG(r.rating),0) average FROM shop_reviews r JOIN shop_products p ON p.id=r.product_id AND p.status='active' WHERE r.status='approved'");
        return ['average' => round((float)$total->average, 1), 'count' => (int)$total->quantity];
    }

    /** @return list<object> produtos entregues neste pedido, com a avaliação já feita quando houver */
    public static function forOrder(object $order): array
    {
        if ($order->status !== 'delivered') {
            return [];
        }
        return Db::all(
            'SELECT i.product_id, MIN(i.name) name, MIN(i.image) image, r.id review_id, r.rating FROM shop_order_items i JOIN shop_products p ON p.id=i.product_id
             LEFT JOIN shop_reviews r ON r.order_id=i.order_id AND r.product_id=i.product_id WHERE i.order_id=:o AND i.gift=0 GROUP BY i.product_id, r.id, r.rating ORDER BY MIN(i.id)',
            ['o' => $order->id]
        );
    }

    public static function add(object $order, int $productId, int $rating, string $author, string $body): void
    {
        $bought = array_filter(self::forOrder($order), static fn(object $item): bool => (int)$item->product_id === $productId);
        if (!$bought) {
            throw new ShopException('Só dá para avaliar um produto que já foi entregue.');
        }
        if (reset($bought)->review_id) {
            throw new ShopException('Você já avaliou este produto.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new ShopException('Escolha de 1 a 5 estrelas.');
        }
        $author = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($author))), 0, 80);
        if ($author === '') {
            throw new ShopException('Escreva o nome que vai aparecer na avaliação.');
        }
        Db::insert('shop_reviews', ['product_id' => $productId, 'order_id' => $order->id, 'author' => $author, 'rating' => $rating, 'body' => mb_substr(trim(strip_tags($body)), 0, 1500) ?: null]);
    }

    /** Pede a avaliação uma vez por pedido, alguns dias depois da entrega. */
    public static function ask(int $limit = 50): int
    {
        if (!Store::enabled('reviews.ask.enabled')) {
            return 0;
        }
        $days = max(1, (int)Store::setting('reviews.ask.days', '7'));
        $sent = 0;
        // Entregas antigas ficam de fora: ligar o recurso não dispara e-mail para todo o histórico.
        $orders = Db::all(
            "SELECT * FROM shop_orders WHERE status='delivered' AND channel IN ('site','conversa') AND voucher=0 AND customer_email<>'' AND review_asked_at IS NULL
             AND delivered_at BETWEEN DATE_SUB(NOW(), INTERVAL :until DAY) AND DATE_SUB(NOW(), INTERVAL :days DAY) ORDER BY id LIMIT " . $limit,
            ['days' => $days, 'until' => $days + 14]
        );
        foreach ($orders as $order) {
            $won = Db::run('UPDATE shop_orders SET review_asked_at=NOW() WHERE id=:id AND review_asked_at IS NULL', ['id' => $order->id])->rowCount();
            $open = array_filter(self::forOrder($order), static fn(object $item): bool => !$item->review_id);
            if (!$won || !$open || StoreMailer::optedOut($order->customer_email)) {
                continue;
            }
            $texts = MailTexts::get('review', ['nome' => explode(' ', $order->customer_name)[0], 'pedido' => (string)$order->number]);
            $sent += (int)StoreMailer::send($order->customer_email, $order->customer_name, $texts['subject'], [
                'title' => $texts['title'], 'text' => $texts['text'],
                'button' => 'Avaliar', 'link' => url("/pedido/{$order->public_token}#avaliar"),
                'items' => array_map(static fn(object $item): object => (object)['name' => $item->name, 'detail' => ''], array_values($open)), 'optout' => true,
            ]);
        }
        return $sent;
    }
}
