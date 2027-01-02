<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Core\Session;
use Source\Models\Faq\Question;
use Source\Services\Shop\Banners;
use Source\Services\Shop\Brands;
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Campaigns;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Contacts;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Db;
use Source\Services\Shop\Exclusions;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Landings;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Picks;
use Source\Services\Shop\ProductPage;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\PurchaseRules;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\ReelNumbers;
use Source\Services\Shop\Reels;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\Reviews;
use Source\Services\Shop\Searches;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\StockAlerts;
use Source\Services\Shop\Store as Profile;
use Source\Services\Shop\Suggestions;
use Source\Services\Shop\Tracking;
use Source\Services\Shop\Vouchers;
use Source\Services\Shop\Wholesale;
use Source\Support\Photos;
use Source\Services\Sites\Contents;
use Source\Services\Sites\Modules;
use Source\Support\Pager;

/** Vitrine: páginas públicas de navegação. */
class Store extends Base
{
    private const PER_PAGE = 12;
    /** Modelos completos no alto de uma categoria; o resto fica em /kits. */
    public const WHOLES = 6;

    public function home(): void
    {
        $this->showHome(HomePage::current());
    }

    /** O rascunho do editor dentro da loja. Só o painel chama: não conta visita nem mede nada. */
    public function previewHome(array $page): void
    {
        $this->privatePage();
        Profile::pretend($page['texts'], $page['picture'] ?: null);
        $this->showHome($page, true);
    }

    private function showHome(array $page, bool $preview = false): void
    {
        $this->page('home', ['path' => '/', 'index' => !$preview, 'quiet' => $preview], [
            'slides' => Banners::shown('home'),
            'sections' => HomePage::ready($page), 'preview' => $preview, 'empty' => !Catalog::listing([], 'novidades', 1)['items'],
        ] + ($preview ? ['tracking' => self::SILENT] : []));
    }

    public function landing(array $data): void
    {
        $landing = Landings::live((string)$data['slug']);
        if (!$landing) {
            $this->error(['errcode' => '404']);
            return;
        }
        if (!Layouts::previewing()) {
            Landings::seen($landing);
        }
        $this->showLanding(HomePage::current((int)$landing->id), false, (int)$landing->id);
    }

    /** O rascunho de uma landing page dentro da loja. Só o painel chama. */
    public function previewLanding(array $page): void
    {
        $this->privatePage();
        $this->showLanding($page, true);
    }

    private function showLanding(array $page, bool $preview = false, int $id = 0): void
    {
        $sections = array_map(static fn(array $section): array => $section + ['landing' => $id], HomePage::ready($page));
        $cover = array_values(array_filter(array_column($sections, 'slide')))[0]->cover ?? '';
        $this->page('home', ['title' => $page['meta']['title'], 'path' => Landings::PATH . $page['meta']['slug'], 'index' => !$preview, 'quiet' => $preview]
            + array_filter(['description' => $page['meta']['description'], 'image' => $cover !== '' ? Site::picture($cover, 1200, 630) : '']), [
                'slides' => [], 'sections' => $sections, 'preview' => $preview, 'empty' => false, 'landing' => $page['meta'], 'bare' => $page['meta']['bare'] ? 'landing' : false,
            ] + ($preview ? ['tracking' => self::SILENT] : []));
    }

    public function offers(): void
    {
        $this->listing(['offers' => true]);
    }

    public function brands(): void
    {
        $this->page('brands', ['title' => 'Marcas', 'path' => '/marcas'], ['brands' => Brands::all()]);
    }

    public function favorites(): void
    {
        $this->page('favorites', ['title' => 'Favoritos', 'index' => false]);
    }

    /** Os favoritos ficam no aparelho do cliente; aqui só voltam os cartões dos produtos pedidos. */
    public function favoriteItems(): void
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', is_string($_GET['ids'] ?? null) ? $_GET['ids'] : ''))), 0, 60);
        header('X-Robots-Tag: noindex');
        $items = $ids ? Catalog::listing(['ids' => $ids], 'novidades', 60)['items'] : [];
        echo Photos::dressed(fn(): string => implode('', array_map(fn(object $item): string => $this->view->render('components/partials/card', ['item' => $item]), $items)));
    }

    public function subscribe(?array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            if (RateLimit::exceeded('newsletter', 10, 3600)) {
                throw new ShopException('Muitas tentativas. Espere um pouco e tente de novo.');
            }
            // A resposta é a mesma para quem já estava na lista, para não revelar quem é cliente. Só alguns layouts pedem o nome.
            Contacts::join(Contacts::email($data['email'] ?? ''), Site::text($data['name'] ?? '', 80), 'newsletter', '', 'Ao cadastrar, você aceita receber e-mails da loja.');
            return ['success' => 'Pronto, você está na lista de novidades.'];
        });
    }

    public function listing(?array $data): void
    {
        $offers = !empty($data['offers']);
        $category = null;
        if (!empty($data['slug'])) {
            $category = Catalog::category((string)$data['slug']);
            if (!$category) {
                $this->error(['errcode' => '404']);
                return;
            }
        }
        $text = static fn(string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
        $search = mb_substr($text('q'), 0, 80);
        $options = array_filter((array)($_GET['f'] ?? []), static fn($value): bool => is_string($value) && $value !== '');
        $available = Catalog::optionValues($category ? (int)$category->id : null);
        $options = array_intersect_key($options, $available);
        $brand = mb_substr($text('marca'), 0, 120);
        $sort = isset(Catalog::SORTS[$text('ordem')]) ? $text('ordem') : 'novidades';
        $filters = [
            'category' => $category ? (int)$category->id : null, 'search' => $search, 'options' => $options,
            'min' => Money::parse($text('de')), 'max' => Money::parse($text('ate')), 'in_stock' => $text('estoque') === '1', 'brand' => $brand, 'offers' => $offers,
        ];
        $available = Catalog::listedColors($available, $filters);
        $page = max(1, (int)($_GET['p'] ?? 1));
        $found = Catalog::listing($filters, $sort, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        if ($search !== '' && $page === 1 && !array_filter([$options, $brand, $filters['min'], $filters['max'], $filters['in_stock'], $sort !== 'novidades'])) {
            Searches::record($search, $found['total']);
        }
        $path = $category ? "/categoria/{$category->slug}" : ($offers ? '/ofertas' : '/loja');
        $query = array_filter(['q' => $search, 'marca' => $brand, 'f' => $options, 'de' => $text('de'), 'ate' => $text('ate'), 'estoque' => $text('estoque'), 'ordem' => $sort === 'novidades' ? '' : $sort]);
        $pages = max(1, (int)ceil($found['total'] / self::PER_PAGE));
        // Um aparelho escolhido dá nome à página. "M" ou "Preto" não diriam nada.
        $picked = implode(', ', array_filter($options, static fn(string $name): bool => Catalog::long($name, $available[$name]), ARRAY_FILTER_USE_KEY));
        $title = $search !== '' ? "Busca por {$search}" : ($category->name ?? ($offers ? 'Ofertas' : ($brand ?: $picked ?: (Layouts::sale() === 'cart' ? 'Todos os produtos' : 'Todos os serviços'))));
        $this->page('listing', [
            'title' => $title, 'description' => $category->description ?? CONF_SITE_DESC, 'path' => $path,
            // Combinações de filtro geram infinitas páginas iguais: só a listagem limpa vai para o buscador.
            'index' => !$query,
        ], [
            'brand' => !$category && !$offers && $search === '' ? Brands::find($brand) : null,
            'title' => $title, 'category' => $category, 'banners' => $category ? Banners::shown('category', $category) : [], 'products' => $found['items'], 'total' => $found['total'], 'available' => $available, 'options' => $options,
            // Os modelos completos abrem a categoria ou a busca, antes das peças separadas.
            'wholes' => $page === 1 && ($category || $search !== '' || $path === '/loja') && !array_diff_key($query, ['q' => 1]) && !Layouts::quotes() ? Bundles::wholes($category ? (int)$category->id : null, $search, $found['total'] ? self::WHOLES + 1 : 60) : [],
            'sort' => $sort, 'search' => $search, 'path' => $path, 'query' => $query, 'pageNumber' => $page, 'pages' => $pages,
        ]);
    }

    public function product(array $data): void
    {
        $product = Catalog::product((string)$data['slug']);
        if (!$product && $set = Bundles::slugOf((string)$data['slug'])) {
            redirect("/kit/{$set}");
        }
        if (!$product || !$product->variants) {
            $this->error(['errcode' => '404']);
            return;
        }
        // ?opcao=Lilás abre na cor. Os layouts leem a variação de ?sku, então o pedido vira um.
        if (is_string($_GET['opcao'] ?? null) && !isset($_GET['sku'])) {
            $_GET['sku'] = ProductPage::skuOf($product, $_GET['opcao']);
        }
        $choices = ProductPage::choices($product);
        $this->page('product', [
            'title' => $product->seo_title ?: $product->name,
            'description' => $product->seo_description ?: $product->subtitle ?: mb_substr(trim(strip_tags((string)$product->description)), 0, 155),
            'image' => $product->images ? image($product->images[0]->path, 1200, 1200) : null,
        ], ['product' => $product, 'choices' => $choices, 'related' => Suggestions::for([(int)$product->id]), 'offerEnds' => Campaigns::endsAt((int)$product->id), 'zipcode' => Cart::current()->zipcode(),
            'kits' => Layouts::quotes() ? [] : Bundles::available((int)$product->id, 3, false), 'wholes' => Layouts::quotes() ? [] : Bundles::available((int)$product->id, 12, true), 'rules' => Promotions::rules((int)$product->id), 'limits' => PurchaseRules::label($product), 'cashback' => Wholesale::hidden() || Exclusions::has((int)$product->id) ? 0.0 : Credits::percent(), 'maxQuantity' => Cart::limit(), 'reviews' => Reviews::of((int)$product->id),
            'events' => Wholesale::hidden() ? [] : [Tracking::event('view_item', Money::cents($product->variants[0]->price), [Tracking::item($product->variants[0]->sku, $product->name, Money::cents($product->variants[0]->price))])]]);
    }

    public function reels(): void
    {
        if (!Reels::hasPage()) {
            $this->error(['errcode' => '404']);
            return;
        }
        $this->page('reels', ['title' => 'Vídeos', 'description' => 'Veja os produtos em vídeo.', 'path' => '/reels'], ['title' => 'Vídeos', 'reels' => Reels::shown(Reels::LIMIT), 'themes' => Reels::themes()]);
    }

    /** Um vídeo visto ou um produto tocado. O navegador avisa e não espera resposta. */
    public function reelNumber(?array $data): void
    {
        http_response_code(204);
        $number = static fn(string $key): int => is_scalar($data[$key] ?? null) ? max(0, (int)$data[$key]) : 0;
        if (!ReelNumbers::on() || !in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin', 'none'], true) || RateLimit::exceeded('reel-number', 600, 3600)) {
            return;
        }
        if (!$number('product')) {
            ReelNumbers::view($number('reel'));
            return;
        }
        new Session();
        // Session::set troca a lista por um objeto, que não aceita produto como chave.
        $_SESSION['reel_path'] = ReelNumbers::click($number('reel'), $number('product'), is_array($_SESSION['reel_path'] ?? null) ? $_SESSION['reel_path'] : []);
    }

    /** O que a tela cheia dos vídeos precisa para vender sem sair dela. */
    public function reelProduct(array $data): void
    {
        $product = Reels::sells() ? Catalog::product((string)$data['slug']) : null;
        if (!$product || !$product->variants) {
            $this->json(['message' => 'Este produto não está à venda.'], 404);
            return;
        }
        ['chosen' => $chosen, 'variants' => $variants] = ProductPage::options($product);
        $session = new Session();
        if (!$session->csrf_token) {
            $session->csrf();
        }
        $this->json([
            'name' => $product->name, 'url' => url("/produto/{$product->slug}"), 'csrf' => $session->csrf_token, 'chosen' => (int)$chosen->id, 'variants' => $variants, 'quantity' => max(1, (int)$product->min_quantity),
            'choices' => array_map(static fn(string $name, array $values): array => ['name' => $name, 'values' => $values], array_keys($choices = ProductPage::offered(ProductPage::choices($product), $product->variants)), $choices),
        ]);
    }

    /** A compra sem sair da página, das fotos e vitrines das coleções. Preço e estoque são os de agora. */
    public function quickBuy(): void
    {
        $sheet = is_string($_GET['item'] ?? null) ? Picks::sheet($_GET['item']) : null;
        if (!$sheet) {
            $this->json(['message' => 'Esta peça não está à venda.'], 404);
            return;
        }
        $session = new Session();
        if (!$session->csrf_token) {
            $session->csrf();
        }
        $this->json($sheet + ['csrf' => $session->csrf_token]);
    }

    public function kits(): void
    {
        $this->page('kits', ['title' => 'Kits e conjuntos', 'description' => 'Peças que combinam, com desconto quando você leva juntas.'], ['kits' => Layouts::quotes() ? [] : Bundles::available(out: true)]);
    }

    /** Com ?peca, a página abre com o produto marcado, ou com um de cada parte (?peca=12,13). Com ?trocar, com as peças do carrinho que vão ser trocadas. Num modelo completo, ?opcao=Lilás abre na cor. */
    public function kit(array $data): void
    {
        $ids = static fn(mixed $list): array => is_string($list) ? array_slice(array_values(array_filter(array_map('intval', explode(',', $list)))), 0, 6) : [];
        $products = $ids($_GET['peca'] ?? null);
        $swap = $ids($_GET['trocar'] ?? null);
        $keep = $swap ? array_map(static fn(object $r): int => (int)$r->product_id, Db::all('SELECT product_id FROM shop_variants WHERE id IN (' . implode(',', $swap) . ')')) : $products;
        $kit = Layouts::quotes() ? null : Bundles::find((string)$data['slug'], true, $keep);
        if (!$kit) {
            $this->error(['errcode' => '404']);
            return;
        }
        $image = $kit->whole ? $kit->photos[0]['path'] ?? null : $kit->image;
        $image ??= ($kit->slots ? $kit->slots[0]->products[0]->image : ($kit->products[0]->images[0]->path ?? null));
        $this->page('kit', ['title' => $kit->name, 'description' => $kit->description ?: CONF_SITE_DESC, 'image' => $image ? image($image, 1200, 1200) : null], ['kit' => $kit, 'swap' => $swap, 'value' => is_string($_GET['opcao'] ?? null) ? $_GET['opcao'] : '', 'chosen' => Bundles::chosen($kit, $products, $swap)]);
    }

    public function alert(?array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            if (RateLimit::exceeded('stock-alert', 10, 3600)) {
                throw new ShopException('Muitas tentativas. Espere um pouco e tente de novo.');
            }
            $email = mb_strtolower(trim(is_string($data['email'] ?? null) ? $data['email'] : ''));
            if (!is_email($email) || strlen($email) > 190) {
                throw new ShopException('Confira o e-mail digitado.');
            }
            StockAlerts::add((int)($data['variant_id'] ?? 0), $email);
            return ['success' => 'Combinado. Avisamos por e-mail quando chegar.'];
        });
    }

    public function content(array $data): void
    {
        $page = Db::one("SELECT * FROM pages WHERE uri=:u AND status='post' AND " . Contents::where('page'), ['u' => (string)$data['uri']]);
        if (!$page) {
            $this->error(['errcode' => '404']);
            return;
        }
        $page = Policies::refresh($page);
        $this->page('content', ['title' => $page->title, 'description' => $page->description ?: (Policies::TEMPLATES[$page->template ?? ''][3] ?? mb_substr(trim(strip_tags($page->content)), 0, 155))], [
            'title' => $page->title, 'content' => $page->content, 'updated' => $page->template ? $page->updated_at : null,
        ]);
    }

    public function help(): void
    {
        $this->page('help', ['title' => 'Ajuda'], ['questions' => (new Question())->find(Contents::where('faq'))->order('order_by, id')->fetch(true) ?: []]);
    }

    public function journal(): void
    {
        $this->page('journal', ['title' => 'Diário'], ['posts' => Db::all("SELECT * FROM posts WHERE status='post' AND post_at<=NOW() AND " . Contents::where('post') . " ORDER BY post_at DESC LIMIT 24")]);
    }

    public function article(array $data): void
    {
        $post = Db::one("SELECT * FROM posts WHERE uri=:u AND status='post' AND post_at<=NOW() AND " . Contents::where('post'), ['u' => (string)$data['uri']]);
        if (!$post) {
            $this->error(['errcode' => '404']);
            return;
        }
        $this->page('content', ['title' => $post->title, 'description' => $post->subtitle, 'image' => $post->cover ? image($post->cover, 1200, 630) : null], ['title' => $post->title, 'content' => $post->content, 'cover' => $post->cover]);
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $urls = array_values(array_filter([['/', null], ['/loja', null], ['/ajuda', null], ['/diario', null]], static fn(array $item): bool => Modules::allows($item[0], 'publico')));
        $shop = Modules::on('produtos');
        foreach ($shop ? Catalog::categories() : [] as $category) {
            $urls[] = ["/categoria/{$category->slug}", $category->updated_at];
        }
        foreach ($shop ? Db::all("SELECT slug, updated_at FROM shop_products WHERE status='active' ORDER BY id DESC LIMIT 45000") : [] as $product) {
            $urls[] = ["/produto/{$product->slug}", $product->updated_at];
        }
        foreach (Modules::on('produtos') ? Bundles::available(out: true) : [] as $kit) {
            $urls[] = ["/kit/{$kit->slug}", $kit->created_at];
        }
        foreach (['page' => ['pages', '/p'], 'post' => ['posts', '/diario']] as $kind => [$table, $base]) {
            foreach (Modules::allows($base, 'publico') ? Db::all("SELECT uri, updated_at FROM {$table} WHERE status='post' AND post_at<=NOW() AND " . Contents::where($kind)) : [] as $item) {
                $urls[] = ["{$base}/{$item->uri}", $item->updated_at];
            }
        }
        if (Vouchers::selling()) {
            $urls[] = ['/vale-presente', null];
        }
        if (Referrals::active()) {
            $urls[] = ['/indique', null];
        }
        if (Reels::hasPage()) {
            $urls[] = ['/reels', null];
        }
        foreach (Landings::published() as $landing) {
            $urls[] = [Landings::PATH . $landing->slug, $landing->updated_at];
        }
        echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as [$path, $date]) {
            echo '<url><loc>' . htmlspecialchars(url($path), ENT_XML1) . '</loc>' . ($date ? '<lastmod>' . substr($date, 0, 10) . '</lastmod>' : '') . '</url>';
        }
        echo '</urlset>';
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nDisallow: /painel\nDisallow: /carrinho\nDisallow: /finalizar\nDisallow: /pedido\nDisallow: /vale/\nDisallow: /lembretes\nDisallow: /contato\nDisallow: /conta\nDisallow: /*?\nSitemap: " . url('/sitemap.xml') . "\n";
    }

    /** Feed no formato do Google Merchant Center, também aceito pelo catálogo da Meta. */
    public function feed(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $x = static fn(?string $value): string => htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES);
        echo '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel><title>' . $x(CONF_SITE_NAME) . '</title><link>' . $x(url()) . '</link><description>' . $x(CONF_SITE_DESC) . '</description>';
        foreach (Db::all("SELECT slug FROM shop_products WHERE status='active' ORDER BY id") as $row) {
            $product = Catalog::product($row->slug);
            if (!$product->images) {
                continue;
            }
            foreach (Wholesale::hidden() || Layouts::quotes() ? [] : $product->variants as $variant) {
                $price = Money::cents($variant->price);
                $compare = Money::cents($variant->compare_at);
                $label = Catalog::optionsLabel($variant->options);
                echo '<item><g:id>' . $x($variant->sku) . '</g:id><g:item_group_id>' . (int)$product->id . '</g:item_group_id><title>' . $x($product->name . ($label ? " - {$label}" : '')) . '</title><description>'
                    . $x(trim(strip_tags((string)$product->description)) ?: $product->name) . '</description><link>' . $x(url("/produto/{$product->slug}?sku=" . rawurlencode($variant->sku))) . '</link><g:image_link>' . $x(image($product->images[0]->path, 1200, 1200)) . '</g:image_link><g:availability>'
                    . ($variant->available ? 'in_stock' : 'out_of_stock') . '</g:availability><g:price>' . Money::decimal($compare ?: $price) . ' BRL</g:price>' . ($compare ? '<g:sale_price>' . Money::decimal($price) . ' BRL</g:sale_price>' : '')
                    . '<g:condition>new</g:condition><g:brand>' . $x($product->brand ?: CONF_SITE_NAME) . '</g:brand>' . ($variant->gtin ? '<g:gtin>' . $x($variant->gtin) . '</g:gtin>' : '<g:identifier_exists>no</g:identifier_exists>') . '</item>';
            }
        }
        echo '</channel></rss>';
    }
}
