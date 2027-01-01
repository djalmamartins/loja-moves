<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Descontos automáticos do carrinho: kits e desconto progressivo.
 *
 * Os dois não somam. Vale o que der o maior desconto, para uma promoção não
 * empilhar na outra sem o lojista perceber. O cupom e o Pix incidem sobre o que sobra.
 * O que está em Exclusions não recebe desconto nem ajuda a atingir uma regra.
 */
final class Promotions
{
    /**
     * @param list<object> $items itens de Cart::items()
     * @return array{discount:int,label:?string,tier:?int,sets:list<array>} tier é a regra de desconto progressivo que valeu; sets são os kits formados pelo carrinho, mesmo quando outro desconto vale mais
     */
    public static function best(array $items): array
    {
        $kits = self::kits($items);
        $tier = self::tier($items);
        return ($kits['discount'] >= $tier['discount'] ? $kits + ['tier' => null] : $tier) + ['sets' => $kits['sets']];
    }

    /**
     * Cada unidade entra em um kit só. Os kits de maior porcentagem são montados primeiro, com as peças mais caras.
     *
     * Quando uma peça serve em mais de uma parte, começar pelas mais caras pode fechar menos conjuntos do que dava.
     * Por isso há outra conta, que guarda essas peças para o fim, e o cliente fica com a melhor.
     */
    private static function kits(array $items): array
    {
        $bundles = $items ? self::bundles() : [];
        // Entre contas iguais fica a primeira, em que o par de um modelo completo aparece com o nome do modelo.
        $named = $bundles;
        uasort($named, static fn(object $a, object $b): int => [(float)$b->percent, $b->whole] <=> [(float)$a->percent, $a->whole]);
        $best = null;
        foreach ($named === $bundles ? [$bundles] : [$named, $bundles] as $order) {
            foreach ([false, true] as $scarceFirst) {
                $sets = self::assemble($items, $order, $scarceFirst);
                $best = !$best || $sets['discount'] > $best['discount'] ? $sets : $best;
            }
        }
        return $best;
    }

    /**
     * Unidades de peças vendidas só no conjunto que estão no carrinho sem as outras partes.
     *
     * @param list<object> $items
     * @return array<int,?object> variação => o conjunto dela, com name e slug, ou null se ele saiu da loja
     */
    public static function loose(array $items): array
    {
        $only = array_filter($items, static fn(object $i): bool => $i->status === 'set');
        if (!$only) {
            return [];
        }
        $products = array_fill_keys(array_map(static fn(object $i): int => (int)$i->product_id, $only), null);
        $units = [];
        foreach ($items as $item) {
            array_push($units, ...array_fill(0, (int)$item->quantity, $item));
        }
        foreach (array_filter(self::bundles(), static fn(object $b): bool => (bool)$b->whole) as $bundle) {
            $mine = array_intersect_key($products, array_replace(...$bundle->parts));
            if (!$mine) {
                continue;
            }
            foreach (array_keys($mine) as $id) {
                $products[$id] ??= $bundle;
            }
            while ($picked = self::match($units, $bundle)) {
                $units = array_diff_key($units, array_flip($picked));
            }
        }
        $loose = [];
        foreach ($units as $unit) {
            if ($unit->status === 'set') {
                $loose[(int)$unit->variant_id] = $products[(int)$unit->product_id];
            }
        }
        return $loose;
    }

    private static function assemble(array $items, array $bundles, bool $scarceFirst): array
    {
        $discount = 0;
        $names = $sets = [];
        $units = [];
        foreach ($bundles ? $items : [] as $item) {
            for ($i = 0; $i < (int)$item->quantity; $i++) {
                $units[] = $item;
            }
        }
        foreach ($bundles as $bundle) {
            $fits = static fn(object $unit): int => $scarceFirst ? count(array_filter($bundle->parts, static fn(array $products): bool => isset($products[(int)$unit->product_id]))) : 0;
            uasort($units, static fn(object $a, object $b): int => [$fits($a), $b->unit] <=> [$fits($b), $a->unit]);
            while ($picked = self::match($units, $bundle)) {
                $pieces = array_map(static fn(int $key): object => $units[$key], $picked);
                $units = array_diff_key($units, array_flip($picked));
                $cut = Money::percent(array_sum(array_column($pieces, 'unit')), $bundle->percent);
                if ($cut) {
                    $discount += $cut;
                    $names[$bundle->name] = true;
                }
                $key = $bundle->id . ':' . implode(',', array_column($pieces, 'variant_id'));
                $sets[$key] ??= ['name' => $bundle->name, 'slug' => $bundle->slug, 'quantity' => 0, 'discount' => 0, 'pieces' => array_map(static fn(object $p): array => ['variant' => (int)$p->variant_id, 'name' => $p->name, 'options' => $p->options_label], $pieces)];
                $sets[$key]['quantity']++;
                $sets[$key]['discount'] += $cut;
            }
        }
        return ['discount' => $discount, 'label' => $names ? mb_substr(implode(', ', array_keys($names)), 0, 160) : null, 'sets' => array_values($sets)];
    }

    /** @return array<int,object> kits ligados; parts diz, para cada peça, quais produtos servem */
    private static function bundles(): array
    {
        $bundles = [];
        foreach (Db::all('SELECT b.id, b.name, b.slug, b.percent, b.whole, b.match_option, i.product_id FROM shop_bundles b LEFT JOIN shop_bundle_items i ON i.bundle_id=b.id WHERE b.active=1 ORDER BY b.percent DESC, b.id, i.position, i.product_id') as $row) {
            $bundles[(int)$row->id] ??= (object)['id' => (int)$row->id, 'name' => $row->name, 'slug' => $row->slug, 'percent' => $row->percent, 'whole' => (int)$row->whole, 'match' => $row->whole ? (string)$row->match_option : '', 'parts' => []];
            if ($row->product_id) {
                $bundles[(int)$row->id]->parts[] = [(int)$row->product_id => true];
            }
        }
        $out = $bundles ? Exclusions::products() : [];
        foreach ($out ? $bundles : [] as $bundle) {
            // O kit com uma peça fora das promoções continua sendo um kit, sem desconto.
            $bundle->percent = array_filter($bundle->parts, static fn(array $part): bool => (bool)array_intersect_key($part, $out)) ? '0.00' : $bundle->percent;
        }
        $members = [];
        foreach ($bundles ? Db::all('SELECT s.bundle_id, s.category_id FROM shop_bundle_slots s JOIN shop_bundles b ON b.id=s.bundle_id AND b.active=1 ORDER BY s.bundle_id, s.position, s.id') : [] as $slot) {
            // Parte sem categoria não aceita nada: o conjunto deixa de se formar, em vez de valer com menos peças.
            $bundles[(int)$slot->bundle_id]->parts[] = $slot->category_id ? array_diff_key($members[(int)$slot->category_id] ??= self::members((int)$slot->category_id), (float)$bundles[(int)$slot->bundle_id]->percent ? $out : []) : [];
        }
        return array_filter($bundles, static fn(object $b): bool => count($b->parts) > 1);
    }

    /** No modelo completo, as peças formam o conjunto quando são da mesma cor, ou da opção em comum que a loja escolheu. */
    private static function match(array $units, object $bundle): array
    {
        if ($bundle->match === '') {
            return self::pick($units, $bundle->parts);
        }
        $values = array_map(static fn(object $u): string => (string)((json_decode((string)$u->options_json, true) ?: [])[$bundle->match] ?? ''), $units);
        foreach (array_unique($values) as $value) {
            if ($picked = self::pick(array_filter($units, static fn(int $key): bool => $values[$key] === $value || $values[$key] === '', ARRAY_FILTER_USE_KEY), $bundle->parts)) {
                return $picked;
            }
        }
        return [];
    }

    /**
     * Uma unidade para cada parte, na ordem em que vieram. Uma peça que serve em duas partes cede o lugar quando
     * isso completa o conjunto.
     *
     * @return list<int> chaves de $units, na ordem das partes; vazio quando não dá para completar
     */
    private static function pick(array $units, array $parts): array
    {
        $taken = [];
        $seat = static function (int $key, array &$seen) use (&$seat, &$taken, $units, $parts): bool {
            foreach ($parts as $part => $products) {
                if (isset($seen[$part]) || !isset($products[(int)$units[$key]->product_id])) {
                    continue;
                }
                $seen[$part] = true;
                if (!isset($taken[$part]) || $seat($taken[$part], $seen)) {
                    $taken[$part] = $key;
                    return true;
                }
            }
            return false;
        };
        foreach (array_keys($units) as $key) {
            $seen = [];
            if ($seat($key, $seen) && count($taken) === count($parts)) {
                ksort($taken);
                return array_values($taken);
            }
        }
        return [];
    }

    private static function tier(array $items): array
    {
        $best = ['discount' => 0, 'label' => null, 'tier' => null];
        foreach (self::tiers() as $tier) {
            [$quantity, $subtotal] = self::reach($tier, $items);
            $reached = $tier->kind === 'quantity' ? $quantity >= (int)$tier->minimum : $subtotal >= Money::cents($tier->minimum);
            $discount = $reached ? self::cut($tier, $subtotal) : 0;
            if ($discount > $best['discount']) {
                $best = ['discount' => $discount, 'label' => self::gain($tier) . ' de desconto' . self::where($tier), 'tier' => (int)$tier->id];
            }
        }
        return $best;
    }

    /** Quanto a regra tira deste valor. */
    private static function cut(object $tier, int $subtotal): int
    {
        return $tier->amount === null ? Money::percent($subtotal, $tier->percent) : min($subtotal, Money::cents($tier->amount));
    }

    public static function gain(object $tier): string
    {
        return $tier->amount === null ? self::percentLabel($tier->percent) : Money::format(Money::cents($tier->amount));
    }

    /** O desconto por valor na loja toda, que aparece na barra de metas. As outras regras ficam na frase de hint(). */
    private static function isGoal(object $tier): bool
    {
        return $tier->kind === 'subtotal' && $tier->category_id === null;
    }

    /**
     * @param array $promo resultado de best() para o mesmo carrinho
     * @return list<array> metas de desconto, no formato de Goals
     */
    public static function goals(int $subtotal, array $promo): array
    {
        $tiers = array_filter(self::tiers(), self::isGoal(...));
        $goals = [];
        foreach ($tiers as $tier) {
            $minimum = Money::cents($tier->minimum);
            if ($minimum <= $subtotal) {
                $over = (int)$tier->id !== $promo['tier'];
            } else {
                // Só é meta o que melhora a compra: fica de fora o que não passa do desconto de agora nem de outra regra que já valeria.
                $others = array_map(static fn(object $t): int => $t !== $tier && Money::cents($t->minimum) <= $minimum ? self::cut($t, $minimum) : 0, $tiers);
                $over = self::cut($tier, $minimum) <= max($promo['discount'], ...array_values($others));
            }
            $goals[] = Goals::goal("discount:{$tier->id}", 'discount', self::gain($tier) . ' de desconto', $minimum, $subtotal, $over);
        }
        return $goals;
    }

    /** O que falta para o próximo desconto por peças ou por categoria melhor que o atual. Null quando não há nenhum ao alcance. */
    public static function hint(array $items, int $current): ?string
    {
        $nearest = null;
        foreach (self::tiers() as $tier) {
            [$quantity, $subtotal] = self::reach($tier, $items);
            if (!$quantity || self::isGoal($tier)) {
                continue;
            }
            $progress = $tier->kind === 'quantity' ? $quantity / (int)$tier->minimum : $subtotal / Money::cents($tier->minimum);
            $missing = $tier->kind === 'quantity' ? (int)$tier->minimum - $quantity : Money::cents($tier->minimum) - $subtotal;
            if ($missing <= 0 || self::cut($tier, $subtotal) <= $current || ($nearest && $progress <= $nearest[0])) {
                continue;
            }
            $more = $tier->kind === 'subtotal' ? Money::format($missing) : ($missing === 1 ? '1 peça' : "{$missing} peças");
            $nearest = [$progress, "Leve mais {$more}" . self::where($tier) . ' e ganhe ' . self::gain($tier) . ' de desconto.'];
        }
        return $nearest[1] ?? null;
    }

    /** @return list<string> regras de desconto progressivo que valem para o produto */
    public static function rules(int $productId): array
    {
        $rules = [];
        if (Wholesale::active() || Wholesale::hidden() || Exclusions::has($productId)) {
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
        return "Leve {$from}" . self::where($tier) . ' e ganhe ' . self::gain($tier) . ($tier->amount === null ? '' : ' de desconto');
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
        foreach (Exclusions::open($items) as $item) {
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
