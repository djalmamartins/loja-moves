<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Kits: produtos vendidos juntos com desconto. O desconto vem do que está no carrinho, em Promotions.
 *
 * Há dois tipos. No kit pronto a loja escolhe os produtos. No conjunto montado pelo cliente a loja escolhe
 * as partes, cada uma ligada a uma categoria, e o cliente escolhe a peça. Nele, "slots" vem preenchido.
 *
 * O modelo completo ("whole") é um kit pronto vendido como um produto só, com fotos próprias: a cor, ou outra
 * opção em comum, vale para todas as peças, e o resto se escolhe peça por peça.
 */
final class Bundles
{
    /** Quantas peças a página mostra em cada parte. */
    public const CHOICES = 60;
    /** Fotos por cor numa página. Acima disso, a foto da peça não acompanha a cor. */
    private const PHOTOS = 400;

    /**
     * @param ?bool $whole só os modelos completos, ou só os outros kits
     * @param bool $out traz também, no fim, os modelos completos esgotados
     * @return list<object> kits que dá para comprar agora, com as peças e o preço
     */
    public static function available(?int $productId = null, int $limit = 60, ?bool $whole = null, bool $out = false): array
    {
        if (self::closed()) {
            return [];
        }
        $mine = $productId ? array_map(static fn(object $r): int => (int)$r->category_id, Db::all('SELECT category_id FROM shop_product_categories WHERE product_id=:p', ['p' => $productId])) : [];
        $rows = Db::all(
            'SELECT b.* FROM shop_bundles b WHERE b.active=1' . ($productId ? ' AND (EXISTS (SELECT 1 FROM shop_bundle_items i WHERE i.bundle_id=b.id AND i.product_id=:p) OR EXISTS (SELECT 1 FROM shop_bundle_slots s WHERE s.bundle_id=b.id))' : '') . ($whole === null ? '' : ' AND b.whole=' . (int)$whole) . ' ORDER BY b.id DESC',
            $productId ? ['p' => $productId] : []
        );
        return self::ready($rows, $limit, $mine, $productId, $out);
    }

    /**
     * Os modelos completos de uma categoria, com todas as peças dentro dela, ou os que têm as palavras da busca no nome.
     * Os esgotados vêm no fim. Sem categoria e sem busca, os que têm peça vendida só no conjunto, que não apareceria na loja de outro jeito.
     *
     * @return list<object>
     */
    public static function wholes(?int $categoryId, string $search = '', int $limit = 60): array
    {
        if (self::closed()) {
            return [];
        }
        $where = $params = [];
        if ($categoryId) {
            $branch = implode(',', Catalog::branch($categoryId));
            $where[] = "NOT EXISTS (SELECT 1 FROM shop_bundle_items i WHERE i.bundle_id=b.id AND NOT EXISTS (SELECT 1 FROM shop_product_categories c WHERE c.product_id=i.product_id AND c.category_id IN ({$branch})))";
        }
        foreach ($search === '' ? [] : array_slice(preg_split('/\s+/u', $search), 0, 6) as $i => $word) {
            $where[] = "b.name LIKE :w{$i}";
            $params["w{$i}"] = '%' . addcslashes($word, '%_\\') . '%';
        }
        $where = $where ?: ["EXISTS (SELECT 1 FROM shop_bundle_items i JOIN shop_products p ON p.id=i.product_id AND p.status='set' WHERE i.bundle_id=b.id)"];
        return self::ready(Db::all('SELECT b.* FROM shop_bundles b WHERE b.active=1 AND b.whole=1 AND ' . implode(' AND ', $where) . ' ORDER BY b.id DESC', $params), $limit, out: true);
    }

    /** @return array<string,list<string>> parte => opções sem estoque, para o lojista; ['tudo'] quando não sobrou nenhuma */
    public static function shortage(int $bundleId): array
    {
        $parts = [];
        foreach (Db::all(
            'SELECT i.product_id, COALESCE(i.label, p.name) label, v.options_json, v.stock>v.reserved available FROM shop_bundle_items i JOIN shop_products p ON p.id=i.product_id JOIN shop_variants v ON v.product_id=p.id AND v.active=1 WHERE i.bundle_id=:b ORDER BY i.position, v.position, v.id',
            ['b' => $bundleId]
        ) as $row) {
            $parts[(int)$row->product_id] ??= ['label' => $row->label, 'gone' => [], 'left' => 0];
            if ($row->available) {
                $parts[(int)$row->product_id]['left']++;
            } else {
                $parts[(int)$row->product_id]['gone'][] = Catalog::optionsLabel($row->options_json);
            }
        }
        $gone = [];
        foreach ($parts as $part) {
            if ($part['gone']) {
                $gone[$part['label']] = $part['left'] ? $part['gone'] : ['tudo'];
            }
        }
        return $gone;
    }

    /** A falta numa frase: "Parte de baixo: Verde / P, Verde / M". */
    public static function shortageLabel(array $shortage, int $limit = 8): string
    {
        return implode('. ', array_map(
            static fn(string $label, array $gone): string => "{$label}: " . implode(', ', array_slice($gone, 0, $limit)) . (count($gone) > $limit ? ' e mais ' . (count($gone) - $limit) : ''),
            array_keys($shortage),
            $shortage
        ));
    }

    /** O conjunto de uma peça que não se vende sozinha: o endereço da peça leva para ele. */
    public static function slugOf(string $product): ?string
    {
        return Db::value(
            "SELECT b.slug FROM shop_products p JOIN shop_bundle_items i ON i.product_id=p.id JOIN shop_bundles b ON b.id=i.bundle_id AND b.active=1 AND b.whole=1 WHERE p.slug=:s AND p.status='set' ORDER BY b.id DESC LIMIT 1",
            ['s' => $product]
        ) ?: null;
    }

    /** Peça vendida só no conjunto que ficou sem nenhum volta a ser rascunho, em vez de sumir sem explicação. */
    public static function release(): void
    {
        Db::run("UPDATE shop_products p SET p.status='draft' WHERE p.status='set' AND NOT EXISTS (SELECT 1 FROM shop_bundle_items i JOIN shop_bundles b ON b.id=i.bundle_id AND b.whole=1 WHERE i.product_id=p.id)");
    }

    /** @return list<object> os que dá para comprar e, com $out, os esgotados depois. Uma peça que está em vários kits é lida uma vez só. */
    private static function ready(array $rows, int $limit, array $mine = [], ?int $productId = null, bool $out = false): array
    {
        $found = $gone = $read = [];
        foreach ($rows as $row) {
            $slots = $productId ? self::slots((int)$row->id) : [];
            if ($slots && !array_filter($slots, static fn(object $s): bool => (bool)array_intersect($s->categories, $mine))) {
                continue;
            }
            if ($bundle = self::hydrate($row, read: $read)) {
                // Na página de uma peça fora das promoções, não convida para um desconto que ela não recebe.
                if ($slots && (float)$bundle->percent && Exclusions::has((int)$productId)) {
                    continue;
                }
                if ($bundle->out) {
                    $gone[] = $bundle;
                } else {
                    $found[] = $bundle;
                }
            }
            if (count($found) >= $limit) {
                break;
            }
        }
        return array_slice([...$found, ...($out ? $gone : [])], 0, $limit);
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
            "SELECT 1 FROM shop_bundles b WHERE b.active=1 AND b.whole=0 AND EXISTS (SELECT 1 FROM shop_bundle_items i WHERE i.bundle_id=b.id)
             AND NOT EXISTS (SELECT 1 FROM shop_bundle_items i JOIN shop_products p ON p.id=i.product_id WHERE i.bundle_id=b.id
             AND (p.status<>'active' OR NOT EXISTS (SELECT 1 FROM shop_variants v WHERE v.product_id=p.id AND v.active=1 AND v.stock>v.reserved))) LIMIT 1"
        );
        if ($ready) {
            return true;
        }
        foreach (Db::all('SELECT * FROM shop_bundles b WHERE active=1 AND (whole=1 OR EXISTS (SELECT 1 FROM shop_bundle_slots s WHERE s.bundle_id=b.id))') as $row) {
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
            $pieces = $matched = [];
            foreach ($bundle->products as $product) {
                $id = $number($chosen[$product->id] ?? null);
                $variant = array_values(array_filter($product->variants, static fn(object $v): bool => (int)$v->id === $id))[0] ?? null;
                if (!$variant) {
                    throw new ShopException('Falta escolher ' . self::optionNames($product->variants) . " de {$product->name}.");
                }
                $pieces[] = [$id, $product->name];
                if ($bundle->match_option !== null && isset($variant->options[$bundle->match_option])) {
                    $matched[$variant->options[$bundle->match_option]] = true;
                }
            }
            if (count($matched) > 1) {
                throw new ShopException("Em {$bundle->name}, todas as peças são iguais em " . mb_strtolower($bundle->match_option) . '. Para misturar, escolha cada peça separada.');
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
        $lone = array_flip(ProductPage::lone($variants));
        $names = array_map('mb_strtolower', array_map('strval', array_keys(array_merge(...array_map(static fn(object $v): array => array_diff_key($v->options, $lone), $variants) ?: [[]]))));
        $last = array_pop($names);
        return $last === null ? 'a opção' : ($names ? implode(', ', $names) . ' e ' : '') . $last;
    }

    /**
     * Null quando alguma peça saiu de linha ou esgotou: um kit incompleto não é oferecido. O modelo completo esgotado
     * continua com página, para o endereço dele não quebrar e o cliente pedir aviso. Ele vem com "out".
     */
    private static function hydrate(object $bundle, bool $full = false, array $keep = [], array &$read = []): ?object
    {
        $bundle->products = [];
        $bundle->out = false;
        $bundle->slots = self::slots((int)$bundle->id);
        $out = Exclusions::products();
        if ($bundle->slots) {
            $bundle->full = 0;
            foreach ($bundle->slots as $slot) {
                $slot->products = self::choices($slot->categories, $keep);
                if (!$slot->products) {
                    return null;
                }
            }
            // O conjunto com desconto só oferece peças que participam. Se uma parte ficar vazia, ele vende sem desconto.
            $open = array_map(static fn(object $s): array => array_values(array_filter($s->products, static fn(object $p): bool => !isset($out[(int)$p->id]))), (float)$bundle->percent ? $bundle->slots : []);
            if (in_array([], $open, true)) {
                $bundle->percent = '0.00';
                $open = [];
            }
            foreach ($bundle->slots as $i => $slot) {
                $slot->products = $open[$i] ?? $slot->products;
                $bundle->full += min(array_map(static fn(object $p): int => Money::cents($p->price), $slot->products));
            }
            if ($full) {
                self::details($bundle->slots);
            }
        } else {
            foreach (Db::all('SELECT product_id, label FROM shop_bundle_items WHERE bundle_id=:b ORDER BY position, product_id', ['b' => $bundle->id]) as $item) {
                $read[(int)$item->product_id] ??= Catalog::productById((int)$item->product_id, true);
                $product = clone $read[(int)$item->product_id];
                $product->label = (string)$item->label ?: $product->name;
                if (!($product->status === 'active' || ($bundle->whole && $product->status === 'set')) || !$product->variants || (!$bundle->whole && !array_filter($product->variants, static fn(object $v): bool => $v->available > 0))) {
                    return null;
                }
                $bundle->products[] = $product;
            }
            if (array_filter($bundle->products, static fn(object $p): bool => isset($out[(int)$p->id]))) {
                $bundle->percent = '0.00';
            }
            if ($bundle->whole && !self::dress($bundle)) {
                return null;
            }
            $bundle->full = array_sum(array_map(static fn(object $p): int => Money::cents(self::first($p, $bundle->whole ? $bundle->match_option : null, $bundle->open ?? '')->price), $bundle->products));
        }
        if (count($bundle->slots ?: $bundle->products) < 2) {
            return null;
        }
        $bundle->price = $bundle->full - Money::percent($bundle->full, $bundle->percent);
        return $bundle;
    }

    /**
     * O que só o modelo completo tem: values são as cores em comum (ou a opção que for), sold as que não dá para
     * levar agora, open a que abre marcada e photos a galeria. Falso quando as peças não têm nenhuma cor em comum.
     */
    private static function dress(object $bundle): bool
    {
        $name = $bundle->match_option = (string)$bundle->match_option !== '' ? (string)$bundle->match_option : null;
        $sets = [];
        foreach ($name === null ? [] : $bundle->products as $product) {
            $values = array_unique(array_filter(array_map(static fn(object $v): string => (string)($v->options[$name] ?? ''), $product->variants), static fn(string $v): bool => $v !== ''));
            if ($values) {
                $sets[] = $values;
            }
        }
        $bundle->values = $sets ? Catalog::sortOptions($name, array_values(array_intersect(...$sets))) : [];
        if ($sets && !$bundle->values) {
            return false;
        }
        $ready = array_values(array_filter($bundle->values ?: [''], static function (string $value) use ($bundle, $name): bool {
            foreach ($bundle->products as $product) {
                if (!array_filter($product->variants, static fn(object $v): bool => $v->available > 0 && self::suits($v, $name, $value))) {
                    return false;
                }
            }
            return true;
        }));
        $bundle->out = !$ready;
        $bundle->sold = array_values(array_diff($bundle->values, $ready));
        $own = Db::all('SELECT path, option_value FROM shop_bundle_images WHERE bundle_id=:b ORDER BY position, id', ['b' => $bundle->id]);
        $photos = array_values(array_filter(
            array_map(static fn(object $i): array => ['path' => $i->path, 'value' => (string)$i->option_value], $own),
            static fn(array $photo): bool => $photo['value'] === '' || !$bundle->values || in_array($photo['value'], $bundle->values, true)
        ));
        // Cor sem foto do modelo: aparece a foto de cada peça nela.
        $shown = array_column($photos, 'value');
        foreach (in_array('', $shown, true) ? [] : array_diff($bundle->values ?: [''], $shown) as $value) {
            foreach ($bundle->products as $product) {
                $fit = array_values(array_filter($product->images, static fn(object $i): bool => $value !== '' && (string)$i->option_value === $value)) ?: array_values(array_filter($product->images, static fn(object $i): bool => (string)$i->option_value === ''));
                if ($fit) {
                    $photos[] = ['path' => $fit[0]->path, 'value' => $value];
                }
            }
        }
        $bundle->photos = $photos;
        $open = $ready ?: $bundle->values ?: [''];
        $bundle->open = array_values(array_intersect(array_column($photos, 'value'), $open))[0] ?? $open[0];
        return true;
    }

    /** A variação serve quando tem o valor pedido ou quando o produto não tem essa opção. */
    private static function suits(object $variant, ?string $name, string $value): bool
    {
        return $name === null || $value === '' || !isset($variant->options[$name]) || (string)$variant->options[$name] === $value;
    }

    /** O que falta escolher em cada peça, para os convites: o tamanho, quando é só ele, ou as opções. */
    public static function asks(array $bundles): string
    {
        $names = [];
        foreach ($bundles as $bundle) {
            foreach ($bundle->products as $piece) {
                $decided = [(string)$bundle->match_option => 1] + array_flip(ProductPage::lone($piece->variants));
                foreach ($piece->variants as $variant) {
                    $names += array_diff_key((array)$variant->options, $decided);
                }
            }
        }
        return array_diff_key($names, ['Tamanho' => 1]) ? 'as opções' : 'o tamanho';
    }

    /** O modelo completo como um cartão de vitrine, igual ao de um produto. O número negativo não se confunde com o de um produto. */
    public static function card(object $bundle): object
    {
        $photos = array_column(array_filter($bundle->photos, static fn(array $p): bool => $p['value'] === '' || $p['value'] === $bundle->open), 'path');
        $more = array_column($bundle->photos, 'path');
        return (object)[
            'id' => -(int)$bundle->id, 'set' => true, 'href' => "/kit/{$bundle->slug}", 'name' => $bundle->name, 'slug' => $bundle->slug, 'subtitle' => 'Conjunto: ' . mb_strtolower(implode(' + ', array_map(static fn(object $p): string => $p->label, $bundle->products))),
            'image' => $photos[0] ?? $more[0] ?? null, 'image_hover' => $photos[1] ?? array_values(array_diff($more, $photos))[0] ?? null, 'created_at' => $bundle->created_at,
            'price_min' => Money::decimal($bundle->price), 'price_max' => Money::decimal($bundle->price), 'compare_at' => Money::decimal($bundle->full),
            'available' => (int)!$bundle->out, 'variants' => 2, 'variant_id' => 0, 'sku' => '', 'min_quantity' => 1, 'rating' => null, 'reviews' => 0,
        ];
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
        $charts = array_column(Db::all("SELECT id, size_chart_json, size_guide FROM shop_products WHERE id IN ({$in})"), null, 'id');
        foreach ($slots as $slot) {
            foreach ($slot->products as $product) {
                $product->size_chart = json_decode((string)$charts[$product->id]->size_chart_json, true) ?: [];
                $product->size_guide = $charts[$product->id]->size_guide;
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

    /** Variação que dá o preço inicial: a primeira com estoque, na cor pedida quando há uma. */
    public static function first(object $product, ?string $option = null, string $value = ''): object
    {
        foreach ($product->variants as $variant) {
            if ($variant->available > 0 && self::suits($variant, $option, $value)) {
                return $variant;
            }
        }
        return $product->variants[0];
    }
}
