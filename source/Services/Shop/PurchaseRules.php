<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Limites que a loja põe na compra: valor e peças por pedido, por produto, por forma de pagamento e por estado. */
final class PurchaseRules
{
    /**
     * O que impede de fechar este carrinho. Lista vazia quando está tudo certo.
     *
     * @param list<object> $items itens de Cart::items()
     * @param int $products produtos já com os descontos, sem o cashback usado
     * @return list<string>
     */
    public static function blocks(array $items, int $products): array
    {
        if (!$items) {
            return [];
        }
        $wholesale = Wholesale::active();
        $blocks = [];
        $minimum = Money::parse(Store::setting($wholesale ? 'wholesale.min_total' : 'rules.min_total')) ?? 0;
        if ($products < $minimum) {
            $blocks[] = 'O pedido mínimo é de ' . Money::format($minimum) . '. Faltam ' . Money::format($minimum - $products) . '.';
        }
        $pieces = array_sum(array_map(static fn(object $i): int => (int)$i->quantity, $items));
        $least = (int)Store::setting($wholesale ? 'wholesale.min_items' : 'rules.min_items');
        if ($pieces < $least) {
            $blocks[] = "O pedido mínimo é de {$least} peças. Faltam " . ($least - $pieces) . '.';
        }
        $most = $wholesale ? 0 : (int)Store::setting('rules.max_items');
        if ($most && $pieces > $most) {
            $blocks[] = "Cada pedido leva até {$most} peças. Retire " . ($pieces - $most) . '.';
        }
        $byProduct = [];
        foreach ($items as $item) {
            $byProduct[(int)$item->product_id] = ($byProduct[(int)$item->product_id] ?? 0) + (int)$item->quantity;
        }
        foreach (Db::all('SELECT id, name, min_quantity, max_quantity FROM shop_products WHERE (min_quantity IS NOT NULL OR max_quantity IS NOT NULL) AND id IN (' . implode(',', array_keys($byProduct)) . ') ORDER BY name') as $rule) {
            $quantity = $byProduct[(int)$rule->id];
            if ($quantity < (int)$rule->min_quantity) {
                $blocks[] = "{$rule->name}: leve pelo menos {$rule->min_quantity} peças.";
            }
            // O máximo protege a venda para o consumidor. O revendedor compra em volume.
            if (!$wholesale && $rule->max_quantity && $quantity > (int)$rule->max_quantity) {
                $blocks[] = "{$rule->name}: o limite é de {$rule->max_quantity} por pedido.";
            }
        }
        return $blocks;
    }

    /** Aviso na página do produto. */
    public static function label(object $product): string
    {
        $parts = array_filter([
            (int)$product->min_quantity > 1 ? "mínimo de {$product->min_quantity}" : '',
            $product->max_quantity && !Wholesale::active() ? "máximo de {$product->max_quantity}" : '',
        ]);
        return $parts ? 'Por pedido: ' . implode(' e ', $parts) . '.' : '';
    }

    public static function delivers(string $state): bool
    {
        return !in_array($state, self::blockedStates(), true);
    }

    /** @return list<string> */
    public static function blockedStates(): array
    {
        return array_values(array_filter(explode(',', (string)Store::setting('rules.states_blocked'))));
    }

    /** @return array<string,array{min?:int,max?:int}> limites em centavos por forma de pagamento */
    public static function payments(): array
    {
        return json_decode((string)Store::setting('rules.payments'), true) ?: [];
    }

    public static function accepts(string $payment, int $products): bool
    {
        $rule = self::payments()[$payment] ?? [];
        return $products >= ($rule['min'] ?? 0) && (!isset($rule['max']) || $products <= $rule['max']);
    }

    /** Valor em produtos de um pedido já feito, o mesmo usado no fechamento. */
    public static function products(object $order): int
    {
        return Money::cents($order->subtotal) - Money::cents($order->discount) + Money::cents($order->pix_discount);
    }
}
