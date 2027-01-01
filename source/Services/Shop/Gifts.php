<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Brindes do carrinho: a partir de um valor, para os primeiros pedidos ou os dois.
 *
 * Vai um por pedido, o do maior valor atingido que ainda tem estoque e vaga. O brinde marcado
 * para ir junto com outros entra além dele. A vaga é tomada quando o pedido é feito.
 */
final class Gifts
{
    private const VARIANT = "v.id variant_id, v.sku, v.options_json, v.price, v.weight_g, v.length_cm, v.width_cm, v.height_cm, CAST(v.stock AS SIGNED)-v.reserved available, p.id product_id, p.name,
        (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY (i.option_value IS NOT NULL AND JSON_SEARCH(v.options_json, 'one', i.option_value) IS NOT NULL) DESC, position, id LIMIT 1) image";

    /**
     * @param list<object> $items itens de Cart::items()
     * @param int $reached valor que conta para as metas, em centavos
     * @param ?int $won variação ganha num cupom da roleta; tem preferência sobre o brinde por valor
     * @return array{gifts:list<object>,goals:list<array>} brindes desta compra e as metas, no formato de Goals
     */
    public static function match(array $items, int $reached, ?int $won = null): array
    {
        $taken = [];
        foreach ($items as $item) {
            $taken[(int)$item->variant_id] = (int)$item->quantity;
        }
        // A peça que o cliente está comprando não pode ser a mesma que sai de brinde.
        $free = static function (object $row) use (&$taken): bool {
            return $row->available - ($taken[(int)$row->variant_id] ?? 0) >= 1;
        };
        $gifts = $goals = [];
        $give = static function (object $row) use (&$gifts, &$taken): void {
            $row->options_label = Catalog::optionsLabel($row->options_json);
            $row->quantity = 1;
            $row->left = isset($row->max_orders) ? max(0, (int)$row->max_orders - (int)$row->used) : null;
            $taken[(int)$row->variant_id] = ($taken[(int)$row->variant_id] ?? 0) + 1;
            $gifts[] = $row;
        };
        $prize = $won === null ? null : Db::one('SELECT NULL gift_id, ' . self::VARIANT . ' FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.id=:v AND v.active=1', ['v' => $won]);
        if ($prize && $free($prize)) {
            $give($prize);
        } else {
            $prize = null;
        }
        $rows = self::running();
        $main = null;
        foreach ($prize ? [] : array_reverse($rows) as $row) {
            if (!$row->together && Money::cents($row->minimum) <= $reached && $free($row)) {
                $give($main = $row);
                break;
            }
        }
        foreach ($rows as $row) {
            $minimum = Money::cents($row->minimum);
            if ($row !== $main && !$free($row)) {
                continue;
            }
            if ($row->together && $minimum <= $reached) {
                $give($row);
            }
            // Quem já ganhou um brinde maior não precisa ver o menor.
            $over = !$row->together && ($prize || ($main && $row !== $main && $minimum <= $reached));
            $goals[] = Goals::goal("gift:{$row->gift_id}", 'gift', $row->name, $minimum, $reached, $over) + [
                'left' => $row->max_orders === null ? null : (int)$row->max_orders - (int)$row->used, 'first' => $row->max_orders === null ? null : (int)$row->max_orders,
                'instead' => !$row->together && $main && $row !== $main ? $main->name : null,
            ];
        }
        return ['gifts' => $gifts, 'goals' => $goals];
    }

    /** Diz se os brindes que o cliente viu são os mesmos de agora. */
    public static function signature(array $gifts): string
    {
        return implode(',', array_map(static fn(object $gift): string => ($gift->gift_id ?? 'cupom') . ':' . $gift->variant_id, $gifts));
    }

    /**
     * Toma a vaga de cada brinde para um pedido. Exige transação aberta e vem antes da reserva de estoque,
     * sempre nessa ordem, para pedidos simultâneos não travarem um ao outro.
     *
     * @param list<int> $ids
     * @return list<int> brindes que não têm mais vaga
     */
    public static function claim(array $ids): array
    {
        $full = [];
        foreach (self::lock($ids) as $gift) {
            if ($gift->max_orders !== null && $gift->used >= $gift->max_orders) {
                $full[] = (int)$gift->id;
                continue;
            }
            Db::run('UPDATE shop_gifts SET used=used+1 WHERE id=:id', ['id' => $gift->id]);
        }
        return $full;
    }

    /** Devolve as vagas de um pedido desfeito. @param list<int> $ids */
    public static function giveBack(array $ids): void
    {
        foreach (self::lock($ids) as $gift) {
            Db::run('UPDATE shop_gifts SET used=GREATEST(CAST(used AS SIGNED)-1,0) WHERE id=:id', ['id' => $gift->id]);
        }
    }

    /** @return list<object> */
    private static function lock(array $ids): array
    {
        $ids = array_unique(array_map('intval', $ids));
        return $ids ? Db::all('SELECT id, max_orders, used FROM shop_gifts WHERE id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE') : [];
    }

    /** @return list<object> brindes no ar e com vaga, do menor para o maior valor */
    private static function running(): array
    {
        return Db::all(
            'SELECT g.id gift_id, g.minimum, g.max_orders, g.used, g.together, ' . self::VARIANT . ' FROM shop_gifts g JOIN shop_variants v ON v.id=g.variant_id AND v.active=1 JOIN shop_products p ON p.id=v.product_id
             WHERE g.active=1 AND (g.starts_at IS NULL OR g.starts_at<=NOW()) AND (g.ends_at IS NULL OR g.ends_at>NOW()) AND (g.max_orders IS NULL OR g.used<g.max_orders) ORDER BY g.minimum, g.id'
        );
    }
}
