<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Troca o catálogo de demonstração anterior da Loja da Tribo pelo atual numa loja já instalada.
 *
 * Nada é apagado: produtos saem da vitrine como arquivados, banners viram rascunho e a página inicial de antes fica nas
 * versões. Pedidos, clientes, cupons, entregas, pagamentos e configurações não são tocados.
 * Usado por service/commands/trocar-demo.php.
 */
final class DemoSwap
{
    private const DONE = 'demo.troca';
    private const VERSION = 'tribo-2026';

    /** Começo do SKU dos produtos de exemplo anteriores e a categoria que os substitui. */
    private const OLD = [
        'TEN-LOJ-' => 'tenis', 'TEN-BAI-' => 'tenis', 'CAM-LOJ-' => 'camisetas', 'CAM-TRI-' => 'camisetas', 'CAM-RAI-' => 'camisetas', 'OVS-ASF-' => 'camisetas', 'MOL-LOJ-' => 'moletons',
        'BON-RETA-CRU' => 'bones', 'BON-CURVA-PRE' => 'bones', 'GOR-AMA' => 'gorros', 'MOC-LOJ' => 'mochilas', 'MEI-LIS-BRA' => 'acessorios', 'SHA-LOJ-80' => 'skate', 'SKA-LOJ-80' => 'skate', 'TRU-LOJ-139' => 'skate',
    ];
    private const OLD_SLIDES = ['tribo-que-vive-o-real', 'do-asfalto-para-a-pista'];

    public static function done(): bool
    {
        return Db::value('SELECT value FROM shop_settings WHERE name=:n', ['n' => self::DONE]) === self::VERSION;
    }

    /**
     * Arruma as categorias e tira da vitrine o que era exemplo. Pode ser repetido.
     *
     * @return array{archived:int,others:list<string>} produtos arquivados e os que continuam à venda e não eram da demonstração
     */
    public static function clear(array $catalog): array
    {
        return Db::transaction(static function () use ($catalog): array {
            self::categories($catalog['categories']);
            $archived = 0;
            foreach (self::OLD as $sku => $category) {
                foreach (Db::all("SELECT DISTINCT p.id, p.slug, p.status FROM shop_products p JOIN shop_variants v ON v.product_id=p.id WHERE v.sku LIKE :s", ['s' => "{$sku}%"]) as $product) {
                    $archived += $product->status === 'archived' ? 0 : 1;
                    $row = ['status' => 'archived', 'featured' => 0];
                    if (!str_ends_with($product->slug, '-anterior')) {
                        // O endereço fica livre para o produto novo de mesmo nome; sem ele, leva para a categoria.
                        Redirects::save("/produto/{$product->slug}", "/categoria/{$category}", 'exact');
                        $row['slug'] = Catalog::uniqueSlug('shop_products', "{$product->slug} anterior");
                    }
                    Db::update('shop_products', (int)$product->id, $row);
                }
            }
            $new = array_merge(...array_map(static fn(array $product): array => array_column($product['variants'], 'sku'), $catalog['products']));
            $marks = implode(',', array_fill(0, count($new), '?'));
            $others = Db::all("SELECT name FROM shop_products p WHERE status='active' AND NOT EXISTS (SELECT 1 FROM shop_variants v WHERE v.product_id=p.id AND v.sku IN ({$marks})) ORDER BY name", $new);
            return ['archived' => $archived, 'others' => array_column($others, 'name')];
        });
    }

    /**
     * Banners, menu e página inicial novos, depois que os produtos novos já existem.
     *
     * @param callable(string):string $image copia a imagem da demonstração e devolve o caminho dela
     */
    public static function dress(array $catalog, int $userId, callable $image): void
    {
        Db::transaction(static function () use ($catalog, $userId, $image): void {
            foreach (self::OLD_SLIDES as $uri) {
                Db::run("UPDATE slides SET status='draft' WHERE uri=:u AND cover LIKE 'images/demo/%'", ['u' => $uri]);
            }
            foreach ($catalog['slides'] as $i => $slide) {
                if (!Db::value('SELECT 1 FROM slides WHERE uri=:u', ['u' => $slide['uri']])) {
                    Db::insert('slides', ['cover' => $image($slide['image']), 'cover_mobile' => $image($slide['image_mobile']), 'status' => 'post', 'sort_order' => $i + 1] + array_diff_key($slide, ['image' => 1, 'image_mobile' => 1]));
                }
            }
            self::menus();
            self::home($userId);
            Store::set(self::DONE, self::VERSION);
        });
    }

    private static function categories(array $categories): void
    {
        $old = Db::one("SELECT id FROM shop_categories WHERE slug='sneakers'");
        if ($old && !Db::value("SELECT 1 FROM shop_categories WHERE slug='tenis' OR name='Tênis'")) {
            Db::update('shop_categories', (int)$old->id, ['name' => 'Tênis', 'slug' => 'tenis']);
            Redirects::save('/categoria/sneakers', '/categoria/tenis', 'exact');
        }
        foreach ($categories as $position => $category) {
            $row = Db::one('SELECT id, image FROM shop_categories WHERE name=:n', ['n' => $category['name']]);
            if (!$row) {
                $parent = isset($category['parent']) ? Db::value('SELECT id FROM shop_categories WHERE name=:n', ['n' => $category['parent']]) : null;
                Db::insert('shop_categories', ['name' => $category['name'], 'slug' => Catalog::uniqueSlug('shop_categories', $category['name']), 'parent_id' => $parent ?: null, 'position' => $position, 'description' => $category['description'] ?? null]);
            } elseif (isset($category['description']) && str_starts_with((string)$row->image, 'images/demo/')) {
                // A foto nova entra depois, com os produtos.
                Db::update('shop_categories', (int)$row->id, ['description' => $category['description']]);
            }
        }
    }

    /** Menu montado no painel: só o que ainda fala em Sneakers muda. */
    private static function menus(): void
    {
        $menus = Store::stored('site.menus');
        if ($menus !== null) {
            Store::set('site.menus', strtr($menus, ['/categoria/sneakers' => '/categoria/tenis', '\/categoria\/sneakers' => '\/categoria\/tenis', 'Sneakers' => 'Tênis', 'SNEAKERS' => 'TÊNIS', 'sneakers' => 'tênis']));
        }
    }

    private static function home(int $userId): void
    {
        $before = HomePage::current();
        $keep = static fn(array $page, string $note): int => Db::insert('shop_home_versions', ['status' => 'published', 'page' => json_encode($page, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'note' => $note, 'updated_at' => date('Y-m-d H:i:s')]);
        if (!HomePage::versions()) {
            $keep($before, 'Como estava antes da troca');
        }
        if ($draft = HomePage::draft()) {
            $keep($draft->page, 'Rascunho guardado na troca');
            HomePage::discard();
        }
        HomePage::startOver(0, $userId);
        $page = HomePage::draft()->page;
        // Faixa do topo, cadastro de e-mails e vantagens são da loja, não da demonstração: ficam como estão.
        foreach ($before['texts'] as $key => $text) {
            if (stripos($text, 'sneaker') === false) {
                $page['texts'][$key] = $text;
            }
        }
        $benefits = array_values(array_filter($before['sections'], static fn(array $section): bool => $section['type'] === 'benefits'));
        foreach ($page['sections'] as &$section) {
            if ($section['type'] === 'benefits' && $benefits) {
                $section = $benefits[0];
            }
        }
        unset($section);
        HomePage::publish(HomePage::saveDraft($page, 1, $userId), $userId);
    }
}
