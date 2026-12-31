<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Menu grande: um painel com as categorias principais, as de dentro em colunas, as marcas e um banner.
 * Tudo sai do catálogo e dos banners, sem cadastro próprio.
 */
final class MegaMenu
{
    private const TABS = 8;
    private const COLUMNS = 4;
    private const ITEMS = 10;

    /**
     * @return list<array{label:string,path:string,image:?string,paths:list<string>,columns:list<array{title:string,items:list<array{0:string,1:string}>,all:?array{0:string,1:string}}>,banner:?object}>
     */
    public static function tabs(): array
    {
        $inside = [];
        foreach (Catalog::categories() as $category) {
            $inside[(int)$category->parent_id][] = $category;
        }
        $main = $inside[0] ?? [];
        $stock = self::stock();
        $brands = Catalog::brands();
        $withBrands = count($brands) > 1;
        $room = self::TABS - (int)$withBrands;
        $rest = count($main) > $room ? array_splice($main, $room - 1) : [];

        $tabs = [];
        foreach ($main as $category) {
            $below = self::below($category, $inside);
            $own = [];
            foreach ([$category, ...$below] as $item) {
                $own += $stock[(int)$item->id]['brands'] ?? [];
            }
            ksort($own, SORT_NATURAL | SORT_FLAG_CASE);
            $columns = self::columns($category, $inside, $withBrands && count($own) > 1 ? self::COLUMNS - 1 : self::COLUMNS);
            if ($withBrands && count($own) > 1) {
                $columns[] = ['title' => 'Marcas', 'items' => array_map(static fn(string $brand): array => [$brand, "/categoria/{$category->slug}?" . http_build_query(['marca' => $brand])], array_slice(array_keys($own), 0, self::ITEMS)), 'all' => ['Ver todas as marcas', '/marcas']];
            }
            $image = null;
            foreach ([$category, ...$below] as $item) {
                $image ??= $item->image ?: ($stock[(int)$item->id]['image'] ?? null);
            }
            // Sem nada dentro, a categoria é só um link: abrir um painel com uma opção seria um passo a mais.
            $tabs[] = ['label' => $category->name, 'path' => "/categoria/{$category->slug}", 'image' => $image, 'paths' => array_map(static fn(object $c): string => "/categoria/{$c->slug}", [$category, ...$below]),
                'columns' => $columns, 'banner' => $columns ? Banners::shown('menu', $category)[0] ?? null : null];
        }
        if ($rest) {
            $columns = [];
            foreach (array_chunk($rest, self::ITEMS) as $n => $part) {
                $columns[] = ['title' => $n ? '' : 'Mais categorias', 'items' => array_map(static fn(object $c): array => [$c->name, "/categoria/{$c->slug}"], $part), 'all' => null];
            }
            $tabs[] = ['label' => 'Mais categorias', 'path' => '/loja', 'image' => null, 'paths' => array_map(static fn(object $c): string => "/categoria/{$c->slug}", $rest), 'columns' => $columns, 'banner' => Banners::shown('menu')[0] ?? null];
        }
        if ($withBrands) {
            $columns = [];
            foreach (array_chunk(array_slice($brands, 0, self::ITEMS * self::COLUMNS), self::ITEMS) as $n => $part) {
                $columns[] = ['title' => $n ? '' : 'Marcas', 'items' => array_map(static fn(object $b): array => [$b->brand, '/loja?' . http_build_query(['marca' => $b->brand])], $part), 'all' => $n ? null : ['Ver todas as marcas', '/marcas']];
            }
            $tabs[] = ['label' => 'Marcas', 'path' => '/marcas', 'image' => null, 'paths' => ['/marcas'], 'columns' => $columns, 'banner' => Banners::shown('menu')[0] ?? null];
        }
        return $tabs;
    }

    /** Uma coluna por subcategoria que tem outras dentro; as que não têm ficam juntas numa coluna só. */
    private static function columns(object $category, array $inside, int $limit): array
    {
        $columns = $loose = [];
        foreach ($inside[(int)$category->id] ?? [] as $child) {
            $items = array_map(static fn(object $c): array => [$c->name, "/categoria/{$c->slug}"], self::below($child, $inside));
            if ($items && count($columns) < $limit) {
                $columns[] = ['title' => $child->name, 'items' => array_slice($items, 0, self::ITEMS), 'all' => ["Ver tudo de {$child->name}", "/categoria/{$child->slug}"]];
            } else {
                $loose[] = [$child->name, "/categoria/{$child->slug}"];
            }
        }
        if ($loose) {
            // Sem lugar para mais uma coluna, a última dá a vez: a subcategoria dela entra na lista.
            if (count($columns) === $limit) {
                [$label, $path] = array_pop($columns)['all'];
                array_unshift($loose, [str_replace('Ver tudo de ', '', $label), $path]);
            }
            $columns[] = ['title' => $columns ? "Mais em {$category->name}" : $category->name, 'items' => array_slice($loose, 0, self::ITEMS), 'all' => ["Ver tudo de {$category->name}", "/categoria/{$category->slug}"]];
        }
        return $columns;
    }

    /** Este item do menu do topo já está nas categorias do painel? Só quando tudo o que há dentro dele também está. */
    public static function repeats(array $item, array $tabs): bool
    {
        $inside = array_merge([], ...array_column($tabs, 'paths'));
        return in_array($item['path'], array_column($tabs, 'path'), true) && !array_diff(array_column($item['children'], 'path'), $inside);
    }

    /** @return list<object> tudo o que está dentro, na ordem do catálogo */
    private static function below(object $category, array $inside): array
    {
        $found = [];
        foreach ($inside[(int)$category->id] ?? [] as $child) {
            array_push($found, $child, ...self::below($child, $inside));
        }
        return $found;
    }

    /** Marcas à venda e uma foto de produto por categoria. A foto só entra quando a categoria não tem a dela. */
    private static function stock(): array
    {
        $stock = [];
        foreach (Db::all("SELECT DISTINCT pc.category_id, p.brand FROM shop_product_categories pc JOIN shop_products p ON p.id=pc.product_id AND p.status='active' WHERE p.brand<>''") as $row) {
            $stock[(int)$row->category_id]['brands'][$row->brand] = true;
        }
        foreach (Db::all(
            "SELECT x.category_id, (SELECT path FROM shop_product_images i WHERE i.product_id=x.product_id ORDER BY i.position, i.id LIMIT 1) image FROM
             (SELECT pc.category_id, MAX(p.id) product_id FROM shop_product_categories pc JOIN shop_products p ON p.id=pc.product_id AND p.status='active' JOIN shop_categories c ON c.id=pc.category_id AND c.image IS NULL GROUP BY pc.category_id) x"
        ) as $row) {
            $stock[(int)$row->category_id]['image'] = $row->image;
        }
        return $stock;
    }
}
