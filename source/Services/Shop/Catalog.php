<?php

declare(strict_types=1);

namespace Source\Services\Shop;

final class Catalog
{
    /** Campo da ficha que diz em que o produto serve, com nomes separados por vírgula. Vale nos filtros como se fosse a opção. */
    public const FITS = 'compatibilidade';
    /** Com mais valores que isto, a lista de escolha é separada pelo começo do nome. */
    private const GROUP_FROM = 9;
    /** Com mais valores que isto, o filtro vira um campo de escolha. */
    private const LONG_FROM = 13;

    // O preço riscado é o da variação mais barata: o maior de todas mostraria um desconto que não existe.
    private const CARD = "SELECT p.id, p.name, p.slug, p.subtitle, p.created_at,
        (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY position, id LIMIT 1) image,
        (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY position, id LIMIT 1 OFFSET 1) image_hover,
        MIN(v.price) price_min, MAX(v.price) price_max, SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(v.compare_at,0) ORDER BY v.price, v.compare_at DESC),',',1) compare_at,
        SUM(GREATEST(v.stock-v.reserved,0)) available, COUNT(v.id) variants, SUBSTRING_INDEX(GROUP_CONCAT(v.id ORDER BY v.stock>v.reserved DESC, v.price, v.position, v.id),',',1) fit_id, MIN(v.id) variant_id, MIN(v.sku) sku, p.min_quantity,
        (SELECT AVG(r.rating) FROM shop_reviews r WHERE r.product_id=p.id AND r.status='approved') rating,
        (SELECT COUNT(*) FROM shop_reviews r WHERE r.product_id=p.id AND r.status='approved') reviews
        FROM shop_products p JOIN ";

    public const SORTS = [
        'novidades' => ['Novidades', 'id DESC'],
        'menor-preco' => ['Menor preço', 'price_min ASC, id DESC'],
        'maior-preco' => ['Maior preço', 'price_min DESC, id DESC'],
        'nome' => ['Nome', 'name ASC'],
    ];

    private static function card(): string
    {
        return self::CARD . Campaigns::offers() . ' v ON v.product_id=p.id AND v.active=1';
    }

    /**
     * @param array{category?:?int,search?:?string,options?:array<string,string>,min?:?int,max?:?int,in_stock?:bool,featured?:bool,brand?:?string,offers?:bool,ids?:list<int>} $filters
     * @return array{items:list<object>,total:int}
     */
    public static function listing(array $filters = [], string $sort = 'novidades', int $limit = 12, int $offset = 0): array
    {
        [$where, $params] = self::conditions($filters);
        $having = [];
        if (!empty($filters['in_stock'])) {
            $having[] = 'available>0';
        }
        $sql = self::card() . ' WHERE ' . implode(' AND ', $where) . ' GROUP BY p.id' . ($having ? ' HAVING ' . implode(' AND ', $having) : '');
        $order = (self::SORTS[$sort] ?? self::SORTS['novidades'])[1];
        $items = Db::all("SELECT * FROM ({$sql}) listed ORDER BY (available>0) DESC, {$order} LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params);
        return ['total' => (int)Db::value("SELECT COUNT(*) FROM ({$sql}) counted", $params), 'items' => empty($filters['options']) ? $items : self::opened($items)];
    }

    /** O que uma lista pede de cada produto e variação. O estoque fica à parte, porque soma as variações. @return array{0:list<string>,1:array<string,mixed>} */
    private static function conditions(array $filters): array
    {
        $where = ["p.status='active'"];
        $params = [];
        if (!empty($filters['category'])) {
            $ids = self::branch((int)$filters['category']);
            $where[] = 'EXISTS (SELECT 1 FROM shop_product_categories pc WHERE pc.product_id=p.id AND pc.category_id IN (' . implode(',', $ids) . '))';
        }
        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            foreach (array_slice(preg_split('/\s+/u', $search), 0, 6) as $i => $word) {
                $where[] = "(p.name LIKE :w{$i} OR p.subtitle LIKE :w{$i} OR p.brand LIKE :w{$i} OR p.description LIKE :w{$i} OR EXISTS (SELECT 1 FROM shop_variants s WHERE s.product_id=p.id AND s.sku LIKE :w{$i}))";
                $params["w{$i}"] = '%' . addcslashes($word, '%_\\') . '%';
            }
        }
        $i = 0;
        foreach ($filters['options'] ?? [] as $name => $value) {
            // JSON_VALUE com caminho fixado entre aspas: nomes de opção têm acento e espaço.
            // Quem não tem a opção, como um carregador, entra quando a ficha diz que serve nesse valor.
            $where[] = "(JSON_UNQUOTE(JSON_EXTRACT(v.options_json, :op{$i}))=:ov{$i} OR (JSON_EXTRACT(v.options_json, :op{$i}) IS NULL AND JSON_VALID(p.attributes_json) AND FIND_IN_SET(:ov{$i}, REPLACE(JSON_UNQUOTE(JSON_EXTRACT(p.attributes_json, '$." . self::FITS . "')), ', ', ','))))";
            $params["op{$i}"] = '$."' . str_replace(['"', '\\'], '', $name) . '"';
            $params["ov{$i}"] = $value;
            $i++;
        }
        if (isset($filters['min'])) {
            $where[] = 'v.price>=:pmin';
            $params['pmin'] = Money::decimal($filters['min']);
        }
        if (isset($filters['max'])) {
            $where[] = 'v.price<=:pmax';
            $params['pmax'] = Money::decimal($filters['max']);
        }
        if (!empty($filters['brand'])) {
            $where[] = 'p.brand=:brand';
            $params['brand'] = $filters['brand'];
        }
        if (!empty($filters['offers'])) {
            $where[] = 'v.compare_at>v.price';
        }
        if (!empty($filters['ids'])) {
            $where[] = 'p.id IN (' . implode(',', array_map('intval', $filters['ids'])) . ')';
        }
        if (isset($filters['featured'])) {
            $where[] = 'p.featured=' . (int)$filters['featured'];
        }
        return [$where, $params];
    }

    /** A opção é de cor: pelo nome ou porque a loja cadastrou amostras. */
    public static function isColor(string $option): bool
    {
        return preg_match('/^cor(es)?\b/iu', $option) === 1 || (bool)Store::profile("options.{$option}.swatches", []);
    }

    /**
     * O filtro de cor só oferece as que têm unidade nesta lista, com a busca e os outros filtros, e some quando não há
     * pelo menos duas. A que está marcada fica, para dar para desmarcar. As outras opções passam como vieram.
     *
     * @param array<string,list<string>> $available
     * @return array<string,list<string>>
     */
    public static function listedColors(array $available, array $filters): array
    {
        foreach (array_filter(array_map('strval', array_keys($available)), self::isColor(...)) as $name) {
            $marked = $filters['options'][$name] ?? null;
            [$where, $params] = self::conditions(['options' => array_diff_key($filters['options'] ?? [], [$name => 1])] + $filters);
            $listed = $marked === null ? [] : [$marked];
            foreach (Db::all('SELECT DISTINCT v.options_json FROM shop_products p JOIN ' . Campaigns::offers() . ' v ON v.product_id=p.id AND v.active=1 WHERE v.stock>v.reserved AND ' . implode(' AND ', $where), $params) as $row) {
                $listed[] = (string)((json_decode($row->options_json, true) ?: [])[$name] ?? '');
            }
            $available[$name] = array_values(array_intersect($available[$name], $listed));
            if ($marked === null && count($available[$name]) < 2) {
                unset($available[$name]);
            }
        }
        return $available;
    }

    /** Quem filtrou por uma opção abre o produto já com ela marcada, para não comprar a do aparelho errado. */
    private static function opened(array $items): array
    {
        $ids = implode(',', array_map(static fn(object $item): int => (int)$item->fit_id, $items));
        $skus = $ids === '' ? [] : array_column(Db::all("SELECT id, sku FROM shop_variants WHERE id IN ({$ids})"), 'sku', 'id');
        foreach ($items as $item) {
            $item->href = "/produto/{$item->slug}?sku=" . rawurlencode($skus[$item->fit_id] ?? '');
        }
        return $items;
    }

    /** Lista comprida, como a de aparelhos. A que tem amostra de cor fica em botões, para se ver a amostra. */
    public static function long(string $option, array $values): bool
    {
        return count($values) >= self::LONG_FROM && !Store::profile("options.{$option}.swatches", []);
    }

    /**
     * Os valores à venda de uma opção, para o cliente escolher o dele. Com muitos, vêm separados pelo começo do nome:
     * iPhone, iPad. O que não faz grupo fica em "Outros".
     *
     * @return array<string,list<string>> grupo => valores; '' quando não há grupos
     */
    public static function grouped(string $option): array
    {
        $values = self::optionValues(null, $option);
        $groups = [];
        foreach ($values as $value) {
            $groups[strtok($value, ' ')][] = $value;
        }
        $many = array_filter($groups, static fn(array $group): bool => count($group) > 1);
        if (count($values) < self::GROUP_FROM || count($many) < 2) {
            return $values ? ['' => $values] : [];
        }
        $rest = array_merge([], ...array_values(array_diff_key($groups, $many)));
        return $many + ($rest ? ['Outros' => $rest] : []);
    }

    /** Os produtos com mais unidades vendidas em pedidos pagos, do que mais saiu para o que menos saiu. @return list<object> */
    public static function bestsellers(int $limit): array
    {
        $ids = array_map(static fn(object $row): int => (int)$row->product_id, Db::all("SELECT i.product_id FROM shop_order_items i JOIN shop_orders o ON o.id=i.order_id JOIN shop_products p ON p.id=i.product_id AND p.status='active'
            WHERE o.status IN ('paid','processing','shipped','delivered') GROUP BY i.product_id ORDER BY SUM(i.quantity) DESC, i.product_id DESC LIMIT " . max(1, $limit)));
        $items = $ids ? array_column(self::listing(['ids' => $ids], 'novidades', $limit)['items'], null, 'id') : [];
        return array_values(array_filter(array_map(static fn(int $id): ?object => $items[$id] ?? null, $ids)));
    }

    /** @return list<object> marcas com produto à venda */
    public static function brands(): array
    {
        return Db::all("SELECT brand, COUNT(*) products FROM shop_products WHERE status='active' AND brand<>'' GROUP BY brand ORDER BY brand");
    }

    public static function hasOffers(): bool
    {
        return (bool)Db::value("SELECT 1 FROM shop_products p JOIN " . Campaigns::offers() . " v ON v.product_id=p.id WHERE p.status='active' AND v.active=1 AND v.compare_at>v.price LIMIT 1");
    }

    public static function product(string $slug): ?object
    {
        $product = Db::one("SELECT * FROM shop_products WHERE slug=:s AND status='active'", ['s' => $slug]);
        return $product ? self::hydrate($product) : null;
    }

    /** Com $selling, os preços são os de agora, já com a promoção do momento. Sem ele, são os cadastrados. */
    public static function productById(int $id, bool $selling = false): ?object
    {
        $product = Db::one('SELECT * FROM shop_products WHERE id=:id', ['id' => $id]);
        return $product ? self::hydrate($product, $selling) : null;
    }

    private static function hydrate(object $product, bool $selling = true): object
    {
        $product->attributes = json_decode((string)$product->attributes_json, true) ?: [];
        $product->size_chart = json_decode((string)$product->size_chart_json, true) ?: [];
        $product->images = Db::all('SELECT * FROM shop_product_images WHERE product_id=:p ORDER BY position, id', ['p' => $product->id]);
        $product->variants = Db::all('SELECT * FROM ' . ($selling ? Campaigns::offers() : 'shop_variants') . ' v WHERE product_id=:p' . ($selling ? ' AND active=1' : '') . ' ORDER BY position, id', ['p' => $product->id]);
        foreach ($product->variants as $variant) {
            $variant->options = json_decode($variant->options_json, true) ?: [];
            $variant->available = max(0, (int)$variant->stock - (int)$variant->reserved);
        }
        $product->categories = Db::all('SELECT c.* FROM shop_categories c JOIN shop_product_categories pc ON pc.category_id=c.id WHERE pc.product_id=:p ORDER BY c.position', ['p' => $product->id]);
        return $product;
    }

    /** @return list<object> */
    public static function categories(bool $onlyActive = true): array
    {
        return Db::all(
            "SELECT c.*, (SELECT COUNT(DISTINCT pc.product_id) FROM shop_product_categories pc JOIN shop_products p ON p.id=pc.product_id AND p.status='active' WHERE pc.category_id=c.id) products
             FROM shop_categories c" . ($onlyActive ? ' WHERE c.active=1' : '') . ' ORDER BY c.position, c.name'
        );
    }

    public static function category(string $slug): ?object
    {
        return Db::one('SELECT * FROM shop_categories WHERE slug=:s AND active=1', ['s' => $slug]);
    }

    /** Valores de variação existentes nos produtos ativos, para montar os filtros. Com $only, só a lista daquela opção. */
    public static function optionValues(?int $categoryId = null, ?string $only = null): array
    {
        $sql = "SELECT DISTINCT v.options_json FROM shop_variants v JOIN shop_products p ON p.id=v.product_id AND p.status='active' WHERE v.active=1";
        if ($categoryId) {
            $sql .= ' AND EXISTS (SELECT 1 FROM shop_product_categories pc WHERE pc.product_id=p.id AND pc.category_id IN (' . implode(',', self::branch($categoryId)) . '))';
        }
        $values = [];
        foreach (Db::all($sql) as $row) {
            foreach (json_decode($row->options_json, true) ?: [] as $name => $value) {
                $values[$name][$value] = true;
            }
        }
        if ($only !== null) {
            return self::sortOptions($only, array_map('strval', array_keys($values[$only] ?? [])));
        }
        $ordered = [];
        foreach ($values as $name => $set) {
            $ordered[$name] = self::sortOptions($name, array_map('strval', array_keys($set)));
        }
        return $ordered;
    }

    /** Usa a ordem do perfil (P, M, G...) e deixa o que não estiver lá no fim. */
    public static function sortOptions(string $name, array $values): array
    {
        $order = array_flip(Store::profile("options.{$name}.values", []));
        usort($values, static fn(string $a, string $b): int => ($order[$a] ?? 999) <=> ($order[$b] ?? 999) ?: strnatcasecmp($a, $b));
        return $values;
    }

    /** @return list<int> a categoria e as descendentes */
    public static function branch(int $id): array
    {
        $children = [];
        foreach (Db::all('SELECT id, parent_id FROM shop_categories') as $row) {
            $children[(int)$row->parent_id][] = (int)$row->id;
        }
        $found = [];
        $queue = [$id];
        while ($queue) {
            $current = array_pop($queue);
            if (isset($found[$current])) {
                continue;
            }
            $found[$current] = true;
            array_push($queue, ...($children[$current] ?? []));
        }
        return array_keys($found);
    }

    public static function optionsLabel(string|array $options): string
    {
        $options = is_string($options) ? (json_decode($options, true) ?: []) : $options;
        return implode(' / ', $options);
    }

    public static function uniqueSlug(string $table, string $name, int $exceptId = 0): string
    {
        $base = str_slug($name) ?: 'item';
        $base = substr($base, 0, 120);
        $slug = $base;
        for ($n = 2; Db::value("SELECT 1 FROM {$table} WHERE slug=:s AND id<>:id", ['s' => $slug, 'id' => $exceptId]); $n++) {
            $slug = "{$base}-{$n}";
        }
        return $slug;
    }
}
