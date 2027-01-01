<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Core\Session;
use Source\Services\Shop\Ai\Providers;
use Source\Services\Shop\Ai\Usage;
use Source\Services\Shop\Brands;
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Channel\MercadoLivre;
use Source\Services\Shop\Channels;
use Source\Services\Shop\Coupons;
use Source\Services\Shop\Db;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Money;
use Source\Services\Shop\Payment\AsaasGateway;
use Source\Services\Shop\PlanLimits;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\Shipments;
use Source\Services\Shop\Shipping\CarrierException;
use Source\Services\Shop\Shipping\MelhorEnvio;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\SizeGuide;
use Source\Services\Shop\Stock;
use Source\Services\Shop\Store;
use Source\Services\Shop\Suggestions;
use Source\Support\Audit;
use Source\Support\Pager;
use Source\Support\Upload;

/** Área da loja no painel. Reaproveita sessão, permissões, auditoria e layout do Organic Code. */
class Shop extends Studio
{
    /** Partes de um conjunto. */
    public const SLOT_LIMIT = 4;

    private const SECRET_FIELDS = [
        'mercadopago' => ['access_token', 'webhook_secret'],
        'asaas' => ['api_key'],
        'melhorenvio' => ['token'],
        'mercadolivre' => ['client_id', 'client_secret'],
    ];

    private const SETTING_FIELDS = [
        'pagamento' => ['payment.pix.key', 'payment.pix.name', 'payment.pix.city', 'payment.pix.discount', 'payment.pix.promo_only.enabled', 'payment.installments', 'payment.installments_free', 'payment.installment_min', 'payment.pix.enabled', 'payment.mercadopago.enabled', 'payment.asaas.enabled', 'payment.demo.enabled', 'order.pending_hours'],
        'entrega' => ['shipping.origin_zipcode', 'shipping.free_over', 'shipping.handling_days', 'shipping.pickup.label', 'store.document', 'store.state_register', 'shipping.table.enabled', 'shipping.pickup.enabled', 'shipping.melhorenvio.enabled', 'shipping.melhorenvio.sandbox'],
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
            'low' => Db::all("SELECT v.sku, v.options_json, v.stock-v.reserved available, p.id product_id, p.name FROM shop_variants v JOIN shop_products p ON p.id=v.product_id AND p.status IN ('active','set') WHERE v.active=1 AND v.stock-v.reserved<=3 ORDER BY available, p.name LIMIT 8"),
            'attention' => Db::all("SELECT e.*, o.number FROM shop_order_events e JOIN shop_orders o ON o.id=e.order_id WHERE e.type='attention' ORDER BY e.id DESC LIMIT 5"),
            'failedJobs' => (int)Db::value("SELECT COUNT(*) FROM shop_jobs WHERE status='failed'"),
        ]));
    }

    public function products(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        $search = trim((string)($_GET['q'] ?? ''));
        $status = in_array($_GET['status'] ?? '', ['draft', 'active', 'archived', 'set'], true) ? $_GET['status'] : '';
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
                "SELECT p.*, COALESCE((SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY position, id LIMIT 1),
                        (SELECT g.path FROM shop_bundle_items m JOIN shop_bundle_images g ON g.bundle_id=m.bundle_id WHERE m.product_id=p.id ORDER BY g.position, g.id LIMIT 1)) image, COUNT(v.id) variants,
                        MIN(v.price) price_min, MAX(v.price) price_max, COALESCE(SUM(v.stock-v.reserved),0) available
                 FROM shop_products p LEFT JOIN shop_variants v ON v.product_id=p.id WHERE {$where} GROUP BY p.id ORDER BY p.id DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}",
                $params
            ),
            'sets' => self::setsOf(), 'search' => $search, 'status' => $status, 'paginator' => $pager->render('studio-pagination'),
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
                if ($data['action'] === 'ungroup' && $product) {
                    return $this->ungroup((int)($data['set'] ?? 0), $product);
                }
                $data = self::unpackGrid($data);
                if (!empty($data['set']['on'])) {
                    return $this->saveSet($data, $product, (int)$user->id);
                }
                $paths = $this->uploadImages('images', $data);
                $productId = Db::transaction(function () use ($data, $product, $user): int {
                    $id = $this->saveProduct($data, $product, (int)$user->id);
                    Bundles::release();
                    return $id;
                });
                $this->storeImages($productId, $data, $paths);
                Audit::record($product ? 'update' : 'create', 'shop_products', $productId, ['name' => $product->name ?? null, 'status' => $product->status ?? null], ['name' => $data['name'], 'status' => $data['status'] ?? 'draft']);
                $this->message->success('Produto salvo.')->flash();
                return ['redirect' => url("/painel/loja/produto/{$productId}" . ($product && self::setsOf($productId) ? '?conjunto=0' : ''))];
            });
            return;
        }
        $sets = $id ? self::setsOf($id) : [];
        $asked = (string)($_GET['conjunto'] ?? (count($sets) === 1 ? array_key_first($sets) : ''));
        $set = $sets[(int)$asked] ?? null;
        if ($set && (int)$set->pieces[0]->id !== $id) {
            redirect("/painel/loja/produto/{$set->pieces[0]->id}?conjunto={$set->id}");
        }
        $parts = [];
        foreach ($set ? array_slice($set->pieces, 1) : [] as $piece) {
            $part = Catalog::productById((int)$piece->id);
            $part->label = (string)$piece->label;
            $part->others = array_diff(array_column(self::setsOf((int)$piece->id), 'name', 'id'), [$set->name]);
            $parts[] = $part;
        }
        if ($set) {
            // À venda, vale a situação das peças, que também muda fora daqui. Em rascunho ou arquivado, a escolha guardada.
            $states = array_intersect(array_map(static fn(object $p): string => $p->status, [$product, ...$parts]), ['active', 'set']);
            $set->apart = $states ? in_array('active', $states, true) : $set->apart;
        }
        echo $this->view->render('components/loja/product', $this->viewData($set ? 'Editar conjunto' : ($product ? 'Editar produto' : 'Novo produto'), 'loja-produtos', $user, [
            'sets' => $sets, 'set' => $set, 'parts' => $parts, 'starting' => $asked === 'novo' && !$set, 'setPhotos' => $set ? Db::all('SELECT * FROM shop_bundle_images WHERE bundle_id=:b ORDER BY position, id', ['b' => $set->id]) : [], 'shown' => $set ? Bundles::find($set->slug) : null, 'shortage' => $set ? Bundles::shortageLabel(Bundles::shortage((int)$set->id)) : '',
            'product' => $product, 'categories' => Catalog::categories(false), 'options' => Store::profile('options', []), 'attributes' => Store::profile('attributes', []),
            'ai' => Providers::on() ? (object)['real' => Providers::current()->real(), 'limit' => Usage::limit(Usage::PRODUCT), 'left' => Usage::left(Usage::PRODUCT)] : null,
            'suggested' => $product ? Suggestions::chosen($id) : [], 'others' => Db::all("SELECT id, name FROM shop_products WHERE status<>'archived' AND id<>:id ORDER BY name", ['id' => $id]),
            'moves' => $product ? Db::all('SELECT m.*, v.sku FROM shop_stock_moves m JOIN shop_variants v ON v.id=m.variant_id WHERE v.product_id=:p ORDER BY m.id DESC LIMIT 10', ['p' => $product->id]) : [],
        ]));
    }

    /**
     * Um cadastro só para o conjunto: esta tela é a primeira parte e "parts" traz as outras, novas ou já cadastradas.
     * Por baixo, cada parte é um produto, com a própria grade e o próprio estoque.
     */
    private function saveSet(array $data, ?object $product, int $userId): array
    {
        $typed = (array)$data['set'];
        $id = is_scalar($typed['id'] ?? null) ? (int)$typed['id'] : 0;
        $name = $this->text($typed, 'name', 160) ?: throw new ShopException('Dê um nome ao conjunto.');
        $percent = $this->percent($typed['percent'] ?? null, true);
        $rows = array_slice(array_filter((array)($data['parts'] ?? []), 'is_array'), 0, self::SLOT_LIMIT - 1, true) ?: throw new ShopException('O conjunto precisa de pelo menos duas partes.');
        // À venda sem a venda separada, a peça só aparece dentro do conjunto.
        $status = ($data['status'] ?? '') === 'active' && empty($typed['apart']) ? 'set' : (string)($data['status'] ?? 'draft');
        $title = fn(array $from, string $label): string => $this->text($from, 'name', 180) ?: mb_substr(trim("{$label} {$name}"), 0, 180);
        $labels = [$this->text($typed, 'label', 60) ?: 'Parte 1'];
        $main = ['status' => $status, 'name' => $title($data, $labels[0])] + $data;
        $others = [];
        foreach ($rows as $key => $row) {
            $labels[] = $label = $this->text($row, 'label', 60) ?: 'Parte ' . (count($labels) + 1);
            $linked = is_scalar($row['link'] ?? null) ? (int)$row['link'] : 0;
            $partId = $linked ?: (is_scalar($row['id'] ?? null) ? (int)$row['id'] : 0);
            $part = $partId ? Catalog::productById($partId) : null;
            if ($partId && !$part) {
                throw new ShopException("O produto de {$label} não existe mais.");
            }
            $others[$key] = [$linked ? null : $this->partData($row, $main, $part, $title($row, $label)), $part];
        }
        // As fotos entram antes de gravar, para uma imagem inválida não deixar o conjunto pela metade.
        $photos = $this->wholePhotos();
        $paths = [$this->uploadImages('images', $data)];
        foreach ($others as $key => [$fields]) {
            $paths[] = $fields ? $this->uploadImages("part_images_{$key}") : [];
        }
        $bundle = ['name' => $name, 'percent' => $percent, 'whole' => 1, 'match_option' => $this->text($typed, 'match_option', 60) ?: null, 'apart' => empty($typed['apart']) ? 0 : 1];
        [$id, $pieces] = Db::transaction(function () use ($id, $bundle, $main, $product, $others, $labels, $status, $userId): array {
            $pieces = [$this->saveProduct($main, $product, $userId)];
            foreach ($others as [$fields, $part]) {
                $pieces[] = $fields ? $this->saveProduct($fields, $part, $userId) : $this->linkPart($part, $status);
            }
            if (count(array_unique($pieces)) !== count($pieces)) {
                throw new ShopException('Escolha um produto diferente para cada parte.');
            }
            if ($id && Db::value('SELECT 1 FROM shop_bundles WHERE id=:id AND whole=1', ['id' => $id])) {
                Db::update('shop_bundles', $id, $bundle);
                Db::run('DELETE FROM shop_bundle_items WHERE bundle_id=:id', ['id' => $id]);
            } else {
                $id = Db::insert('shop_bundles', $bundle + ['slug' => Catalog::uniqueSlug('shop_bundles', $bundle['name'])]);
            }
            foreach ($pieces as $position => $piece) {
                Db::run('INSERT INTO shop_bundle_items (bundle_id, product_id, position, label) VALUES (:b, :p, :n, :l)', ['b' => $id, 'p' => $piece, 'n' => $position, 'l' => $labels[$position]]);
            }
            Bundles::release();
            return [$id, $pieces];
        });
        $this->storeWholePhotos($id, $data, $photos);
        $this->storeImages($pieces[0], $data, $paths[0]);
        foreach (array_values($others) as $i => [$fields]) {
            if ($fields) {
                $this->storeImages($pieces[$i + 1], $fields, $paths[$i + 1]);
            }
        }
        Audit::record('update', 'shop_bundles', $id, [], $bundle + ['products' => $pieces, 'status' => $status]);
        $this->message->success('Conjunto salvo.')->flash();
        return ['redirect' => url("/painel/loja/produto/{$pieces[0]}?conjunto={$id}")];
    }

    /** O que a tela do conjunto não pergunta para a parte vem do cadastro dela ou, se for nova, do da primeira. */
    private function partData(array $row, array $main, ?object $part, string $name): array
    {
        $keep = $part ? [
            'subtitle' => $part->subtitle, 'description' => $part->description, 'brand' => $part->brand, 'ncm' => $part->ncm, 'featured' => $part->featured,
            'min_quantity' => $part->min_quantity, 'max_quantity' => $part->max_quantity, 'attributes' => $part->attributes, 'suggestions' => Suggestions::chosen((int)$part->id), 'no_promo' => $part->no_promo,
        ] : array_intersect_key($main, array_flip(['brand', 'ncm', 'attributes', 'min_quantity', 'max_quantity', 'no_promo']));
        return ['name' => $name, 'status' => $main['status']] + array_intersect_key($row, array_flip(['categories', 'size_chart', 'size_guide', 'variants', 'image_position', 'image_option', 'remove_images'])) + $keep;
    }

    private function linkPart(object $part, string $status): int
    {
        if ($part->status === 'archived') {
            throw new ShopException("{$part->name} está arquivado.");
        }
        if (in_array($status, ['active', 'set'], true) && $part->status !== $status) {
            Db::update('shop_products', (int)$part->id, ['status' => $status]);
            self::tellChannels($part);
        }
        return (int)$part->id;
    }

    private static function tellChannels(object $product): void
    {
        foreach ($product->variants as $variant) {
            Jobs::push('channel.sync', ['variant_id' => (int)$variant->id], "channel.sync:{$variant->id}");
        }
    }

    private function ungroup(int $id, object $product): array
    {
        $set = self::setsOf((int)$product->id)[$id] ?? throw new ShopException('Este conjunto não existe mais.');
        Db::run('DELETE FROM shop_bundles WHERE id=:id', ['id' => $id]);
        Bundles::release();
        Audit::record('delete', 'shop_bundles', $id, ['name' => $set->name]);
        $this->message->success('Conjunto desfeito. As partes continuam em Produtos.')->flash();
        return ['redirect' => url("/painel/loja/produto/{$product->id}")];
    }

    /** @return array<int,object> conjuntos com esta peça, ou todos, com as partes em "pieces" */
    private static function setsOf(?int $productId = null): array
    {
        $sets = [];
        foreach (Db::all(
            'SELECT b.id, b.name, b.slug, b.percent, b.match_option, b.apart, b.active, i.product_id, i.label FROM shop_bundles b JOIN shop_bundle_items i ON i.bundle_id=b.id WHERE b.whole=1'
            . ($productId ? ' AND EXISTS (SELECT 1 FROM shop_bundle_items m WHERE m.bundle_id=b.id AND m.product_id=:p)' : '') . ' ORDER BY b.id DESC, i.position, i.product_id',
            $productId ? ['p' => $productId] : []
        ) as $row) {
            $sets[(int)$row->id] ??= (object)['id' => (int)$row->id, 'name' => $row->name, 'slug' => $row->slug, 'percent' => $row->percent, 'match_option' => $row->match_option, 'apart' => (bool)$row->apart, 'active' => (bool)$row->active, 'pieces' => []];
            $sets[(int)$row->id]->pieces[] = (object)['id' => (int)$row->product_id, 'label' => $row->label];
        }
        return $sets;
    }

    /** As variações chegam juntas num campo só: o PHP ignora, sem avisar, os campos depois do milésimo. */
    private static function unpackGrid(array $data): array
    {
        $pairs = is_string($data['grid'] ?? null) ? json_decode($data['grid'], true) : null;
        foreach (is_array($pairs) ? $pairs : [] as $pair) {
            if (!is_array($pair) || !is_string($pair[0] ?? null) || !is_string($pair[1] ?? null) || !preg_match('/^(variants|parts\[\w+\]\[variants\])\[/', $pair[0])) {
                continue;
            }
            preg_match_all('/[^\[\]]+/', $pair[0], $keys);
            $place = &$data;
            foreach ($keys[0] as $key) {
                $place = is_array($place) ? $place : [];
                $place = &$place[$key];
            }
            $place = $pair[1];
            unset($place);
        }
        return $data;
    }

    /** @return list<string> fotos enviadas agora */
    protected function wholePhotos(): array
    {
        $paths = [];
        foreach (array_keys((array)($_FILES['photos']['name'] ?? [])) as $i) {
            if ($path = $this->uploadedImage('photos', 'modelo', $i, 1600)) {
                $paths[] = $path;
            }
        }
        return $paths;
    }

    protected function storeWholePhotos(int $id, array $data, array $new): void
    {
        foreach (array_map('intval', (array)($data['remove_photos'] ?? [])) as $photo) {
            Db::run('DELETE FROM shop_bundle_images WHERE id=:i AND bundle_id=:b', ['i' => $photo, 'b' => $id]);
        }
        foreach ((array)($data['photo_position'] ?? []) as $photo => $position) {
            Db::run('UPDATE shop_bundle_images SET position=:o, option_value=:v WHERE id=:i AND bundle_id=:b', ['o' => (int)$position, 'v' => $this->text((array)($data['photo_option'] ?? []), (string)$photo, 120) ?: null, 'i' => (int)$photo, 'b' => $id]);
        }
        $next = (int)Db::value('SELECT COALESCE(MAX(position),0) FROM shop_bundle_images WHERE bundle_id=:b', ['b' => $id]);
        foreach ($new as $path) {
            Db::insert('shop_bundle_images', ['bundle_id' => $id, 'path' => $path, 'option_value' => $this->text($data, 'photos_option', 120) ?: null, 'position' => ++$next]);
        }
    }

    protected function percent(mixed $typed, bool $zero = false): string
    {
        $value = Money::parse(is_scalar($typed) ? (string)$typed : null) ?? 0;
        if ($value > 9000 || $value < 0 || (!$zero && $value === 0)) {
            throw new ShopException('Informe um desconto de até 90%.');
        }
        return Money::decimal($value);
    }

    private function deleteProduct(object $product): array
    {
        if ($sets = self::setsOf((int)$product->id)) {
            throw new ShopException('Este produto faz parte de um conjunto: ' . implode(', ', array_column($sets, 'name')) . '. Desfaça o conjunto antes.');
        }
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

    protected function saveProduct(array $data, ?object $product, int $userId): int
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
            'status' => in_array($data['status'] ?? '', ['draft', 'active', 'archived', 'set'], true) ? $data['status'] : 'draft', 'featured' => empty($data['featured']) ? 0 : 1, 'no_promo' => empty($data['no_promo']) ? 0 : 1,
            'attributes_json' => json_encode($attributes, JSON_UNESCAPED_UNICODE), 'size_chart_json' => json_encode($chart, JSON_UNESCAPED_UNICODE),
        ];
        if (isset(SizeGuide::MODES[$mode = $this->text($data, 'size_guide', 10)])) {
            $row['size_guide'] = $mode;
        }
        // As outras partes de um conjunto não trazem estes campos, e o que já têm fica.
        foreach (['seo_title' => 70, 'seo_description' => 160] as $field => $length) {
            if (isset($data[$field])) {
                $row[$field] = $this->text($data, $field, $length) ?: null;
            }
        }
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
            self::tellChannels($product);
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
            $price = Money::parse($row['price'] ?? null);
            if ($sku === '' && !$price) {
                continue;
            }
            if ($price === null || $price <= 0) {
                throw new ShopException("Informe o preço do SKU {$sku}.");
            }
            $options = [];
            foreach (array_keys(Store::profile('options', [])) as $option) {
                if (($value = $this->text((array)($row['options'] ?? []), $option, 60)) !== '') {
                    $options[$option] = $value;
                }
            }
            $sku = $sku ?: self::newSku($productId, $options);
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

    /** SKU de quem deixou o campo vazio: o começo de cada palavra do nome e das opções, como TOP-SOL-PRE-M. */
    private static function newSku(int $productId, array $options): string
    {
        $short = static fn(string $text, int $words): array => array_map(static fn(string $w): string => substr($w, 0, 3), array_slice(array_values(array_diff(explode('-', str_slug($text)), ['de', 'da', 'do', 'e', ''])), 0, $words));
        $name = (string)Db::value('SELECT name FROM shop_products WHERE id=:p', ['p' => $productId]);
        $parts = [...$short($name, 6), ...array_merge(...array_map(static fn(string $v): array => [implode('', $short($v, 2))], array_values($options)))];
        $base = mb_strtoupper(substr(implode('-', array_filter($parts)), 0, 70)) ?: "P{$productId}";
        for ($n = 1, $sku = $base; Db::value('SELECT 1 FROM shop_variants WHERE sku=:s', ['s' => $sku]); $sku = $base . '-' . ++$n);
        return $sku;
    }

    /** @return list<string> fotos enviadas agora e, com $data, a escolhida na biblioteca */
    private function uploadImages(string $field, array $data = []): array
    {
        $paths = [];
        if ($selected = $this->safeMediaSelection((string)($data['library_cover'] ?? ''))) {
            $paths[] = $selected;
        }
        foreach (array_keys((array)($_FILES[$field]['name'] ?? [])) as $i) {
            if ($path = $this->uploadedImage($field, 'produto', $i, 1600)) {
                $paths[] = $path;
            }
        }
        return $paths;
    }

    /** @param list<string> $paths fotos novas */
    private function storeImages(int $productId, array $data, array $paths): void
    {
        foreach (array_map('intval', (array)($data['remove_images'] ?? [])) as $imageId) {
            $image = Db::one('SELECT * FROM shop_product_images WHERE id=:i AND product_id=:p', ['i' => $imageId, 'p' => $productId]);
            if ($image) {
                Db::run('DELETE FROM shop_product_images WHERE id=:i', ['i' => $imageId]);
                if (!Db::value('SELECT 1 FROM shop_order_items WHERE image=:x UNION SELECT 1 FROM shop_product_images WHERE path=:x UNION SELECT 1 FROM shop_bundle_images WHERE path=:x LIMIT 1', ['x' => $image->path])) {
                    (new Upload())->remove(dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . '/' . $image->path);
                }
            }
        }
        foreach ((array)($data['image_position'] ?? []) as $imageId => $position) {
            Db::run('UPDATE shop_product_images SET position=:o, option_value=:v WHERE id=:i AND product_id=:p', [
                'o' => (int)$position, 'v' => $this->text((array)($data['image_option'] ?? []), (string)$imageId, 60) ?: null, 'i' => (int)$imageId, 'p' => $productId,
            ]);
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
                $row = ['name' => $name, 'parent_id' => $parent ?: null, 'description' => $this->text($data, 'description', 500) ?: null, 'position' => (int)($data['position'] ?? 0), 'active' => empty($data['active']) ? 0 : 1, 'no_promo' => empty($data['no_promo']) ? 0 : 1];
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
        echo $this->view->render('components/loja/coupons', $this->viewData('Cupons', 'loja-cupons', $user, ['coupons' => Db::all('SELECT * FROM shop_coupons WHERE wheel_id IS NULL ORDER BY active DESC, id DESC')]));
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
                if ($section === 'pagamento' && Store::enabled('payment.asaas.enabled') && (!empty($data['asaas_api_key']) || empty(Secrets::get('asaas')['listening']))) {
                    try {
                        (new AsaasGateway())->listen(CONF_MAIL_SUPPORT);
                    } catch (\RuntimeException $exception) {
                        $warning = 'Pagamento salvo, mas os avisos do Asaas não foram ligados. ' . $exception->getMessage();
                    }
                }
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
            'mlConnected' => (new MercadoLivre())->connected(), 'mlNickname' => Secrets::get('mercadolivre')['nickname'] ?? '',
        ]));
    }

    private function checkSettings(string $section, array $data): void
    {
        if ($section === 'pagamento') {
            if (!empty($data['payment_asaas_enabled'])) {
                if (!empty($data['payment_mercadopago_enabled'])) {
                    throw new ShopException('Escolha o Mercado Pago ou o Asaas. Com os dois ligados, o cliente veria Pix e cartão repetidos.');
                }
                $key = trim((string)($data['asaas_api_key'] ?? ''));
                if ($key !== '' && !str_starts_with($key, '$aact_')) {
                    throw new ShopException('A chave de API do Asaas começa com $aact_. Copie de Integrações, no site do Asaas.');
                }
                if ($key === '' && empty(Secrets::get('asaas')['api_key'])) {
                    throw new ShopException('Informe a chave de API do Asaas.');
                }
            }
            $discount = $this->text($data, 'payment_pix_discount', 10);
            if ($discount !== '' && (($value = Money::parse($discount)) === null || $value < 0 || $value > Pricing::MAX_PIX_PERCENT * 100)) {
                throw new ShopException('O desconto no Pix vai de 0 a ' . Pricing::MAX_PIX_PERCENT . '%.');
            }
            if ((int)$this->text($data, 'payment_installments_free', 3) > (int)$this->text($data, 'payment_installments', 3)) {
                throw new ShopException('As parcelas sem juros não podem passar do máximo de parcelas.');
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
                if (!Db::value("SELECT 1 FROM shop_variants v JOIN shop_products p ON p.id=v.product_id AND p.status='active' WHERE v.id=:v", ['v' => $variantId])) {
                    throw new ShopException('Só dá para anunciar um produto à venda. Peça vendida só no conjunto fica fora do Mercado Livre.');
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
