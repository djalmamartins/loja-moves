<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Kits: produtos vendidos juntos com desconto. O desconto vem do que está no carrinho, em Promotions. */
final class Bundles
{
    /** @return list<object> kits que dá para comprar agora, com as peças e o preço */
    public static function available(?int $productId = null, int $limit = 60): array
    {
        if (self::closed()) {
            return [];
        }
        $rows = Db::all(
            'SELECT b.* FROM shop_bundles b WHERE b.active=1' . ($productId ? ' AND EXISTS (SELECT 1 FROM shop_bundle_items i WHERE i.bundle_id=b.id AND i.product_id=:p)' : '') . ' ORDER BY b.id DESC LIMIT ' . $limit,
            $productId ? ['p' => $productId] : []
        );
        return array_values(array_filter(array_map(self::hydrate(...), $rows)));
    }

    public static function find(string $slug): ?object
    {
        $row = self::closed() ? null : Db::one('SELECT * FROM shop_bundles WHERE slug=:s AND active=1', ['s' => $slug]);
        return $row ? self::hydrate($row) : null;
    }

    public static function any(): bool
    {
        return !self::closed() && Db::value(
            "SELECT 1 FROM shop_bundles b WHERE b.active=1 AND NOT EXISTS (SELECT 1 FROM shop_bundle_items i JOIN shop_products p ON p.id=i.product_id WHERE i.bundle_id=b.id
             AND (p.status<>'active' OR NOT EXISTS (SELECT 1 FROM shop_variants v WHERE v.product_id=p.id AND v.active=1 AND v.stock>v.reserved))) LIMIT 1"
        );
    }

    /** O desconto de kit é do varejo. */
    private static function closed(): bool
    {
        return Wholesale::active() || Wholesale::hidden();
    }

    /** Põe no carrinho uma peça de cada produto do kit, ou nenhuma. @param array<int|string,mixed> $chosen produto => variação */
    public static function addToCart(int $bundleId, array $chosen, Cart $cart): void
    {
        $row = self::closed() ? null : Db::one('SELECT * FROM shop_bundles WHERE id=:id AND active=1', ['id' => $bundleId]);
        $bundle = $row ? self::hydrate($row) : null;
        if (!$bundle) {
            throw new ShopException('Este kit não está mais disponível.');
        }
        $variants = [];
        foreach ($bundle->products as $product) {
            $id = (int)(is_scalar($chosen[$product->id] ?? null) ? $chosen[$product->id] : 0);
            if (!in_array($id, array_map(static fn(object $v): int => (int)$v->id, $product->variants), true)) {
                throw new ShopException("Escolha uma opção de {$product->name}.");
            }
            $variants[$id] = $product->name;
        }
        $cart->addTogether($variants);
    }

    /** Null quando alguma peça saiu de linha ou esgotou: um kit incompleto não é oferecido. */
    private static function hydrate(object $bundle): ?object
    {
        $bundle->products = [];
        foreach (Db::all('SELECT product_id FROM shop_bundle_items WHERE bundle_id=:b ORDER BY position, product_id', ['b' => $bundle->id]) as $item) {
            $product = Catalog::productById((int)$item->product_id, true);
            if ($product->status !== 'active' || !array_filter($product->variants, static fn(object $v): bool => $v->available > 0)) {
                return null;
            }
            $bundle->products[] = $product;
        }
        if (count($bundle->products) < 2) {
            return null;
        }
        $bundle->full = array_sum(array_map(static fn(object $p): int => Money::cents(self::first($p)->price), $bundle->products));
        $bundle->price = $bundle->full - Money::percent($bundle->full, $bundle->percent);
        return $bundle;
    }

    /** Variação que aparece escolhida: a primeira com estoque. */
    public static function first(object $product): object
    {
        foreach ($product->variants as $variant) {
            if ($variant->available > 0) {
                return $variant;
            }
        }
        return $product->variants[0];
    }
}
