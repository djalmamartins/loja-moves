<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Bundles;
use Source\Services\Shop\Campaigns;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Coupons;
use Source\Services\Shop\Db;
use Source\Services\Shop\Money;
use Source\Services\Shop\Reviews;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Support\Audit;

/** Recursos para vender mais: kits, desconto progressivo, avaliações, carrinhos parados e avisos de chegada. */
class Marketing extends Shop
{
    public const KIT_LIMIT = 6;
    /** Partes de um conjunto montado pelo cliente. */
    public const SLOT_LIMIT = 4;

    public function promotions(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                match ($data['action']) {
                    'kit' => $this->saveKit($data),
                    'kit_toggle' => $this->toggle('shop_bundles', (int)($data['id'] ?? 0)),
                    'kit_delete' => $this->remove('shop_bundles', (int)($data['id'] ?? 0)),
                    'tier' => $this->saveTier($data),
                    'tier_toggle' => $this->toggle('shop_discount_tiers', (int)($data['id'] ?? 0)),
                    'tier_delete' => $this->remove('shop_discount_tiers', (int)($data['id'] ?? 0)),
                    default => throw new ShopException('Ação desconhecida.'),
                };
                return ['redirect' => url('/painel/loja/promocoes')];
            });
            return;
        }
        $kits = Db::all('SELECT * FROM shop_bundles ORDER BY active DESC, id DESC');
        foreach ($kits as $kit) {
            $kit->products = Db::all(
                "SELECT p.id, p.name, p.status, i.label, (SELECT COALESCE(SUM(GREATEST(CAST(v.stock AS SIGNED)-v.reserved,0)),0) FROM shop_variants v WHERE v.product_id=p.id AND v.active=1) available
                 FROM shop_bundle_items i JOIN shop_products p ON p.id=i.product_id WHERE i.bundle_id=:b ORDER BY i.position",
                ['b' => $kit->id]
            );
            $kit->images = $kit->whole ? Db::all('SELECT * FROM shop_bundle_images WHERE bundle_id=:b ORDER BY position, id', ['b' => $kit->id]) : [];
            $kit->out = $kit->active && $kit->whole && !Bundles::find($kit->slug);
            $kit->slots = Bundles::slots((int)$kit->id);
            foreach ($kit->slots as $slot) {
                $slot->empty = !Bundles::choices($slot->categories);
            }
        }
        echo $this->view->render('components/loja/promotions', $this->viewData('Promoções', 'loja-promocoes', $user, [
            'kits' => $kits, 'editing' => array_values(array_filter($kits, static fn(object $k): bool => (int)$k->id === (int)($_GET['editar'] ?? 0)))[0] ?? null,
            'products' => Db::all("SELECT id, name FROM shop_products WHERE status='active' ORDER BY name"), 'categories' => Catalog::categories(), 'optionNames' => array_map('strval', array_keys(Catalog::optionValues())),
            'tiers' => Db::all('SELECT t.*, c.name category FROM shop_discount_tiers t LEFT JOIN shop_categories c ON c.id=t.category_id ORDER BY t.active DESC, t.kind, t.minimum'),
        ]));
    }

    /** Promoções com data e hora e brindes por valor. */
    public function campaigns(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $id = (int)($data['id'] ?? 0);
                match ($data['action']) {
                    'campaign' => $this->saveCampaign($data),
                    'campaign_toggle' => $this->toggle('shop_campaigns', $id),
                    'campaign_delete' => $this->remove('shop_campaigns', $id),
                    'gift' => $this->saveGift($data),
                    'gift_toggle' => $this->toggle('shop_gifts', $id),
                    'gift_delete' => $this->remove('shop_gifts', $id),
                    default => throw new ShopException('Ação desconhecida.'),
                };
                return ['redirect' => url('/painel/loja/ofertas')];
            });
            return;
        }
        $editing = Db::one('SELECT * FROM shop_campaigns WHERE id=:id', ['id' => (int)($_GET['editar'] ?? 0)]);
        if ($editing) {
            $editing->products = array_map(static fn(object $r): int => (int)$r->product_id, Db::all('SELECT product_id FROM shop_campaign_products WHERE campaign_id=:c', ['c' => $editing->id]));
        }
        echo $this->view->render('components/loja/campaigns', $this->viewData('Ofertas e brindes', 'loja-ofertas', $user, [
            'campaigns' => Db::all('SELECT c.*, k.name category, (SELECT COUNT(*) FROM shop_campaign_products p WHERE p.campaign_id=c.id) products FROM shop_campaigns c LEFT JOIN shop_categories k ON k.id=c.category_id ORDER BY (c.ends_at>NOW()) DESC, c.starts_at LIMIT 60'),
            'editing' => $editing, 'categories' => Catalog::categories(), 'products' => Db::all("SELECT id, name FROM shop_products WHERE status<>'archived' ORDER BY name"),
            'gifts' => Db::all('SELECT g.*, p.name, v.sku, v.options_json, v.stock-v.reserved available FROM shop_gifts g JOIN shop_variants v ON v.id=g.variant_id JOIN shop_products p ON p.id=v.product_id ORDER BY g.active DESC, g.minimum'),
            'variants' => Db::all("SELECT v.id, v.sku, v.options_json, p.name, p.status FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.active=1 AND p.status<>'archived' ORDER BY p.name, v.position, v.id"),
        ]));
    }

    private function saveCampaign(array $data): void
    {
        $id = (int)($data['id'] ?? 0);
        $name = $this->text($data, 'name', 160);
        if ($name === '') {
            throw new ShopException('Dê um nome à promoção.');
        }
        $scope = isset(Campaigns::SCOPES[$data['scope'] ?? '']) ? $data['scope'] : 'all';
        $category = $scope === 'category' ? (int)($data['category_id'] ?? 0) : 0;
        if ($scope === 'category' && !Db::value('SELECT 1 FROM shop_categories WHERE id=:id', ['id' => $category])) {
            throw new ShopException('Escolha a categoria.');
        }
        $products = $scope === 'products' ? array_unique(array_filter(array_map('intval', (array)($data['products'] ?? [])))) : [];
        if ($scope === 'products' && !$products) {
            throw new ShopException('Escolha pelo menos um produto.');
        }
        [$from, $to] = $this->period($data);
        if (!$from || !$to) {
            throw new ShopException('Informe quando a promoção começa e quando acaba.');
        }
        $row = ['name' => $name, 'percent' => $this->percent($data['percent'] ?? null), 'scope' => $scope, 'category_id' => $category ?: null, 'starts_at' => $from, 'ends_at' => $to];
        $id = Db::transaction(static function () use ($id, $row, $products): int {
            if ($id && Db::value('SELECT 1 FROM shop_campaigns WHERE id=:id', ['id' => $id])) {
                Db::update('shop_campaigns', $id, $row);
                Db::run('DELETE FROM shop_campaign_products WHERE campaign_id=:id', ['id' => $id]);
            } else {
                $id = Db::insert('shop_campaigns', $row);
            }
            foreach ($products as $product) {
                Db::run('INSERT INTO shop_campaign_products (campaign_id, product_id) SELECT :c, id FROM shop_products WHERE id=:p', ['c' => $id, 'p' => $product]);
            }
            return $id;
        });
        Audit::record('update', 'shop_campaigns', $id, [], $row + ['products' => $products]);
    }

    private function saveGift(array $data): void
    {
        $minimum = Money::parse($data['minimum'] ?? null) ?? 0;
        if ($minimum <= 0) {
            throw new ShopException('Informe a partir de que valor o brinde vale.');
        }
        $variant = (int)($data['variant_id'] ?? 0);
        if (!Db::value('SELECT 1 FROM shop_variants WHERE id=:v AND active=1', ['v' => $variant])) {
            throw new ShopException('Escolha o produto que vai de brinde.');
        }
        [$from, $to] = $this->period($data);
        $row = ['variant_id' => $variant, 'minimum' => Money::decimal($minimum), 'starts_at' => $from, 'ends_at' => $to];
        Audit::record('create', 'shop_gifts', Db::insert('shop_gifts', $row), [], $row);
    }

    /** @return array{0:?string,1:?string} começo e fim digitados no formulário; vazio é sem limite */
    protected function period(array $data): array
    {
        $read = function (string $key) use ($data): ?string {
            $typed = $this->text($data, $key, 20);
            if ($typed === '') {
                return null;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($typed, 0, 16));
            if (!$date || $date->format('Y-m-d\TH:i') !== substr($typed, 0, 16)) {
                throw new ShopException('Confira as datas digitadas.');
            }
            return $date->format('Y-m-d H:i:s');
        };
        [$from, $to] = [$read('starts_at'), $read('ends_at')];
        if ($from && $to && $from >= $to) {
            throw new ShopException('O fim precisa ser depois do começo.');
        }
        return [$from, $to];
    }

    private function saveKit(array $data): void
    {
        $id = (int)($data['id'] ?? 0);
        $name = $this->text($data, 'name', 160);
        if ($name === '') {
            throw new ShopException('Dê um nome ao kit.');
        }
        $percent = $this->percent($data['percent'] ?? null, true);
        $slots = ($data['kind'] ?? '') === 'choose' ? $this->slots($data) : [];
        $whole = ($data['kind'] ?? '') === 'whole';
        $labels = $whole ? $this->pieces($data) : [];
        $products = $slots ? [] : ($whole ? array_keys($labels) : array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($data['products'] ?? []))))), 0, self::KIT_LIMIT));
        if (!$slots && count($products) < 2) {
            throw new ShopException('Escolha pelo menos dois produtos diferentes.');
        }
        if ($products && (int)Db::value("SELECT COUNT(*) FROM shop_products WHERE status='active' AND id IN (" . implode(',', $products) . ')') !== count($products)) {
            throw new ShopException('Um dos produtos não está à venda.');
        }
        $row = ['name' => $name, 'percent' => $percent, 'description' => $this->text($data, 'description', 500) ?: null, 'whole' => (int)$whole, 'match_option' => $whole ? $this->text($data, 'match_option', 60) ?: null : null];
        $image = $this->uploadedImage('image', 'kit', null, 1600);
        if ($image || !empty($data['remove_image'])) {
            $row['image'] = $image;
        }
        // Antes de gravar, para uma foto inválida não deixar o modelo pela metade.
        $photos = $whole ? $this->wholePhotos() : [];
        $id = Db::transaction(static function () use ($id, $row, $name, $products, $slots, $labels): int {
            if ($id && Db::value('SELECT 1 FROM shop_bundles WHERE id=:id', ['id' => $id])) {
                Db::update('shop_bundles', $id, $row);
                Db::run('DELETE FROM shop_bundle_items WHERE bundle_id=:id', ['id' => $id]);
                Db::run('DELETE FROM shop_bundle_slots WHERE bundle_id=:id', ['id' => $id]);
            } else {
                $id = Db::insert('shop_bundles', $row + ['slug' => Catalog::uniqueSlug('shop_bundles', $name)]);
            }
            foreach ($products as $position => $product) {
                Db::run('INSERT INTO shop_bundle_items (bundle_id, product_id, position, label) VALUES (:b, :p, :n, :l)', ['b' => $id, 'p' => $product, 'n' => $position, 'l' => ($labels[$product] ?? '') ?: null]);
            }
            foreach ($slots as $position => $slot) {
                Db::insert('shop_bundle_slots', $slot + ['bundle_id' => $id, 'position' => $position]);
            }
            return $id;
        });
        if ($whole) {
            $this->storeWholePhotos($id, $data, $photos);
        }
        Audit::record('update', 'shop_bundles', $id, [], $row + ['products' => $products, 'slots' => $slots]);
    }

    /** @return array<int,string> produto => nome da peça no modelo completo ("Parte de cima"), na ordem do formulário */
    private function pieces(array $data): array
    {
        $pieces = [];
        foreach (array_slice(array_filter((array)($data['pieces'] ?? []), 'is_array'), 0, self::SLOT_LIMIT) as $row) {
            $product = is_scalar($row['product'] ?? null) ? (int)$row['product'] : 0;
            $label = $this->text($row, 'label', 60);
            if (!$product && $label !== '') {
                throw new ShopException("Escolha o produto de {$label}.");
            }
            if ($product) {
                $pieces[$product] = $label;
            }
        }
        return $pieces;
    }

    /** @return list<string> fotos enviadas agora */
    private function wholePhotos(): array
    {
        $paths = [];
        foreach (array_keys((array)($_FILES['photos']['name'] ?? [])) as $i) {
            if ($path = $this->uploadedImage('photos', 'modelo', $i, 1600)) {
                $paths[] = $path;
            }
        }
        return $paths;
    }

    private function storeWholePhotos(int $id, array $data, array $new): void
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

    /** @return list<array{label:string,category_id:int}> partes do conjunto; sem nome, vale o da categoria */
    private function slots(array $data): array
    {
        $names = array_column(Catalog::categories(), 'name', 'id');
        $slots = [];
        foreach (array_slice(array_filter((array)($data['slots'] ?? []), 'is_array'), 0, self::SLOT_LIMIT) as $row) {
            $category = is_scalar($row['category'] ?? null) ? (int)$row['category'] : 0;
            $label = $this->text($row, 'label', 60);
            if (!$category && $label !== '') {
                throw new ShopException("Escolha a categoria de {$label}.");
            }
            if ($category) {
                $slots[] = ['label' => $label ?: mb_substr($names[$category] ?? throw new ShopException('Categoria não encontrada.'), 0, 60), 'category_id' => isset($names[$category]) ? $category : throw new ShopException('Categoria não encontrada.')];
            }
        }
        return count($slots) > 1 ? $slots : throw new ShopException('Escolha a categoria de pelo menos duas partes.');
    }

    private function saveTier(array $data): void
    {
        $kind = ($data['kind'] ?? '') === 'subtotal' ? 'subtotal' : 'quantity';
        $minimum = Money::parse($data['minimum'] ?? null) ?? 0;
        if ($kind === 'quantity' && ($minimum < 200 || $minimum % 100)) {
            throw new ShopException('Informe a quantidade de peças, a partir de 2.');
        }
        if ($minimum <= 0) {
            throw new ShopException('Informe a partir de que valor o desconto vale.');
        }
        $category = (int)($data['category_id'] ?? 0);
        $row = ['kind' => $kind, 'minimum' => Money::decimal($minimum), 'percent' => $this->percent($data['percent'] ?? null), 'category_id' => $category ?: null];
        [$row['starts_at'], $row['ends_at']] = $this->period($data);
        if ($category && !Db::value('SELECT 1 FROM shop_categories WHERE id=:id', ['id' => $category])) {
            throw new ShopException('Categoria não encontrada.');
        }
        Audit::record('create', 'shop_discount_tiers', Db::insert('shop_discount_tiers', $row), [], $row);
    }

    public function reviews(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                if ($data['action'] === 'settings') {
                    Store::set('reviews.ask.enabled', empty($data['ask']) ? '0' : '1');
                    Store::set('reviews.ask.days', (string)max(1, min(60, (int)($data['days'] ?? 7))));
                    Audit::record('update', 'shop_settings', null, [], ['section' => 'avaliacoes']);
                    return ['reload' => true];
                }
                $id = (int)($data['id'] ?? 0);
                $status = (string)($data['status'] ?? '');
                if (!isset(Reviews::LABELS[$status])) {
                    throw new ShopException('Situação inválida.');
                }
                Db::update('shop_reviews', $id, ['status' => $status, 'reply' => $this->text($data, 'reply', 800) ?: null]);
                Audit::record('update', 'shop_reviews', $id, [], ['status' => $status]);
                return ['reload' => true];
            });
            return;
        }
        $status = isset(Reviews::LABELS[$_GET['status'] ?? '']) ? (string)$_GET['status'] : '';
        $where = $status ? 'r.status=:s' : '1=1';
        $params = $status ? ['s' => $status] : [];
        $pager = $this->pagination('/painel/loja/avaliacoes', (int)Db::value("SELECT COUNT(*) FROM shop_reviews r WHERE {$where}", $params));
        echo $this->view->render('components/loja/reviews', $this->viewData('Avaliações', 'loja-avaliacoes', $user, [
            'reviews' => Db::all("SELECT r.*, p.name product, o.number, o.customer_name FROM shop_reviews r JOIN shop_products p ON p.id=r.product_id JOIN shop_orders o ON o.id=r.order_id WHERE {$where} ORDER BY (r.status='pending') DESC, r.id DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}", $params),
            'status' => $status, 'paginator' => $pager->render('studio-pagination'),
        ]));
    }

    public function carts(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (($data['action'] ?? '') === 'settings') {
            $this->respond($data, function () use ($data): array {
                $coupon = Coupons::normalize($this->text($data, 'coupon', 40));
                if ($coupon !== '') {
                    Coupons::check($coupon, PHP_INT_MAX, null);
                }
                Store::set('cart.reminder.enabled', empty($data['enabled']) ? '0' : '1');
                Store::set('cart.reminder.hours', (string)max(1, min(72, (int)($data['hours'] ?? 4))));
                Store::set('cart.reminder.coupon', $coupon);
                Audit::record('update', 'shop_settings', null, [], ['section' => 'carrinhos']);
                $this->message->success('Lembrete salvo.')->flash();
                return ['reload' => true];
            });
            return;
        }
        $paid = "status IN ('paid','processing','shipped','delivered')";
        echo $this->view->render('components/loja/carts', $this->viewData('Carrinhos e avisos', 'loja-carrinhos', $user, [
            'carts' => Db::all(
                "SELECT c.email, c.updated_at, c.reminded_at, SUM(i.quantity) quantity, SUM(i.quantity*v.price) total, GROUP_CONCAT(DISTINCT p.name ORDER BY p.name SEPARATOR ', ') names
                 FROM shop_carts c JOIN shop_cart_items i ON i.cart_id=c.id JOIN shop_variants v ON v.id=i.variant_id JOIN shop_products p ON p.id=v.product_id
                 WHERE c.updated_at<DATE_SUB(NOW(), INTERVAL 1 HOUR) GROUP BY c.id, c.email, c.updated_at, c.reminded_at ORDER BY (c.email IS NOT NULL) DESC, c.updated_at DESC LIMIT 50"
            ),
            'reminded' => (int)Db::value('SELECT COUNT(*) FROM shop_carts WHERE reminded_at>DATE_SUB(NOW(), INTERVAL 30 DAY)'),
            'recovered' => Db::one("SELECT COUNT(*) orders, COALESCE(SUM(total),0) total FROM shop_orders WHERE recovered=1 AND {$paid} AND paid_at>DATE_SUB(NOW(), INTERVAL 30 DAY)"),
            'waiting' => Db::all(
                'SELECT p.id, p.name, v.sku, v.options_json, COUNT(*) people FROM shop_stock_alerts a JOIN shop_variants v ON v.id=a.variant_id JOIN shop_products p ON p.id=v.product_id
                 WHERE a.notified_at IS NULL GROUP BY p.id, p.name, v.id, v.sku, v.options_json ORDER BY people DESC, p.name LIMIT 50'
            ),
        ]));
    }

    private function percent(mixed $typed, bool $zero = false): string
    {
        $value = Money::parse(is_scalar($typed) ? (string)$typed : null) ?? 0;
        if ($value > 9000 || $value < 0 || (!$zero && $value === 0)) {
            throw new ShopException('Informe um desconto de até 90%.');
        }
        return Money::decimal($value);
    }

    private function toggle(string $table, int $id): void
    {
        Db::run("UPDATE {$table} SET active=1-active WHERE id=:id", ['id' => $id]);
        Audit::record('update', $table, $id);
    }

    /** Os pedidos guardam o desconto e o nome da promoção, então excluir não muda o histórico. */
    private function remove(string $table, int $id): void
    {
        Db::run("DELETE FROM {$table} WHERE id=:id", ['id' => $id]);
        Audit::record('delete', $table, $id);
    }
}
