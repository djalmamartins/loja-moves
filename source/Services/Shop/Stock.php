<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Estoque único para a loja e os marketplaces.
 *
 * reserve() prende unidades de um pedido não pago, commit() dá baixa quando o
 * pagamento confirma e release() devolve a reserva. Todos exigem transação
 * aberta e travam as variações em ordem de id, para dois pedidos simultâneos
 * não venderem a última peça nem entrarem em deadlock.
 */
final class Stock
{
    /** Motivos de movimento, como aparecem no painel. */
    public const REASONS = [
        'sale' => 'Venda', 'return' => 'Devolução', 'adjust' => 'Ajuste', 'exit_loss' => 'Perda ou avaria', 'exit_exchange' => 'Troca',
        'exit_use' => 'Uso da loja', 'exit_gift' => 'Brinde ou amostra', 'exit_other' => 'Outro motivo', 'exit_undone' => 'Saída desfeita',
    ];

    /** @param array<int,int> $quantities variação => quantidade */
    public static function reserve(array $quantities): void
    {
        foreach (self::lock($quantities) as $variant) {
            if ($variant->stock - $variant->reserved < $quantities[$variant->id]) {
                throw new ShopException('O estoque de um dos itens acabou de mudar. Revise o carrinho.');
            }
        }
        foreach ($quantities as $id => $quantity) {
            Db::run('UPDATE shop_variants SET reserved=reserved+:q WHERE id=:id', ['q' => $quantity, 'id' => $id]);
        }
        self::changed($quantities);
    }

    public static function release(array $quantities): void
    {
        self::lock($quantities);
        foreach ($quantities as $id => $quantity) {
            Db::run('UPDATE shop_variants SET reserved=GREATEST(CAST(reserved AS SIGNED)-:q,0) WHERE id=:id', ['q' => $quantity, 'id' => $id]);
        }
        self::changed($quantities);
    }

    public static function commit(array $quantities, string $reference): void
    {
        self::release($quantities);
        self::move($quantities, -1, 'sale', $reference);
    }

    /** Baixa direta, sem reserva anterior: venda de marketplace ou pagamento que chegou depois do prazo. */
    public static function take(array $quantities, string $reference, string $reason = 'sale', bool $allowNegative = false, ?int $userId = null): bool
    {
        foreach (self::lock($quantities) as $variant) {
            if (!$allowNegative && $variant->stock - $variant->reserved < $quantities[$variant->id]) {
                return false;
            }
        }
        self::move($quantities, -1, $reason, $reference, $userId);
        return true;
    }

    public static function restock(array $quantities, string $reference, string $reason = 'return', ?int $userId = null): void
    {
        self::lock($quantities);
        self::move($quantities, 1, $reason, $reference, $userId);
    }

    public static function adjust(int $variantId, int $newStock, ?int $userId, string $reference = 'painel'): void
    {
        Db::transaction(static function () use ($variantId, $newStock, $userId, $reference): void {
            $variant = self::lock([$variantId => 0])[0] ?? null;
            if (!$variant || (int)$variant->stock === $newStock) {
                return;
            }
            Db::run('UPDATE shop_variants SET stock=:s WHERE id=:id', ['s' => $newStock, 'id' => $variantId]);
            Db::insert('shop_stock_moves', ['variant_id' => $variantId, 'quantity' => $newStock - (int)$variant->stock, 'reason' => 'adjust', 'reference' => $reference, 'user_id' => $userId]);
            self::changed([$variantId => 0]);
        });
    }

    private static function move(array $quantities, int $sign, string $reason, string $reference, ?int $userId = null): void
    {
        foreach ($quantities as $id => $quantity) {
            Db::run('UPDATE shop_variants SET stock=stock+:q WHERE id=:id', ['q' => $sign * $quantity, 'id' => $id]);
            Db::insert('shop_stock_moves', ['variant_id' => $id, 'quantity' => $sign * $quantity, 'reason' => $reason, 'reference' => $reference, 'user_id' => $userId]);
        }
        self::changed($quantities);
    }

    /** @return list<object> */
    private static function lock(array $quantities): array
    {
        if ($quantities === []) {
            return [];
        }
        $ids = array_map('intval', array_keys($quantities));
        sort($ids);
        $variants = Db::all('SELECT id, stock, reserved FROM shop_variants WHERE id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE');
        if (count($variants) !== count($ids)) {
            throw new ShopException('Um dos itens não está mais à venda.');
        }
        return $variants;
    }

    private static function changed(array $quantities): void
    {
        foreach (array_keys($quantities) as $id) {
            if (Db::value('SELECT 1 FROM shop_channel_listings WHERE variant_id=:v AND external_id IS NOT NULL LIMIT 1', ['v' => $id])) {
                Jobs::push('channel.sync', ['variant_id' => (int)$id], "channel.sync:{$id}");
            }
        }
    }
}
