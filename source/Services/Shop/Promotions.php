<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Descontos automáticos do carrinho: kits e desconto progressivo.
 *
 * Os dois não somam. Vale o que der o maior desconto, para uma promoção não
 * empilhar na outra sem o lojista perceber. O cupom e o Pix incidem sobre o que sobra.
 */
final class Promotions
{
    /**
     * @param list<object> $items itens de Cart::items()
     * @return array{discount:int,label:?string}
     */
    public static function best(array $items): array
    {
        $kits = self::kits($items);
        $tier = self::tier($items);
        return $kits['discount'] >= $tier['discount'] ? $kits : $tier;
    }

    /** Cada unidade entra em um kit só. Os kits de maior porcentagem são montados primeiro. */
    private static function kits(array $items): array
    {
        $units = [];
        foreach ($items as $item) {
            for ($i = 0; $i < (int)$item->quantity; $i++) {
                $units[(int)$item->product_id][] = $item->unit;
            }
        }
        foreach ($units as &$prices) {
            rsort($prices);
        }
        unset($prices);
        $bundles = [];
        foreach (Db::all('SELECT b.id, b.name, b.percent, i.product_id FROM shop_bundles b JOIN shop_bundle_items i ON i.bundle_id=b.id WHERE b.active=1 AND b.percent>0 ORDER BY b.percent DESC, b.id') as $row) {
            $bundles[$row->id] ??= (object)['name' => $row->name, 'percent' => $row->percent, 'products' => []];
            $bundles[$row->id]->products[] = (int)$row->product_id;
        }
        $discount = 0;
        $names = [];
        foreach ($bundles as $bundle) {
            while (count($bundle->products) > 1 && !array_filter($bundle->products, static fn(int $id): bool => empty($units[$id]))) {
                $sum = 0;
                foreach ($bundle->products as $id) {
                    $sum += array_shift($units[$id]);
                }
                $discount += Money::percent($sum, $bundle->percent);
                $names[$bundle->name] = true;
            }
        }
        return ['discount' => $discount, 'label' => $names ? mb_substr(implode(', ', array_keys($names)), 0, 160) : null];
    }

    private static function tier(array $items): array
    {
        $best = ['discount' => 0, 'label' => null];
        foreach (self::tiers() as $tier) {
            [$quantity, $subtotal] = self::reach($tier, $items);
            $reached = $tier->kind === 'quantity' ? $quantity >= (int)$tier->minimum : $subtotal >= Money::cents($tier->minimum);
            $discount = $reached ? Money::percent($subtotal, $tier->percent) : 0;
            if ($discount > $best['discount']) {
                $best = ['discount' => $discount, 'label' => self::percentLabel($tier->percent) . ' de desconto' . self::where($tier)];
            }
        }
        return $best;
    }

    /** O que falta para o próximo desconto melhor que o atual. Null quando não há nenhum ao alcance. */
    public static function hint(array $items, int $current): ?string
    {
        $nearest = null;
        foreach (self::tiers() as $tier) {
            [$quantity, $subtotal] = self::reach($tier, $items);
            if (!$quantity) {
                continue;
            }
            $progress = $tier->kind === 'quantity' ? $quantity / (int)$tier->minimum : $subtotal / Money::cents($tier->minimum);
            $missing = $tier->kind === 'quantity' ? (int)$tier->minimum - $quantity : Money::cents($tier->minimum) - $subtotal;
            if ($missing <= 0 || Money::percent($subtotal, $tier->percent) <= $current || ($nearest && $progress <= $nearest[0])) {
                continue;
            }
            $more = $tier->kind === 'subtotal' ? Money::format($missing) : ($missing === 1 ? '1 peça' : "{$missing} peças");
            $nearest = [$progress, "Leve mais {$more}" . self::where($tier) . ' e ganhe ' . self::percentLabel($tier->percent) . ' de desconto.'];
        }
        return $nearest[1] ?? null;
    }

    /** @return list<string> regras de desconto progressivo que valem para o produto */
    public static function rules(int $productId): array
    {
        $rules = [];
        if (Wholesale::active() || Wholesale::hidden()) {
            return $rules;
        }
        foreach (self::tiers() as $tier) {
            if ($tier->category_id === null || isset(self::members((int)$tier->category_id)[$productId])) {
                $rules[] = self::rule($tier);
            }
        }
        return $rules;
    }

    public static function rule(object $tier): string
    {
        $from = $tier->kind === 'quantity' ? (int)$tier->minimum . ' peças ou mais' : Money::format(Money::cents($tier->minimum)) . ' ou mais';
        return "Leve {$from}" . self::where($tier) . ' e ganhe ' . self::percentLabel($tier->percent);
    }

    public static function percentLabel(string|float $percent): string
    {
        return rtrim(rtrim(number_format((float)$percent, 2, ',', ''), '0'), ',') . '%';
    }

    private static function where(object $tier): string
    {
        return $tier->category ? " em {$tier->category}" : '';
    }

    /** @return list<object> */
    private static function tiers(): array
    {
        return Db::all('SELECT t.*, c.name category FROM shop_discount_tiers t LEFT JOIN shop_categories c ON c.id=t.category_id WHERE t.active=1 AND (t.starts_at IS NULL OR t.starts_at<=NOW()) AND (t.ends_at IS NULL OR t.ends_at>NOW()) ORDER BY t.kind, t.minimum');
    }

    /** @return array{0:int,1:int} peças e valor do carrinho que contam para a regra */
    private static function reach(object $tier, array $items): array
    {
        $members = $tier->category_id === null ? null : self::members((int)$tier->category_id);
        $quantity = $subtotal = 0;
        foreach ($items as $item) {
            if ($members === null || isset($members[(int)$item->product_id])) {
                $quantity += (int)$item->quantity;
                $subtotal += $item->total;
            }
        }
        return [$quantity, $subtotal];
    }

    /** @return array<int,true> produtos da categoria e das que ficam dentro dela */
    private static function members(int $categoryId): array
    {
        $rows = Db::all('SELECT DISTINCT product_id FROM shop_product_categories WHERE category_id IN (' . implode(',', Catalog::branch($categoryId)) . ')');
        return array_fill_keys(array_map(static fn(object $r): int => (int)$r->product_id, $rows), true);
    }
}
