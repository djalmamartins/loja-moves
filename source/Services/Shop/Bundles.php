<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Kits: produtos vendidos juntos com desconto. O desconto vem do que está no carrinho, em Promotions.
 *
 * Há dois tipos. No kit pronto a loja escolhe os produtos. No conjunto montado pelo cliente a loja escolhe
 * as partes, cada uma ligada a uma categoria, e o cliente escolhe a peça. Nele, "slots" vem preenchido.
 */
final class Bundles
{
    /** Quantas peças a página mostra em cada parte. */
    public const CHOICES = 60;
    /** Fotos por cor numa página. Acima disso, a foto da peça não acompanha a cor. */
    private const PHOTOS = 400;

    /** @return list<object> kits que dá para comprar agora, com as peças e o preço */
    public static function available(?int $productId = null, int $limit = 60): array
    {
        if (self::closed()) {
            return [];
        }
        $mine = $productId ? array_map(static fn(object $r): int => (int)$r->category_id, Db::all('SELECT category_id FROM shop_product_categories WHERE product_id=:p', ['p' => $productId])) : [];
        $found = [];
        $rows = Db::all(
            'SELECT b.* FROM shop_bundles b WHERE b.active=1' . ($productId ? ' AND (EXISTS (SELECT 1 FROM shop_bundle_items i WHERE i.bundle_id=b.id AND i.product_id=:p) OR EXISTS (SELECT 1 FROM shop_bundle_slots s WHERE s.bundle_id=b.id))' : '') . ' ORDER BY b.id DESC',
            $productId ? ['p' => $productId] : []
        );
        foreach ($rows as $row) {
            $slots = $productId ? self::slots((int)$row->id) : [];
            if ($slots && !array_filter($slots, static fn(object $s): bool => (bool)array_intersect($s->categories, $mine))) {
                continue;
            }
            if ($bundle = self::hydrate($row)) {
                $found[] = $bundle;
            }
            if (count($found) >= $limit) {
                break;
            }
        }
        return $found;
    }

    /** Com $full, as peças de cada parte vêm com fotos, tamanhos e cores. $keep são produtos que não podem ficar de fora da lista. */
    public static function find(string $slug, bool $full = false, array $keep = []): ?object
    {
        $row = self::closed() ? null : Db::one('SELECT * FROM shop_bundles WHERE slug=:s AND active=1', ['s' => $slug]);
        return $row ? self::hydrate($row, $full, $keep) : null;
    }

    public static function any(): bool
    {
        if (self::closed()) {
            return false;
        }
        $ready = Db::value(
            "SELECT 1 FROM shop_bundles b WHERE b.active=1 AND EXISTS (SELECT 1 FROM shop_bundle_items i WHERE i.bundle_id=b.id)
             AND NOT EXISTS (SELECT 1 FROM shop_bundle_items i JOIN shop_products p ON p.id=i.product_id WHERE i.bundle_id=b.id
             AND (p.status<>'active' OR NOT EXISTS (SELECT 1 FROM shop_variants v WHERE v.product_id=p.id AND v.active=1 AND v.stock>v.reserved))) LIMIT 1"
        );
        if ($ready) {
            return true;
        }
        foreach (Db::all('SELECT * FROM shop_bundles b WHERE active=1 AND EXISTS (SELECT 1 FROM shop_bundle_slots s WHERE s.bundle_id=b.id)') as $row) {
            if (self::hydrate($row)) {
                return true;
            }
        }
        return false;
    }

    /** O desconto de kit é do varejo. */
    private static function closed(): bool
    {
        return Wholesale::active() || Wholesale::hidden();
    }

    /** @return list<object> partes do conjunto, cada uma com as categorias que aceita; a que perdeu a categoria não aceita nada */
    public static function slots(int $bundleId): array
    {
        $slots = Db::all('SELECT s.*, c.name category FROM shop_bundle_slots s LEFT JOIN shop_categories c ON c.id=s.category_id WHERE s.bundle_id=:b ORDER BY s.position, s.id', ['b' => $bundleId]);
        foreach ($slots as $slot) {
            $slot->categories = $slot->category_id ? Catalog::branch((int)$slot->category_id) : [];
        }
        return $slots;
    }

    /**
     * Põe no carrinho uma peça de cada produto ou de cada parte, ou nenhuma.
     *
     * @param array<int|string,mixed> $chosen produto => variação no kit pronto, parte => variação no conjunto montado
     * @param array<int|string,mixed> $picked parte => produto marcado, para dizer o que ainda falta escolher
     * @param list<int> $replace variações que saem do carrinho para estas entrarem no lugar
     */
    public static function addToCart(int $bundleId, array $chosen, Cart $cart, array $picked = [], array $replace = []): void
    {
        $row = self::closed() ? null : Db::one('SELECT * FROM shop_bundles WHERE id=:id AND active=1', ['id' => $bundleId]);
        $slots = $row ? self::slots($bundleId) : [];
        $number = static fn(mixed $value): int => is_scalar($value) ? (int)$value : 0;
        $pieces = [];
        foreach ($slots as $slot) {
            $piece = $slot->categories ? Db::one(
                "SELECT v.id, p.name FROM shop_variants v JOIN shop_products p ON p.id=v.product_id AND p.status='active' WHERE v.id=:v AND v.active=1
                 AND EXISTS (SELECT 1 FROM shop_product_categories c WHERE c.product_id=p.id AND c.category_id IN (" . implode(',', $slot->categories) . '))',
                ['v' => $number($chosen[$slot->id] ?? null)]
            ) : null;
            $pieces[] = $piece ? [(int)$piece->id, $piece->name] : throw new ShopException(self::missing($slot, $number($picked[$slot->id] ?? null)));
        }
        if (count($pieces) < 2) {
            $bundle = $row && !$slots ? self::hydrate($row) : null;
            if (!$bundle) {
                throw new ShopException('Este kit não está mais disponível.');
            }
            $pieces = [];
            foreach ($bundle->products as $product) {
                $id = $number($chosen[$product->id] ?? null);
                if (!in_array($id, array_map(static fn(object $v): int => (int)$v->id, $product->variants), true)) {
                    throw new ShopException('Falta escolher ' . self::optionNames($product->variants) . " de {$product->name}.");
                }
                $pieces[] = [$id, $product->name];
            }
        }
        $cart->addTogether($pieces, $replace);
    }

    private static function missing(object $slot, int $productId): string
    {
        $product = $productId ? Db::one("SELECT name FROM shop_products WHERE id=:p AND status='active'", ['p' => $productId]) : null;
        if (!$product) {
            return "Falta escolher uma peça em {$slot->label}.";
        }
        $variants = Db::all('SELECT options_json FROM shop_variants WHERE product_id=:p AND active=1', ['p' => $productId]);
        foreach ($variants as $variant) {
            $variant->options = json_decode($variant->options_json, true) ?: [];
        }
        return 'Falta escolher ' . self::optionNames($variants) . " de {$product->name}.";
    }

    /** "tamanho e cor", conforme as variações que o produto tem. */
    private static function optionNames(array $variants): string
    {
        $names = array_map('mb_strtolower', array_map('strval', array_keys(array_merge(...array_map(static fn(object $v): array => $v->options, $variants) ?: [[]]))));
        $last = array_pop($names);
        return $last === null ? 'a opção' : ($names ? implode(', ', $names) . ' e ' : '') . $last;
    }

    /** Null quando alguma peça saiu de linha ou esgotou: um kit incompleto não é oferecido. */
    private static function hydrate(object $bundle, bool $full = false, array $keep = []): ?object
    {
        $bundle->products = [];
        $bundle->slots = self::slots((int)$bundle->id);
        if ($bundle->slots) {
            $bundle->full = 0;
            foreach ($bundle->slots as $slot) {
                $slot->products = self::choices($slot->categories, $keep);
                if (!$slot->products) {
                    return null;
                }
                $bundle->full += min(array_map(static fn(object $p): int => Money::cents($p->price), $slot->products));
            }
            if ($full) {
                self::details($bundle->slots);
            }
        } else {
            foreach (Db::all('SELECT product_id FROM shop_bundle_items WHERE bundle_id=:b ORDER BY position, product_id', ['b' => $bundle->id]) as $item) {
                $product = Catalog::productById((int)$item->product_id, true);
                if ($product->status !== 'active' || !array_filter($product->variants, static fn(object $v): bool => $v->available > 0)) {
                    return null;
                }
                $bundle->products[] = $product;
            }
            $bundle->full = array_sum(array_map(static fn(object $p): int => Money::cents(self::first($p)->price), $bundle->products));
        }
        if (count($bundle->slots ?: $bundle->products) < 2) {
            return null;
        }
        $bundle->price = $bundle->full - Money::percent($bundle->full, $bundle->percent);
        return $bundle;
    }

    /** Produtos à venda e com estoque nas categorias, com o menor preço e a primeira foto. */
    public static function choices(array $categories, array $keep = []): array
    {
        if (!$categories) {
            return [];
        }
        $first = implode(',', array_map('intval', $keep)) ?: '0';
        return Db::all(
            "SELECT p.id, p.name, p.slug, MIN(v.price) price, MAX(v.price) price_max, (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY position, id LIMIT 1) image
             FROM shop_products p JOIN " . Campaigns::offers() . " v ON v.product_id=p.id AND v.active=1 AND v.stock>v.reserved
             WHERE p.status='active' AND EXISTS (SELECT 1 FROM shop_product_categories c WHERE c.product_id=p.id AND c.category_id IN (" . implode(',', $categories) . "))
             GROUP BY p.id, p.name, p.slug, p.featured ORDER BY (p.id IN ({$first})) DESC, p.featured DESC, p.id DESC LIMIT " . self::CHOICES
        );
    }

    /** Variações, opções na ordem da loja e foto de cada cor, numa consulta só para todas as peças. */
    private static function details(array $slots): void
    {
        $ids = array_unique(array_merge(...array_map(static fn(object $s): array => array_map(static fn(object $p): int => (int)$p->id, $s->products), $slots)));
        $in = implode(',', $ids);
        $variants = $photos = [];
        foreach (Db::all('SELECT * FROM ' . Campaigns::offers() . " v WHERE v.product_id IN ({$in}) AND v.active=1 ORDER BY v.position, v.id") as $variant) {
            $variants[(int)$variant->product_id][] = (object)[
                'id' => (int)$variant->id, 'options' => array_map('strval', json_decode($variant->options_json, true) ?: []), 'cents' => Money::cents($variant->price),
                'available' => max(0, (int)$variant->stock - (int)$variant->reserved),
            ];
        }
        $rows = Db::all("SELECT product_id, option_value, path FROM shop_product_images WHERE product_id IN ({$in}) AND option_value IS NOT NULL AND option_value<>'' ORDER BY position DESC, id DESC");
        foreach (count($rows) <= self::PHOTOS ? $rows : [] as $row) {
            $photos[(int)$row->product_id][$row->option_value] = $row->path;
        }
        foreach ($slots as $slot) {
            foreach ($slot->products as $product) {
                $product->variants = $variants[(int)$product->id];
                $product->photos = $photos[(int)$product->id] ?? [];
                $product->choices = [];
                foreach ($product->variants as $variant) {
                    foreach ($variant->options as $name => $value) {
                        $product->choices[$name][$value] = $value;
                    }
                }
                foreach ($product->choices as $name => $values) {
                    $product->choices[$name] = Catalog::sortOptions((string)$name, array_values($values));
                }
            }
        }
    }

    /**
     * O que já vem marcado na página: as peças de onde o cliente veio ou as que ele quer trocar.
     *
     * @param list<int> $products
     * @param list<int> $variants
     * @return array<int,array{product:int,variant:int}> parte (ou produto, no kit pronto) => escolha
     */
    public static function chosen(object $bundle, array $products, array $variants): array
    {
        $chosen = [];
        foreach ($bundle->slots as $slot) {
            foreach ($variants as $key => $id) {
                foreach ($slot->products as $product) {
                    if (in_array($id, array_map(static fn(object $v): int => $v->id, $product->variants), true)) {
                        $chosen[(int)$slot->id] = ['product' => (int)$product->id, 'variant' => $id];
                        unset($variants[$key]);
                        continue 3;
                    }
                }
            }
            foreach ($products as $key => $id) {
                if (in_array($id, array_map(static fn(object $p): int => (int)$p->id, $slot->products), true)) {
                    $chosen[(int)$slot->id] = ['product' => $id, 'variant' => 0];
                    unset($products[$key]);
                    break;
                }
            }
        }
        foreach ($bundle->products as $product) {
            foreach ($product->variants as $variant) {
                if (in_array((int)$variant->id, $variants, true)) {
                    $chosen[(int)$product->id] = ['product' => (int)$product->id, 'variant' => (int)$variant->id];
                }
            }
        }
        return $chosen;
    }

    /** Variação que dá o preço inicial: a primeira com estoque. */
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
