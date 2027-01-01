<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Saída avulsa: peças que deixam o estoque sem venda, com motivo e responsável. Dá para desfazer uma vez. */
final class StockExits
{
    public const REASONS = ['exit_loss', 'exit_exchange', 'exit_use', 'exit_gift', 'exit_other'];

    /** @param array<int,int> $quantities variação => quantidade */
    public static function register(array $quantities, string $reason, string $note, int $userId): int
    {
        if (!in_array($reason, self::REASONS, true)) {
            throw new ShopException('Escolha o motivo da saída.');
        }
        if ($reason === 'exit_other' && $note === '') {
            throw new ShopException('Conte qual foi o motivo na observação.');
        }
        $quantities = array_filter($quantities, static fn(int $quantity): bool => $quantity > 0);
        if (!$quantities) {
            throw new ShopException('Inclua pelo menos uma peça.');
        }
        if (count($quantities) > 200 || max($quantities) > 99999) {
            throw new ShopException('Confira as quantidades: são até 200 itens por saída.');
        }
        return Db::transaction(static function () use ($quantities, $reason, $note, $userId): int {
            $id = Db::insert('shop_stock_exits', ['reason' => $reason, 'note' => $note ?: null, 'user_id' => $userId]);
            if (!Stock::take($quantities, "saída avulsa {$id}", $reason, false, $userId)) {
                throw new ShopException('Não há estoque livre para: ' . implode(', ', self::short($quantities)) . '. Peças reservadas em pedidos não podem sair.');
            }
            foreach (self::variants($quantities) as $variant) {
                Db::insert('shop_stock_exit_items', [
                    'exit_id' => $id, 'variant_id' => $variant->id, 'name' => $variant->name, 'sku' => $variant->sku,
                    'options_label' => Catalog::optionsLabel($variant->options_json) ?: null, 'quantity' => $quantities[(int)$variant->id],
                ]);
            }
            return $id;
        });
    }

    /** Devolve as peças ao estoque. O registro continua na lista, marcado como desfeito. */
    public static function undo(int $id, int $userId): void
    {
        Db::transaction(static function () use ($id, $userId): void {
            $exit = Db::one('SELECT * FROM shop_stock_exits WHERE id=:id FOR UPDATE', ['id' => $id]);
            if (!$exit || $exit->undone_at) {
                throw new ShopException('Esta saída já foi desfeita.');
            }
            $quantities = [];
            foreach (self::items([$id])[$id] ?? [] as $item) {
                if ($item->variant_id) {
                    $quantities[(int)$item->variant_id] = (int)$item->quantity;
                }
            }
            if (!$quantities) {
                throw new ShopException('Os produtos desta saída não existem mais.');
            }
            Stock::restock($quantities, "saída avulsa {$id}", 'exit_undone', $userId);
            Db::update('shop_stock_exits', $id, ['undone_at' => date('Y-m-d H:i:s'), 'undone_by' => $userId]);
        });
    }

    /** @return list<object> */
    public static function rows(int $limit, int $offset): array
    {
        return Db::all("SELECT x.*, CONCAT(u.first_name,' ',u.last_name) author FROM shop_stock_exits x LEFT JOIN users u ON u.id=x.user_id ORDER BY x.id DESC LIMIT {$limit} OFFSET {$offset}");
    }

    /** @param list<int> $ids @return array<int,list<object>> itens por saída */
    public static function items(array $ids): array
    {
        $items = [];
        foreach ($ids ? Db::all('SELECT * FROM shop_stock_exit_items WHERE exit_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY id') : [] as $item) {
            $items[(int)$item->exit_id][] = $item;
        }
        return $items;
    }

    /** @return list<object> */
    private static function variants(array $quantities): array
    {
        return Db::all('SELECT v.id, v.sku, v.options_json, v.stock-v.reserved free, p.name FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.id IN (' . implode(',', array_map('intval', array_keys($quantities))) . ') ORDER BY p.name, v.position');
    }

    /** @return list<string> */
    private static function short(array $quantities): array
    {
        $names = [];
        foreach (self::variants($quantities) as $variant) {
            if ((int)$variant->free < $quantities[(int)$variant->id]) {
                $names[] = "{$variant->sku} (" . max(0, (int)$variant->free) . ' livre)';
            }
        }
        return $names;
    }
}
