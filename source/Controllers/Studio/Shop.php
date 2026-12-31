<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Core\Session;
use Source\Services\Shop\Brands;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Channel\MercadoLivre;
use Source\Services\Shop\Channels;
use Source\Services\Shop\Coupons;
use Source\Services\Shop\Db;
use Source\Services\Shop\Instagram as InstagramAccount;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Money;
use Source\Services\Shop\PlanLimits;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\Shipments;
use Source\Services\Shop\Shipping\CarrierException;
use Source\Services\Shop\Shipping\MelhorEnvio;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Stock;
use Source\Services\Shop\Store;
use Source\Services\Shop\Suggestions;
use Source\Services\Shop\Tracking;
use Source\Support\Audit;
use Source\Support\Pager;
use Source\Support\Upload;

/** Área da loja no painel. Reaproveita sessão, permissões, auditoria e layout do Organic Code. */
class Shop extends Studio
{
    private const SECRET_FIELDS = [
        'mercadopago' => ['access_token', 'webhook_secret'],
        'melhorenvio' => ['token'],
        'mercadolivre' => ['client_id', 'client_secret'],
    ];

    private const SETTING_FIELDS = [
        'pagamento' => ['payment.pix.key', 'payment.pix.name', 'payment.pix.city', 'payment.pix.discount', 'payment.installments', 'payment.installments_free', 'payment.installment_min', 'payment.pix.enabled', 'payment.mercadopago.enabled', 'payment.demo.enabled', 'order.pending_hours'],
        'entrega' => ['shipping.origin_zipcode', 'shipping.free_over', 'shipping.handling_days', 'shipping.pickup.label', 'store.document', 'store.state_register', 'shipping.table.enabled', 'shipping.pickup.enabled', 'shipping.melhorenvio.enabled', 'shipping.melhorenvio.sandbox'],
        'medicao' => ['analytics.ga4', 'analytics.meta_pixel'],
        'mercadolivre' => ['channel.mercadolivre.fee_percent', 'channel.mercadolivre.fee_fixed'],
    ];

    public function home(): void
    {
        $user = $this->guard('shop.orders');
        $paid = "status IN ('paid','processing','shipped','delivered')";
        $daily = [];
        foreach (Db::all("SELECT DATE(paid_at) day, SUM(total) total FROM shop_orders WHERE {$paid} AND paid_at>=DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY day") as $row) {
            $daily[$row->day] = Money::cents($row->total);
        }
        $series = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime("-{$i} days"));
            $series[$day] = $daily[$day] ?? 0;
        }
        echo $this->view->render('components/loja/home', $this->viewData('Visão da loja', 'loja', $user, [
            'month' => Db::one("SELECT COUNT(*) orders, COALESCE(SUM(total),0) total FROM shop_orders WHERE {$paid} AND paid_at>=DATE_SUB(NOW(), INTERVAL 30 DAY)"),
            'toShip' => (int)Db::value("SELECT COUNT(*) FROM shop_orders WHERE status IN ('paid','processing')"),
            'waiting' => (int)Db::value("SELECT COUNT(*) FROM shop_orders WHERE status='pending'"),
            'series' => $series,
            'recent' => Db::all('SELECT * FROM shop_orders ORDER BY id DESC LIMIT 6'),
            'low' => Db::all("SELECT v.sku, v.options_json, v.stock-v.reserved available, p.id product_id, p.name FROM shop_variants v JOIN shop_products p ON p.id=v.product_id AND p.status='active' WHERE v.active=1 AND v.stock-v.reserved<=3 ORDER BY available, p.name LIMIT 8"),
            'attention' => Db::all("SELECT e.*, o.number FROM shop_order_events e JOIN shop_orders o ON o.id=e.order_id WHERE e.type='attention' ORDER BY e.id DESC LIMIT 5"),
            'failedJobs' => (int)Db::value("SELECT COUNT(*) FROM shop_jobs WHERE status='failed'"),
        ]));
    }

    public function products(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        $search = trim((string)($_GET['q'] ?? ''));
        $status = in_array($_GET['status'] ?? '', ['draft', 'active', 'archived'], true) ? $_GET['status'] : '';
        $where = ['1=1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(p.name LIKE :q OR EXISTS (SELECT 1 FROM shop_variants s WHERE s.product_id=p.id AND (s.sku LIKE :q OR s.gtin LIKE :q)))';
            $params['q'] = "%{$search}%";
        }
        if ($status) {
            $where[] = 'p.status=:s';
            $params['s'] = $status;
        }
        $where = implode(' AND ', $where);
        $pager = $this->pagination('/painel/loja/produtos', (int)Db::value("SELECT COUNT(*) FROM shop_products p WHERE {$where}", $params));
        echo $this->view->render('components/loja/products', $this->viewData('Produtos', 'loja-produtos', $user, [
            'products' => Db::all(
                "SELECT p.*, (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY position, id LIMIT 1) image, COUNT(v.id) variants,
                        MIN(v.price) price_min, MAX(v.price) price_max, COALESCE(SUM(v.stock-v.reserved),0) available
                 FROM shop_products p LEFT JOIN shop_variants v ON v.product_id=p.id WHERE {$where} GROUP BY p.id ORDER BY p.id DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}",
                $params
            ),
            'search' => $search, 'status' => $status, 'paginator' => $pager->render('studio-pagination'),
        ]));
    }

    public function product(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        $id = (int)($data['id'] ?? 0);
        $product = $id ? Catalog::productById($id) : null;
        if ($id && !$product) {
            redirect('/painel/loja/produtos');
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $product, $user): array {
                if ($data['action'] === 'delete' && $product) {
                    return $this->deleteProduct($product);
                }
                $productId = Db::transaction(fn(): int => $this->saveProduct($data, $product, (int)$user->id));
                $this->storeImages($productId, $data);
                Audit::record($product ? 'update' : 'create', 'shop_products', $productId, ['name' => $product->name ?? null, 'status' => $product->status ?? null], ['name' => $data['name'], 'status' => $data['status'] ?? 'draft']);
                $this->message->success('Produto salvo.')->flash();
                return ['redirect' => url("/painel/loja/produto/{$productId}")];
            });
            return;
        }
        echo $this->view->render('components/loja/product', $this->viewData($product ? 'Editar produto' : 'Novo produto', 'loja-produtos', $user, [
            'product' => $product, 'categories' => Catalog::categories(false), 'options' => Store::profile('options', []), 'attributes' => Store::profile('attributes', []),
            'suggested' => $product ? Suggestions::chosen($id) : [], 'others' => Db::all("SELECT id, name FROM shop_products WHERE status<>'archived' AND id<>:id ORDER BY name", ['id' => $id]),
            'moves' => $product ? Db::all('SELECT m.*, v.sku FROM shop_stock_moves m JOIN shop_variants v ON v.id=m.variant_id WHERE v.product_id=:p ORDER BY m.id DESC LIMIT 10', ['p' => $product->id]) : [],
        ]));
    }

    private function deleteProduct(object $product): array
    {
        if (Db::value('SELECT 1 FROM shop_order_items WHERE product_id=:p LIMIT 1', ['p' => $product->id])) {
            throw new ShopException('Este produto já foi vendido. Arquive em vez de excluir, para manter o histórico.');
        }
        if (Db::value('SELECT 1 FROM shop_channel_listings l JOIN shop_variants v ON v.id=l.variant_id WHERE v.product_id=:p AND l.external_id IS NOT NULL LIMIT 1', ['p' => $product->id])) {
            throw new ShopException('Este produto está anunciado em um marketplace. Encerre o anúncio antes de excluir.');
        }
        Db::run('DELETE FROM shop_products WHERE id=:id', ['id' => $product->id]);
        Audit::record('delete', 'shop_products', $product->id, ['name' => $product->name]);
        return ['redirect' => url('/painel/loja/produtos')];
    }

    private function saveProduct(array $data, ?object $product, int $userId): int
    {
        $name = $this->text($data, 'name', 180);
        if (mb_strlen($name) < 3) {
            throw new ShopException('Informe o nome do produto.');
        }
        $ncm = preg_replace('/\D/', '', (string)($data['ncm'] ?? ''));
        if ($ncm !== '' && strlen($ncm) !== 8) {
            throw new ShopException('O NCM tem 8 números.');
        }
        $attributes = [];
        foreach (Store::profile('attributes', []) as $key => $definition) {
            if (($value = $this->text((array)($data['attributes'] ?? []), $key, 255)) !== '') {
                $attributes[$key] = $value;
            }
        }
        $chart = [];
        foreach (preg_split('/\R/', (string)($data['size_chart'] ?? '')) as $line) {
            if (trim($line) !== '') {
                $chart[] = array_map(static fn(string $cell): string => trim(strip_tags($cell)), explode(';', $line));
            }
        }
        $row = [
            'name' => $name, 'subtitle' => $this->text($data, 'subtitle', 255) ?: null, 'description' => $this->html((string)($data['description'] ?? '')),
            'brand' => $this->text($data, 'brand', 120) ?: null, 'ncm' => $ncm ?: null,
            'status' => in_array($data['status'] ?? '', ['draft', 'active', 'archived'], true) ? $data['status'] : 'draft', 'featured' => empty($data['featured']) ? 0 : 1,
            'attributes_json' => json_encode($attributes, JSON_UNESCAPED_UNICODE), 'size_chart_json' => json_encode($chart, JSON_UNESCAPED_UNICODE),
        ];
        foreach (['min_quantity', 'max_quantity'] as $limit) {
            $row[$limit] = min(999, max(0, (int)$this->text($data, $limit, 5))) ?: null;
        }
        if ($row['min_quantity'] && $row['max_quantity'] && $row['min_quantity'] > $row['max_quantity']) {
            throw new ShopException('O mínimo por pedido não pode passar do máximo.');
        }
        if ($row['status'] !== 'archived' && (!$product || $product->status === 'archived')) {
            PlanLimits::products();
        }
        // O endereço publicado não muda com o nome, para não quebrar links já compartilhados.
        if ($product) {
            $id = (int)$product->id;
            Db::update('shop_products', $id, $row);
        } else {
            $id = Db::insert('shop_products', $row + ['slug' => Catalog::uniqueSlug('shop_products', $name)]);
        }
        Db::run('DELETE FROM shop_product_categories WHERE product_id=:p', ['p' => $id]);
        foreach (array_unique(array_map('intval', (array)($data['categories'] ?? []))) as $categoryId) {
            Db::run('INSERT INTO shop_product_categories (product_id, category_id) SELECT :p, id FROM shop_categories WHERE id=:c', ['p' => $id, 'c' => $categoryId]);
        }
        Suggestions::save($id, (array)($data['suggestions'] ?? []));
        $this->saveVariants($id, (array)($data['variants'] ?? []), $userId);
        if ($product && $product->status !== $row['status']) {
            foreach ($product->variants as $variant) {
                Jobs::push('channel.sync', ['variant_id' => (int)$variant->id], "channel.sync:{$variant->id}");
            }
        }
        return $id;
    }

    private function saveVariants(int $productId, array $rows, int $userId): void
    {
        $kept = [];
        $seen = [];
        $position = 0;
        foreach ($rows as $row) {
            $sku = mb_strtoupper($this->text($row, 'sku', 80));
            if ($sku === '') {
                continue;
            }
            $price = Money::parse($row['price'] ?? null);
            if ($price === null || $price <= 0) {
                throw new ShopException("Informe o preço do SKU {$sku}.");
            }
            $options = [];
            foreach (array_keys(Store::profile('options', [])) as $option) {
                if (($value = $this->text((array)($row['options'] ?? []), $option, 60)) !== '') {
                    $options[$option] = $value;
                }
            }
            $signature = json_encode($options, JSON_UNESCAPED_UNICODE);
            if (isset($seen[$signature])) {
                throw new ShopException('Há duas variações iguais: ' . (Catalog::optionsLabel($options) ?: 'sem opções') . '.');
            }
            $seen[$signature] = true;
            $id = (int)($row['id'] ?? 0);
            if (Db::value('SELECT 1 FROM shop_variants WHERE sku=:s AND id<>:id', ['s' => $sku, 'id' => $id])) {
                throw new ShopException("O SKU {$sku} já está em uso.");
            }
            $compare = Money::parse($row['compare_at'] ?? null);
            $wholesale = Money::parse($row['wholesale_price'] ?? null);
            $cost = Money::parse($row['cost'] ?? null);
            $gtin = preg_replace('/\D/', '', (string)($row['gtin'] ?? ''));
            $values = [
                'sku' => $sku, 'gtin' => $gtin ?: null, 'options_json' => $options ? $signature : '{}', 'price' => Money::decimal($price),
                'compare_at' => $compare && $compare > $price ? Money::decimal($compare) : null, 'wholesale_price' => $wholesale ? Money::decimal($wholesale) : null, 'cost' => $cost ? Money::decimal($cost) : null,
                'weight_g' => max(1, (int)($row['weight_g'] ?? 300)), 'active' => empty($row['active']) ? 0 : 1, 'position' => $position++,
            ];
            foreach (['length_cm', 'width_cm', 'height_cm'] as $side) {
                $values[$side] = max(1, (float)str_replace(',', '.', (string)($row[$side] ?? '1')));
            }
            if ($id && Db::value('SELECT 1 FROM shop_variants WHERE id=:id AND product_id=:p', ['id' => $id, 'p' => $productId])) {
                Db::update('shop_variants', $id, $values);
            } else {
                $id = Db::insert('shop_variants', $values + ['product_id' => $productId]);
            }
            // Só mexe no estoque quando a pessoa mudou o número: uma venda durante a edição não é desfeita.
            $stock = max(0, (int)($row['stock'] ?? 0));
            if (!isset($row['stock_was']) || (int)$row['stock_was'] !== $stock) {
                Stock::adjust($id, $stock, $userId);
            }
            $kept[] = $id;
        }
        if (!$kept) {
            throw new ShopException('Cadastre pelo menos uma variação com SKU e preço.');
        }
        foreach (Db::all('SELECT id FROM shop_variants WHERE product_id=:p AND id NOT IN (' . implode(',', $kept) . ')', ['p' => $productId]) as $gone) {
            $used = Db::value('SELECT 1 FROM shop_order_items WHERE variant_id=:v LIMIT 1', ['v' => $gone->id]) || Db::value('SELECT 1 FROM shop_channel_listings WHERE variant_id=:v LIMIT 1', ['v' => $gone->id]);
            Db::run($used ? 'UPDATE shop_variants SET active=0 WHERE id=:v' : 'DELETE FROM shop_variants WHERE id=:v', ['v' => $gone->id]);
        }
    }

    private function storeImages(int $productId, array $data): void
    {
        foreach (array_map('intval', (array)($data['remove_images'] ?? [])) as $imageId) {
            $image = Db::one('SELECT * FROM shop_product_images WHERE id=:i AND product_id=:p', ['i' => $imageId, 'p' => $productId]);
            if ($image) {
                Db::run('DELETE FROM shop_product_images WHERE id=:i', ['i' => $imageId]);
                if (!Db::value('SELECT 1 FROM shop_order_items WHERE image=:x UNION SELECT 1 FROM shop_product_images WHERE path=:x LIMIT 1', ['x' => $image->path])) {
                    (new Upload())->remove(dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . '/' . $image->path);
                }
            }
        }
        foreach ((array)($data['image_position'] ?? []) as $imageId => $position) {
            Db::run('UPDATE shop_product_images SET position=:o, option_value=:v WHERE id=:i AND product_id=:p', [
                'o' => (int)$position, 'v' => $this->text((array)($data['image_option'] ?? []), (string)$imageId, 60) ?: null, 'i' => (int)$imageId, 'p' => $productId,
            ]);
        }
        $paths = [];
        if ($selected = $this->safeMediaSelection((string)($data['library_cover'] ?? ''))) {
            $paths[] = $selected;
        }
        $files = $_FILES['images'] ?? null;
        foreach ($files ? array_keys((array)$files['name']) : [] as $i) {
            if (empty($files['tmp_name'][$i])) {
                continue;
            }
            $upload = new Upload();
            $path = $upload->image(['name' => $files['name'][$i], 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]], "produto-{$productId}-" . bin2hex(random_bytes(4)), 1600);
            if (!$path) {
                throw new ShopException('O produto foi salvo, mas uma das imagens não é válida. Use JPG, PNG ou WebP.');
            }
            $paths[] = $path;
        }
        $next = 1 + (int)Db::value('SELECT COALESCE(MAX(position),0) FROM shop_product_images WHERE product_id=:p', ['p' => $productId]);
        foreach ($paths as $path) {
            Db::insert('shop_product_images', ['product_id' => $productId, 'path' => $path, 'alt' => $this->text($data, 'name', 180), 'position' => $next++]);
        }
    }

    public function shopCategories(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $id = (int)($data['category_id'] ?? 0);
                if ($data['action'] === 'delete') {
                    Db::run('DELETE FROM shop_categories WHERE id=:id', ['id' => $id]);
                    Audit::record('delete', 'shop_categories', $id);
                    return ['redirect' => url('/painel/loja/categorias')];
                }
                $name = $this->text($data, 'name', 120);
                if ($name === '') {
                    throw new ShopException('Informe o nome da categoria.');
                }
                $parent = (int)($data['parent_id'] ?? 0);
                for ($walk = $parent; $walk; $walk = (int)Db::value('SELECT parent_id FROM shop_categories WHERE id=:id', ['id' => $walk])) {
                    if ($walk === $id) {
                        throw new ShopException('Uma categoria não pode ficar dentro dela mesma.');
                    }
                }
                $row = ['name' => $name, 'parent_id' => $parent ?: null, 'description' => $this->text($data, 'description', 500) ?: null, 'position' => (int)($data['position'] ?? 0), 'active' => empty($data['active']) ? 0 : 1];
                $image = $this->uploadedImage('image', 'categoria', null, 1200) ?? $this->safeMediaSelection((string)($data['library_image'] ?? ''));
                if ($image || !empty($data['remove_image'])) {
                    $row['image'] = $image;
                }
                if ($id) {
                    Db::update('shop_categories', $id, $row);
                } else {
                    $id = Db::insert('shop_categories', $row + ['slug' => Catalog::uniqueSlug('shop_categories', $name)]);
                }
                Audit::record('update', 'shop_categories', $id, [], $row);
                return ['redirect' => url('/painel/loja/categorias')];
            });
            return;
        }
        $all = Catalog::categories(false);
        $editing = array_values(array_filter($all, static fn(object $c): bool => (int)$c->id === (int)($_GET['editar'] ?? 0)))[0] ?? null;
        echo $this->view->render('components/loja/categories', $this->viewData('Categorias', 'loja-categorias', $user, ['categories' => $all, 'editing' => $editing]));
    }

    public function shopBrands(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $name = $this->text($data, 'brand', 120);
                $image = $this->uploadedImage('image', 'marca', null, 1600) ?? $this->safeMediaSelection((string)($data['library_image'] ?? ''));
                Brands::save($name, $image ?? (empty($data['remove_image']) ? null : ''), $this->text($data, 'text', 160), (int)($data['position'] ?? 0));
                Audit::record('update', 'shop_settings', 0, [], ['marca' => $name]);
                return ['redirect' => url('/painel/loja/marcas')];
            });
            return;
        }
        $editing = is_string($_GET['editar'] ?? null) ? Brands::find($_GET['editar']) : null;
        echo $this->view->render('components/loja/brands', $this->viewData('Marcas', 'loja-marcas', $user, ['brands' => Brands::all(), 'editing' => $editing]));
    }

    public function order(array $data): void
    {
        $user = $this->guard('shop.orders');
        $order = Orders::find((int)($data['id'] ?? 0));
        if (!$order) {
            redirect('/painel/loja/pedidos');
        }
        $id = (int)$order->id;
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $order, $id, $user): array {
                switch ($data['action']) {
                    case 'confirm_payment':
                        Payments::confirmManually($id, (int)$user->id);
                        break;
                    case 'refund':
                        $automatic = Payments::refund($id, (int)$user->id);
                        $this->message->success($automatic ? 'Reembolso feito pelo provedor.' : 'Pedido marcado como reembolsado. Devolva o valor ao cliente pelo seu banco.')->flash();
                        return ['redirect' => url("/painel/loja/pedido/{$id}")];
                    case 'refresh':
                        if (!Payments::refreshOrder($id)) {
                            throw new ShopException('O provedor de pagamento não respondeu agora.');
                        }
                        break;
                    case 'label_prepare':
                        Shipments::prepare($id, $this->text($data, 'invoice_key', 60), (int)$user->id);
                        break;
                    case 'label_buy':
                        Shipments::buy($id, (int)($data['price'] ?? 0), (int)$user->id);
                        break;
                    case 'label_cancel':
                        Shipments::cancel($id, (int)$user->id);
                        break;
                    case 'label_refresh':
                        Shipments::refresh($id);
                        break;
                    case 'note':
                        if (($note = $this->text($data, 'note', 500)) !== '') {
                            Orders::event($id, 'note', $note, (int)$user->id, false);
                        }
                        break;
                    case 'status':
                        $to = (string)($data['to'] ?? '');
                        if (!in_array($to, ['processing', 'shipped', 'delivered', 'cancelled'], true)) {
                            throw new ShopException('Status inválido.');
                        }
                        $extra = [];
                        if ($to === 'shipped') {
                            $link = $this->text($data, 'tracking_url', 255);
                            if ($link !== '' && !preg_match('~^https://~', $link)) {
                                throw new ShopException('O link de rastreio precisa começar com https://');
                            }
                            $extra = ['tracking_code' => $this->text($data, 'tracking_code', 80) ?: null, 'tracking_url' => $link ?: null];
                        }
                        Orders::transition($id, $to, (int)$user->id, $extra);
                        break;
                }
                Audit::record('update', 'shop_orders', $id, ['status' => $order->status], ['status' => Orders::find($id)->status]);
                return ['redirect' => url("/painel/loja/pedido/{$id}")];
            });
            return;
        }
        echo $this->view->render('components/loja/order', $this->viewData("Pedido {$order->number}", 'loja-pedidos', $user, [
            'order' => $order, 'shipment' => Shipments::current($order), 'items' => Orders::items($id), 'events' => Orders::events($id, false), 'next' => Orders::nextStatuses($order),
            'payments' => Db::all('SELECT * FROM shop_payments WHERE order_id=:o ORDER BY id DESC', ['o' => $id]),
        ]));
    }

    /** Abre a etiqueta no site da transportadora, numa aba nova. */
    public function label(array $data): void
    {
        $this->guard('shop.orders');
        $id = (int)($data['id'] ?? 0);
        try {
            $url = Shipments::printUrl($id);
        } catch (ShopException $exception) {
            $this->message->error($exception->getMessage())->flash();
            redirect("/painel/loja/pedido/{$id}");
            return;
        }
        Audit::record('export', 'shop_shipments', $id);
        header('Cache-Control: private, no-store');
        header("Location: {$url}", true, 302);
        exit;
    }

    public function subscribers(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (($data['action'] ?? '') === 'delete') {
            $this->respond($data, static function () use ($data): array {
                $id = (int)($data['subscriber_id'] ?? 0);
                Db::run('DELETE FROM shop_subscribers WHERE id=:id', ['id' => $id]);
                Audit::record('delete', 'shop_subscribers', $id);
                return ['redirect' => url('/painel/loja/novidades')];
            });
            return;
        }
        $pager = $this->pagination('/painel/loja/novidades', $total = (int)Db::value('SELECT COUNT(*) FROM shop_subscribers'));
        echo $this->view->render('components/loja/subscribers', $this->viewData('Lista de e-mails', 'loja-novidades', $user, [
            'total' => $total, 'paginator' => $pager->render('studio-pagination'),
            'subscribers' => Db::all("SELECT * FROM shop_subscribers ORDER BY id DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}"),
        ]));
    }

    public function subscribersFile(): void
    {
        $this->guard('shop.marketing');
        Audit::record('export', 'shop_subscribers', 0);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="novidades-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: private, no-store');
        $output = fopen('php://output', 'w');
        fputcsv($output, ['email', 'cadastro', 'nome'], ',', '"', '');
        // Planilhas executam células que começam com estes sinais.
        $safe = static fn(string $cell): string => preg_match('/^[=+\-@]/', $cell) ? "'{$cell}" : $cell;
        foreach (Db::all('SELECT email, name, created_at FROM shop_subscribers ORDER BY id') as $row) {
            fputcsv($output, [$safe($row->email), $row->created_at, $safe($row->name)], ',', '"', '');
        }
        fclose($output);
    }

    public function coupons(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $id = (int)($data['coupon_id'] ?? 0);
                if ($data['action'] === 'toggle') {
                    Db::run('UPDATE shop_coupons SET active=1-active WHERE id=:id', ['id' => $id]);
                    Audit::record('update', 'shop_coupons', $id);
                    return ['redirect' => url('/painel/loja/cupons')];
                }
                $code = Coupons::normalize((string)($data['code'] ?? ''));
                if (!preg_match('/^[A-Z0-9-]{3,40}$/', $code)) {
                    throw new ShopException('O código usa de 3 a 40 letras, números ou hífen.');
                }
                if (Db::value('SELECT 1 FROM shop_coupons WHERE code=:c', ['c' => $code])) {
                    throw new ShopException('Já existe um cupom com este código.');
                }
                $type = in_array($data['type'] ?? '', ['percent', 'fixed', 'free_shipping'], true) ? $data['type'] : 'percent';
                $value = Money::parse($data['value'] ?? null) ?? 0;
                if ($type !== 'free_shipping' && ($value <= 0 || ($type === 'percent' && $value > 10000))) {
                    throw new ShopException('Informe um valor de desconto válido.');
                }
                $ends = strtotime((string)($data['ends_at'] ?? ''));
                $id = Db::insert('shop_coupons', [
                    'code' => $code, 'type' => $type, 'value' => Money::decimal($value), 'min_subtotal' => Money::decimal(Money::parse($data['min_subtotal'] ?? null) ?? 0),
                    'ends_at' => $ends ? date('Y-m-d 23:59:59', $ends) : null, 'max_uses' => (int)($data['max_uses'] ?? 0) ?: null, 'max_per_customer' => (int)($data['max_per_customer'] ?? 0) ?: null,
                ]);
                Audit::record('create', 'shop_coupons', $id, [], ['code' => $code]);
                return ['redirect' => url('/painel/loja/cupons')];
            });
            return;
        }
        echo $this->view->render('components/loja/coupons', $this->viewData('Cupons', 'loja-cupons', $user, ['coupons' => Db::all('SELECT * FROM shop_coupons ORDER BY active DESC, id DESC')]));
    }

    public function payments(?array $data): void
    {
        $this->integrations($data, 'pagamentos');
    }

    public function deliveries(?array $data): void
    {
        $this->integrations($data, 'entregas');
    }

    /** Uma tela por assunto. Todas salvam pelo mesmo caminho. */
    public function integrations(?array $data, string $screen = 'integracoes'): void
    {
        $user = $this->guard('shop.integrations');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $section = (string)$data['action'];
                if ($section === 'tarifa') {
                    return $this->saveRate($data);
                }
                $this->checkSettings($section, $data);
                foreach (self::SETTING_FIELDS[$section] ?? throw new ShopException('Seção desconhecida.') as $name) {
                    $field = str_replace('.', '_', $name);
                    // Caixa desmarcada não vem no formulário.
                    $value = preg_match('/\.(enabled|sandbox)$/', $name) ? (empty($data[$field]) ? '0' : '1') : $this->text($data, $field, 255);
                    Store::set($name, $value);
                }
                foreach (self::SECRET_FIELDS as $provider => $fields) {
                    $current = Secrets::get($provider);
                    $next = $current;
                    foreach ($fields as $field) {
                        // Campo vazio mantém o valor salvo, que nunca volta para a tela.
                        if (($value = trim((string)($data["{$provider}_{$field}"] ?? ''))) !== '') {
                            $next[$field] = $value;
                        }
                    }
                    if ($next !== $current) {
                        Secrets::put($provider, $next);
                    }
                }
                $warning = null;
                if ($section === 'entrega') {
                    Store::set('shipping.melhorenvio.services', implode(',', array_unique(array_filter(array_map('intval', (array)($data['carriers'] ?? []))))));
                    if (Secrets::get('melhorenvio')) {
                        try {
                            (new MelhorEnvio())->refreshServices();
                        } catch (CarrierException $exception) {
                            $warning = 'Entrega salva, mas a lista de transportadoras não foi atualizada. ' . $exception->getMessage();
                        }
                    }
                }
                Audit::record('update', 'shop_settings', null, [], ['section' => $section]);
                $warning ? $this->message->warning($warning)->flash() : $this->message->success('Integração salva.')->flash();
                return ['reload' => true];
            });
            return;
        }
        $stored = [];
        foreach (self::SECRET_FIELDS as $provider => $fields) {
            $credentials = Secrets::get($provider);
            foreach ($fields as $field) {
                $stored["{$provider}_{$field}"] = !empty($credentials[$field]);
            }
        }
        echo $this->view->render('components/loja/integrations', $this->viewData(['pagamentos' => 'Pagamentos', 'entregas' => 'Entregas'][$screen] ?? 'Integrações', "loja-{$screen}", $user, [
            'screen' => $screen,
            'stored' => $stored, 'rates' => Db::all('SELECT * FROM shop_shipping_rates ORDER BY position, id'),
            'mlConnected' => (new MercadoLivre())->connected(), 'mlNickname' => Secrets::get('mercadolivre')['nickname'] ?? '', 'instagram' => $screen === 'integracoes' ? InstagramAccount::status() : [],
        ]));
    }

    private function checkSettings(string $section, array $data): void
    {
        if ($section === 'pagamento') {
            $discount = $this->text($data, 'payment_pix_discount', 10);
            if ($discount !== '' && (($value = Money::parse($discount)) === null || $value < 0 || $value > Pricing::MAX_PIX_PERCENT * 100)) {
                throw new ShopException('O desconto no Pix vai de 0 a ' . Pricing::MAX_PIX_PERCENT . '%.');
            }
            if ((int)$this->text($data, 'payment_installments_free', 3) > (int)$this->text($data, 'payment_installments', 3)) {
                throw new ShopException('As parcelas sem juros não podem passar do máximo de parcelas.');
            }
        }
        if ($section === 'medicao') {
            foreach (['analytics.ga4' => 'O código do Google Analytics começa com G-. Copie de Administrador, Fluxos de dados.', 'analytics.meta_pixel' => 'O pixel da Meta é só o número do conjunto de dados.'] as $name => $message) {
                $value = $this->text($data, str_replace('.', '_', $name), 40);
                if ($value !== '' && !preg_match(Tracking::FORMATS[$name], $value)) {
                    throw new ShopException($message);
                }
            }
        }
    }

    private function saveRate(array $data): array
    {
        $id = (int)($data['rate_id'] ?? 0);
        if (!empty($data['remove'])) {
            Db::run('DELETE FROM shop_shipping_rates WHERE id=:id', ['id' => $id]);
        } else {
            $states = array_filter(array_map('trim', explode(',', strtoupper((string)($data['states'] ?? '')))));
            if (array_filter($states, static fn(string $uf): bool => !preg_match('/^[A-Z]{2}$/', $uf))) {
                throw new ShopException('Escreva as UFs separadas por vírgula, como MG, SP, RJ.');
            }
            $price = Money::parse($data['price'] ?? null);
            $name = $this->text($data, 'name', 120);
            if ($name === '' || $price === null) {
                throw new ShopException('Informe o nome e o preço da entrega.');
            }
            Db::insert('shop_shipping_rates', [
                'name' => $name, 'states' => implode(',', $states) ?: null, 'price' => Money::decimal($price), 'price_per_kg' => Money::decimal(Money::parse($data['price_per_kg'] ?? null) ?? 0),
                'days' => max(1, (int)($data['days'] ?? 5)), 'max_weight_g' => max(1, (int)($data['max_weight_kg'] ?? 30)) * 1000,
            ]);
        }
        Audit::record('update', 'shop_shipping_rates', $id ?: null);
        return ['reload' => true];
    }

    public function channels(?array $data): void
    {
        $user = $this->guard('shop.integrations');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                if ($data['action'] === 'suggest') {
                    try {
                        $category = (new MercadoLivre())->suggestCategory($this->text($data, 'title', 120));
                    } catch (\RuntimeException $exception) {
                        throw new ShopException($exception->getMessage());
                    }
                    return $category ?? throw new ShopException('Nenhuma categoria sugerida para este nome.');
                }
                $variantId = (int)($data['variant_id'] ?? 0);
                $price = Money::parse($data['price'] ?? null);
                $category = strtoupper($this->text($data, 'external_category', 40));
                if (!$price || !preg_match('/^MLB\d+$/', $category) || !Db::value('SELECT 1 FROM shop_variants WHERE id=:v', ['v' => $variantId])) {
                    throw new ShopException('Informe o preço e uma categoria no formato MLB1234.');
                }
                $attributes = [];
                foreach (preg_split('/\R/', (string)($data['attributes'] ?? '')) as $line) {
                    if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.+)$/', $line, $match)) {
                        $attributes[$match[1]] = trim($match[2]);
                    }
                }
                Db::run(
                    "INSERT INTO shop_channel_listings (channel, variant_id, external_category, listing_type, price, attributes_json) VALUES ('mercadolivre', :v, :c, :t, :p, :a)
                     ON DUPLICATE KEY UPDATE external_category=VALUES(external_category), listing_type=VALUES(listing_type), price=VALUES(price), attributes_json=VALUES(attributes_json), error=NULL",
                    ['v' => $variantId, 'c' => $category, 't' => ($data['listing_type'] ?? '') === 'gold_pro' ? 'gold_pro' : 'gold_special', 'p' => Money::decimal($price), 'a' => json_encode($attributes, JSON_UNESCAPED_UNICODE)]
                );
                $listing = Db::one("SELECT * FROM shop_channel_listings WHERE channel='mercadolivre' AND variant_id=:v", ['v' => $variantId]);
                $listing->external_id
                    ? Jobs::push('channel.sync', ['variant_id' => $variantId], "channel.sync:{$variantId}")
                    : Jobs::push('channel.publish', ['listing_id' => (int)$listing->id], "channel.publish:{$listing->id}");
                $this->message->success('Anúncio na fila. O resultado aparece aqui em instantes.')->flash();
                return ['redirect' => url('/painel/loja/canais')];
            });
            return;
        }
        $variants = Db::all(
            "SELECT v.id, v.sku, v.options_json, v.price, v.stock-v.reserved available, p.name, l.external_id, l.external_category, l.listing_type, l.price channel_price, l.permalink, l.status, l.error, l.synced_at, l.attributes_json
             FROM shop_variants v JOIN shop_products p ON p.id=v.product_id AND p.status='active' LEFT JOIN shop_channel_listings l ON l.variant_id=v.id AND l.channel='mercadolivre'
             WHERE v.active=1 ORDER BY p.name, v.position LIMIT 300"
        );
        echo $this->view->render('components/loja/channels', $this->viewData('Mercado Livre', 'loja-canais', $user, ['variants' => $variants, 'connected' => (new MercadoLivre())->connected()]));
    }

    public function mercadoLivreConnect(): void
    {
        $this->guard('shop.integrations');
        $state = bin2hex(random_bytes(16));
        (new Session())->set('ml_state', $state);
        try {
            header('Location: ' . MercadoLivre::authorizationUrl($state));
        } catch (ShopException $exception) {
            $this->message->warning($exception->getMessage())->flash();
            redirect('/painel/loja/integracoes');
        }
    }

    public function mercadoLivreReturn(): void
    {
        $this->guard('shop.integrations');
        $session = new Session();
        $expected = (string)$session->ml_state;
        $session->unset('ml_state');
        if ($expected === '' || !hash_equals($expected, (string)($_GET['state'] ?? '')) || empty($_GET['code'])) {
            $this->message->error('A autorização do Mercado Livre não foi concluída. Tente de novo.')->flash();
        } else {
            try {
                (new MercadoLivre())->connect((string)$_GET['code']);
                $this->message->success('Conta do Mercado Livre conectada.')->flash();
            } catch (\RuntimeException $exception) {
                $this->message->error($exception->getMessage())->flash();
            }
        }
        redirect('/painel/loja/integracoes');
    }

    /** Mantém a formatação do editor e tira o que executa código. */
    private function html(string $html): string
    {
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><h4><a><table><thead><tbody><tr><th><td><blockquote>');
        if (trim($html) === '') {
            return '';
        }
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        foreach ((new \DOMXPath($document))->query('//@*') as $attribute) {
            $safe = $attribute->nodeName === 'href' && preg_match('~^(https?://|/|mailto:)~i', trim($attribute->nodeValue));
            if (!$safe) {
                $attribute->ownerElement->removeAttribute($attribute->nodeName);
            }
        }
        $clean = '';
        foreach ($document->getElementsByTagName('div')->item(0)->childNodes as $node) {
            $clean .= $document->saveHTML($node);
        }
        return $clean;
    }

    protected function pagination(string $path, int $total): Pager
    {
        $query = array_diff_key($_GET, ['p' => 1, 'route' => 1]);
        // O paginador troca a palavra "page" do link pelo número.
        $pager = new Pager(url($path) . '?' . ($query ? str_ireplace('page', '', http_build_query($query)) . '&' : '') . 'p=page');
        $pager->pager($total, 20, max(1, (int)($_GET['p'] ?? 1)));
        return $pager;
    }
}
