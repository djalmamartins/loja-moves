<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Brinde a partir de um valor em produtos. Um por pedido: o do maior valor atingido que ainda tem estoque. */
final class Gifts
{
    /**
     * @param list<object> $items itens de Cart::items()
     * @param int $total produtos já com os descontos, em centavos
     * @return array{gift:?object,hint:?string}
     */
    public static function match(array $items, int $total): array
    {
        $found = ['gift' => null, 'hint' => null];
        if (!$items) {
            return $found;
        }
        $inCart = [];
        foreach ($items as $item) {
            $inCart[(int)$item->variant_id] = (int)$item->quantity;
        }
        $rows = Db::all(
            "SELECT g.id gift_id, g.minimum, v.id variant_id, v.sku, v.options_json, v.price, v.weight_g, v.length_cm, v.width_cm, v.height_cm, v.stock-v.reserved available, p.id product_id, p.name,
                    (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY (i.option_value IS NOT NULL AND JSON_SEARCH(v.options_json, 'one', i.option_value) IS NOT NULL) DESC, position, id LIMIT 1) image
             FROM shop_gifts g JOIN shop_variants v ON v.id=g.variant_id AND v.active=1 JOIN shop_products p ON p.id=v.product_id
             WHERE g.active=1 AND (g.starts_at IS NULL OR g.starts_at<=NOW()) AND (g.ends_at IS NULL OR g.ends_at>NOW()) ORDER BY g.minimum, g.id"
        );
        foreach ($rows as $row) {
            // A peça que o cliente está comprando não pode ser a mesma que sai de brinde.
            if ($row->available - ($inCart[(int)$row->variant_id] ?? 0) < 1) {
                continue;
            }
            $row->options_label = Catalog::optionsLabel($row->options_json);
            $missing = Money::cents($row->minimum) - $total;
            if ($missing <= 0) {
                $row->quantity = 1;
                $found['gift'] = $row;
            } elseif ($found['hint'] === null) {
                $found['hint'] = 'Faltam ' . Money::format($missing) . " para ganhar {$row->name}.";
            }
        }
        return $found;
    }
}
