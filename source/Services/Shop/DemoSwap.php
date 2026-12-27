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
    private const FIRST = 'tribo-2026';
    private const HOME = 'tribo-2026-2';
    private const VERSION = 'tribo-2026-3';

    /** Começo do SKU dos produtos de exemplo anteriores e a categoria que os substitui. */
    private const OLD = [
        'TEN-LOJ-' => 'tenis', 'TEN-BAI-' => 'tenis', 'CAM-LOJ-' => 'camisetas', 'CAM-TRI-' => 'camisetas', 'CAM-RAI-' => 'camisetas', 'OVS-ASF-' => 'camisetas', 'MOL-LOJ-' => 'moletons',
        'BON-RETA-CRU' => 'bones', 'BON-CURVA-PRE' => 'bones', 'GOR-AMA' => 'gorros', 'MOC-LOJ' => 'mochilas', 'MEI-LIS-BRA' => 'acessorios', 'SHA-LOJ-80' => 'skate', 'SKA-LOJ-80' => 'skate', 'TRU-LOJ-139' => 'skate',
    ];
    private const OLD_SLIDES = ['tribo-que-vive-o-real', 'do-asfalto-para-a-pista'];

    public static function done(): bool
    {
        return self::version() === self::VERSION;
    }

    /** A troca foi feita antes de a página inicial ganhar o banner do meio. */
    public static function needsHome(): bool
    {
        return self::version() === self::FIRST;
    }

    /** A página inicial já está pronta, mas a Asfalto ainda não é uma marca. */
    public static function needsBrands(): bool
    {
        return self::version() === self::HOME;
    }

    /**
     * Passa para a marca Asfalto os produtos dela que ainda estão como Tribo. Marca trocada no painel fica como está.
     *
     * @return int quantos produtos mudaram
     */
    public static function brands(array $catalog): int
    {
        return Db::transaction(static function () use ($catalog): int {
            $skus = [];
            foreach ($catalog['products'] as $product) {
                if ($product['brand'] === 'Asfalto') {
                    array_push($skus, ...array_column($product['variants'], 'sku'));
                }
            }
            $marks = implode(',', array_fill(0, count($skus), '?'));
            $changed = Db::run("UPDATE shop_products p SET brand='Asfalto' WHERE brand='Tribo' AND status<>'archived' AND (name LIKE '%Asfalto%' OR EXISTS (SELECT 1 FROM shop_variants v WHERE v.product_id=p.id AND v.sku IN ({$marks})))", $skus)->rowCount();
            Store::set(self::DONE, self::VERSION);
            return $changed;
        });
    }

    private static function version(): ?string
    {
        return Db::value('SELECT value FROM shop_settings WHERE name=:n', ['n' => self::DONE]) ?: null;
    }

    /**
     * Leva para a loja já trocada só o que mudou depois: o segundo banner do topo vai para o meio da página, no lugar das
     * quatro chamadas, e os lançamentos ficam numa fileira. O resto da página, editado ou não, continua como está.
     *
     * @return list<string> o que não estava como o esperado e foi deixado em paz
     */
    public static function adjust(int $userId): array
    {
        return Db::transaction(static function () use ($userId): array {
            $art = Store::original()['banners'][0];
            $notes = [];
            $slide = Db::one("SELECT * FROM slides WHERE uri='tribo-tenis' AND deleted_at IS NULL");
            if ($slide) {
                // Se a imagem ou o destino foram trocados no painel, valem os do painel.
                if (!str_starts_with((string)$slide->cover, 'images/demo/')) {
                    $art = ['image' => (string)$slide->cover, 'image_mobile' => (string)$slide->cover_mobile] + $art;
                }
                $art = ['title' => mb_substr((string)$slide->title, 0, 80), 'link' => $slide->link ?: $art['link']] + $art;
                Db::update('slides', (int)$slide->id, ['status' => 'draft']);
            }
            $left = (int)Db::value("SELECT COUNT(*) FROM slides WHERE place='home' AND status='post' AND deleted_at IS NULL");
            if ($left !== 2) {
                $notes[] = "O topo ficou com {$left} banners publicados, e não 2.";
            }
            $draft = HomePage::draft();
            HomePage::discard();
            $page = self::middle(HomePage::current(), $art, $notes);
            // A arte nova do rodapé acompanha a assinatura original.
            $page['texts']['signature'] = Store::original()['texts']['signature'];
            HomePage::publish(HomePage::saveDraft($page, 0, $userId), $userId);
            if ($draft) {
                $ignored = [];
                $page = self::middle($draft->page, $art, $ignored);
                $page['texts']['signature'] = Store::original()['texts']['signature'];
                HomePage::saveDraft($page, 0, $userId);
            }
            Store::set(self::DONE, self::HOME);
            return $notes;
        });
    }

    /** @param list<string> $notes */
    private static function middle(array $page, array $art, array &$notes): array
    {
        $art += ['text' => '', 'button' => '', 'tone' => 'light', 'script' => false, 'whole' => true, 'image_mobile' => ''];
        $placed = $shelf = false;
        foreach ($page['sections'] as &$section) {
            if ($section['type'] === 'banners') {
                $kept = array_values(array_filter($section['items'], static fn(array $item): bool => !str_starts_with($item['image'], 'brand/loja-da-tribo/chamada-')));
                if (!$placed && count($kept) < count($section['items'])) {
                    $section['items'] = [$art, ...$kept];
                    $section['show'] = $placed = true;
                }
            } elseif (!$shelf && $section['type'] === 'products' && $section['source'] === 'latest') {
                $section['count'] = 5;
                $section['carousel'] = $shelf = true;
            }
        }
        unset($section);
        if (!$placed) {
            $at = array_search('products', array_column($page['sections'], 'type'), true);
            array_splice($page['sections'], $at === false ? count($page['sections']) : $at + 1, 0, [['id' => 'meio' . bin2hex(random_bytes(4)), 'type' => 'banners', 'show' => true, 'items' => [$art]]]);
            $notes[] = 'As quatro chamadas não estavam na página; o banner do meio entrou depois da primeira vitrine.';
        }
        if (!$shelf) {
            $notes[] = 'A vitrine de lançamentos não estava na página.';
        }
        return $page;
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
                    $id = Db::insert('slides', ['cover' => $image($slide['image']), 'cover_mobile' => $image($slide['image_mobile']), 'status' => 'post', 'sort_order' => $i + 1] + array_diff_key($slide, ['image' => 1, 'image_mobile' => 1]));
                    \Source\Services\Sites\Contents::save('slide', $id, [\Source\Services\Sites\Sites::main()->id]);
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
