<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Quanto vale cada peça de um pedido na hora de devolver.
 *
 * Cada unidade vale o que foi pago por ela: os descontos do pedido são divididos entre as peças que os receberam.
 * A soma das unidades é sempre o que o cliente pagou pelos produtos, centavo por centavo.
 */
final class ReturnMath
{
    /**
     * @param list<object> $items itens de Orders::items()
     * @return array<int,list<array{price:int,base:int,money:int,credit:int}>> item do pedido => unidades, da que custou mais para a que custou menos.
     *     money é dinheiro pago, credit é saldo usado e base é o que conta para o brinde, como no carrinho: sem o saldo, o Pix e o desconto progressivo, e só de peça que participa das promoções. Brinde vale zero.
     */
    public static function units(object $order, array $items): array
    {
        $units = [];
        foreach ($items as $item) {
            for ($i = 0; $i < (int)$item->quantity; $i++) {
                $units[] = ['item' => (int)$item->id, 'variant' => (int)$item->variant_id, 'product' => (int)$item->product_id, 'gift' => (bool)$item->gift, 'promo' => (bool)$item->promo, 'tier' => 0, 'price' => $item->gift ? 0 : Money::cents($item->unit_price), 'money' => $item->gift ? 0 : Money::cents($item->unit_price), 'credit' => 0];
            }
        }
        $promo = Money::cents($order->promo_discount);
        $pix = Money::cents($order->pix_discount);
        $credit = Money::cents($order->credit_used);
        $manual = Money::cents($order->manual_discount);
        self::promo($units, $order, $promo);
        $open = array_keys(array_filter($units, static fn(array $u): bool => $u['promo'])); // a peça fora das promoções não recebeu desconto
        self::cut($units, $open ?: array_keys($units), Money::cents($order->discount) - $promo - $pix - $credit - $manual);
        self::cut($units, array_keys($units), $manual); // o combinado com o vendedor vale para a venda toda
        foreach ($units as $key => $unit) {
            $units[$key]['base'] = $unit['promo'] ? $unit['money'] + $unit['tier'] : 0;
        }
        foreach (self::cut($units, array_keys($units), $credit) as $key => $part) {
            $units[$key]['credit'] = $part;
        }
        self::cut($units, $order->pix_promo && $open ? $open : array_keys($units), $pix);
        $byItem = [];
        foreach ($units as $unit) {
            $byItem[$unit['item']][] = ['price' => $unit['price'], 'base' => $unit['base'], 'money' => $unit['money'], 'credit' => $unit['credit']];
        }
        foreach ($byItem as &$list) {
            // Com uma peça no conjunto e outra igual avulsa, a avulsa sai primeiro: o conjunto continua inteiro.
            usort($list, static fn(array $a, array $b): int => $b['money'] + $b['credit'] <=> $a['money'] + $a['credit']);
        }
        return $byItem;
    }

    /** O desconto de conjunto fica nas peças do conjunto; o progressivo, nas peças da categoria dele. */
    private static function promo(array &$units, object $order, int $promo): void
    {
        $sets = Orders::sets($order);
        $left = $promo;
        $free = array_filter($units, static fn(array $u): bool => !$u['gift']);
        $all = [];
        $label = mb_substr(implode(', ', array_unique(array_column($sets, 'name'))), 0, 160);
        // O pedido guarda os conjuntos formados mesmo quando outro desconto valeu mais. O nome do desconto diz qual foi usado.
        foreach ($sets && $promo && $order->promo_label !== null ? $sets : [] as $set) {
            if (!self::named((string)$order->promo_label, (string)$set['name'], $label)) {
                continue;
            }
            $mine = [];
            for ($n = 0; $n < (int)$set['quantity']; $n++) {
                foreach ($set['pieces'] as $piece) {
                    foreach ($free as $key => $unit) {
                        if ($unit['variant'] === (int)($piece['variant'] ?? 0)) {
                            $mine[] = $key;
                            unset($free[$key]);
                            break;
                        }
                    }
                }
            }
            $all = array_merge($all, $mine);
            if (isset($set['discount'])) {
                $left -= array_sum(self::cut($units, $mine, min($left, (int)$set['discount'])));
            }
        }
        $formed = (bool)$all;
        if (!$all && preg_match('/ de desconto em (.+)$/u', (string)$order->promo_label, $match) && ($category = Db::value('SELECT id FROM shop_categories WHERE name=:n LIMIT 1', ['n' => $match[1]]))) {
            $products = array_column(Db::all('SELECT DISTINCT product_id FROM shop_product_categories WHERE category_id IN (' . implode(',', Catalog::branch((int)$category)) . ')'), 'product_id');
            $all = array_keys(array_filter($units, static fn(array $u): bool => $u['promo'] && in_array($u['product'], array_map('intval', $products), true)));
        }
        $sum = 0;
        foreach ([$all, array_keys(array_filter($units, static fn(array $u): bool => $u['promo'])), array_keys($units)] as $keys) {
            foreach ($keys ? self::cut($units, $keys, $left - $sum) : [] as $key => $part) {
                $units[$key]['tier'] += $formed ? 0 : $part;
                $sum += $part;
            }
        }
    }

    private static function named(string $label, string $name, string $whole): bool
    {
        return $label === $whole || in_array($name, explode(', ', $label), true);
    }

    /** Tira o valor das unidades, na proporção do que cada uma ainda vale. @return array<int,int> quanto saiu de cada uma */
    private static function cut(array &$units, array $keys, int $cents): array
    {
        $parts = self::spread($cents, array_combine($keys, array_map(static fn(int $key): int => $units[$key]['money'], $keys)));
        foreach ($parts as $key => $part) {
            $units[$key]['money'] -= $part;
        }
        return $parts;
    }

    /** Divide sem perder nem criar centavo: os que sobram do arredondamento vão para as maiores frações. */
    public static function spread(int $cents, array $weights): array
    {
        $total = array_sum($weights);
        $cents = max(0, min($cents, $total));
        if (!$cents) {
            return array_map(static fn(): int => 0, $weights);
        }
        $parts = $rest = [];
        foreach ($weights as $key => $weight) {
            $parts[$key] = intdiv($cents * $weight, $total);
            $rest[$key] = $cents * $weight % $total;
        }
        arsort($rest);
        foreach (array_slice(array_keys($rest), 0, $cents - array_sum($parts)) as $key) {
            $parts[$key]++;
        }
        return $parts;
    }
}
