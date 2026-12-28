<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** O que oferecer junto: indicação da loja, depois o que outros clientes levaram junto, depois a categoria e os destaques. */
final class Suggestions
{
    public const LIMIT = 6;

    /** @param list<int> $productIds produtos já escolhidos. @return list<object> cartões de produtos com estoque */
    public static function for(array $productIds, int $limit = 5): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if (!$productIds) {
            return [];
        }
        $in = implode(',', $productIds);
        $sources = [
            "SELECT s.suggested_id id FROM shop_product_suggestions s WHERE s.product_id IN ({$in}) GROUP BY s.suggested_id ORDER BY MIN(s.position)",
            "SELECT b.product_id id FROM shop_order_items a JOIN shop_orders o ON o.id=a.order_id AND o.status NOT IN ('pending','cancelled','refunded') AND o.created_at>DATE_SUB(NOW(), INTERVAL 1 YEAR)
             JOIN shop_order_items b ON b.order_id=a.order_id AND b.gift=0 AND b.product_id IS NOT NULL WHERE a.gift=0 AND a.product_id IN ({$in}) GROUP BY b.product_id ORDER BY COUNT(DISTINCT a.order_id) DESC, b.product_id DESC",
            "SELECT b.product_id id FROM shop_product_categories a JOIN shop_product_categories b ON b.category_id=a.category_id JOIN shop_products p ON p.id=b.product_id AND p.status='active'
             WHERE a.product_id IN ({$in}) GROUP BY b.product_id, p.featured ORDER BY p.featured DESC, b.product_id DESC",
            "SELECT id FROM shop_products WHERE status='active' ORDER BY featured DESC, id DESC",
        ];
        $found = [];
        foreach ($sources as $sql) {
            // A folga cobre os que estão esgotados ou fora de venda.
            $ids = array_diff(array_map(static fn(object $r): int => (int)$r->id, Db::all($sql . ' LIMIT 60')), $productIds, array_keys($found));
            $cards = [];
            foreach ($ids ? Catalog::listing(['ids' => array_values($ids), 'in_stock' => true], 'novidades', 60)['items'] : [] as $card) {
                $cards[(int)$card->id] = $card;
            }
            foreach ($ids as $id) {
                if (isset($cards[$id])) {
                    $found[$id] = $cards[$id];
                }
                if (count($found) >= $limit) {
                    return array_values($found);
                }
            }
        }
        return array_values($found);
    }

    /** @return list<int> */
    public static function chosen(int $productId): array
    {
        return array_map(static fn(object $r): int => (int)$r->suggested_id, Db::all('SELECT suggested_id FROM shop_product_suggestions WHERE product_id=:p ORDER BY position', ['p' => $productId]));
    }

    /** @param array<mixed> $suggested */
    public static function save(int $productId, array $suggested): void
    {
        $ids = array_diff(array_unique(array_filter(array_map(static fn(mixed $id): int => is_scalar($id) ? (int)$id : 0, $suggested))), [$productId]);
        Db::run('DELETE FROM shop_product_suggestions WHERE product_id=:p', ['p' => $productId]);
        foreach (array_slice(array_values($ids), 0, self::LIMIT) as $position => $id) {
            Db::run('INSERT INTO shop_product_suggestions (product_id, suggested_id, position) SELECT :p, id, :n FROM shop_products WHERE id=:s', ['p' => $productId, 'n' => $position, 's' => $id]);
        }
    }
}
