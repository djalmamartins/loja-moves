<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Core\View;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\Exclusions;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Goals;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Support\Audit;

/** Metas e brindes: frete grátis, desconto progressivo e brindes, com a prévia da barra do carrinho. */
class Rewards extends Marketing
{
    private const PAGE = '/painel/loja/metas';

    public function screen(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $user): array {
                $id = (int)($data['id'] ?? 0);
                match ($data['action']) {
                    'freight' => $this->saveFreight($data),
                    'tier' => $this->saveTier($data),
                    'tier_toggle' => $this->toggle('shop_discount_tiers', $id),
                    'tier_delete' => $this->remove('shop_discount_tiers', $id),
                    'gift' => $this->saveGift($data, (int)$user->id),
                    'gift_toggle' => $this->toggle('shop_gifts', $id),
                    'gift_delete' => $this->remove('shop_gifts', $id),
                    default => throw new ShopException('Ação desconhecida.'),
                };
                return ['redirect' => url(self::PAGE)];
            });
            return;
        }
        $gifts = Db::all(
            'SELECT g.*, p.id product_id, p.name, v.sku, v.options_json, CAST(v.stock AS SIGNED)-v.reserved available,
                    (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY position, id LIMIT 1) image
             FROM shop_gifts g JOIN shop_variants v ON v.id=g.variant_id JOIN shop_products p ON p.id=v.product_id ORDER BY g.active DESC, g.minimum, g.id'
        );
        $typed = is_string($_GET['valor'] ?? null) ? Money::parse($_GET['valor']) : null;
        $sample = min(99999999, max(0, $typed ?? 25000));
        echo $this->view->render('components/loja/rewards', $this->viewData('Metas e brindes', 'loja-metas', $user, [
            'freeOver' => Freight::freeOver(), // A mesma barra da loja, com a mesma conta.
            'preview' => (new View(Layouts::directories()))->render('components/partials/icons', []) . (new View(Layouts::directories()))->render('components/partials/goals', ['bar' => Goals::simulate($sample)]),
            'excluded' => count(Exclusions::products()), 'sample' => $sample, 'categories' => Catalog::categories(),
            'tiers' => Db::all('SELECT t.*, c.name category FROM shop_discount_tiers t LEFT JOIN shop_categories c ON c.id=t.category_id ORDER BY t.active DESC, t.kind, t.minimum'),
            'gifts' => $gifts, 'editing' => array_values(array_filter($gifts, static fn(object $g): bool => (int)$g->id === (int)($_GET['brinde'] ?? 0)))[0] ?? null,
            'variants' => Db::all("SELECT v.id, v.sku, v.options_json, p.name, p.status FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.active=1 AND p.status<>'archived' ORDER BY p.name, v.position, v.id"),
        ]));
    }

    private function saveFreight(array $data): void
    {
        $typed = $this->text($data, 'free_over', 20);
        $minimum = Money::parse($typed);
        if ($typed !== '' && ($minimum === null || $minimum <= 0)) {
            throw new ShopException('Informe um valor maior que zero, ou deixe vazio para desligar o frete grátis.');
        }
        $values = ['shipping.free_over' => $minimum ? number_format($minimum / 100, 2, ',', '') : '', Goals::BAR => empty($data['bar']) ? '0' : '1'];
        foreach ($values as $name => $value) {
            Store::set($name, $value);
        }
        Audit::record('update', 'shop_settings', null, [], $values);
    }

    private function saveTier(array $data): void
    {
        $kind = ($data['kind'] ?? '') === 'quantity' ? 'quantity' : 'subtotal';
        $minimum = Money::parse($data['minimum'] ?? null) ?? 0;
        if ($kind === 'quantity' && ($minimum < 200 || $minimum % 100)) {
            throw new ShopException('Informe a quantidade de peças, a partir de 2.');
        }
        if ($minimum <= 0) {
            throw new ShopException('Informe a partir de que valor o desconto vale.');
        }
        $amount = null;
        if (($data['type'] ?? '') === 'amount') {
            $amount = Money::parse($data['percent'] ?? null) ?? 0;
            if ($amount <= 0 || ($kind === 'subtotal' && $amount >= $minimum)) {
                throw new ShopException('O desconto em reais precisa ser maior que zero e menor que o valor da compra.');
            }
        }
        $category = (int)($data['category_id'] ?? 0);
        if ($category && !Db::value('SELECT 1 FROM shop_categories WHERE id=:id', ['id' => $category])) {
            throw new ShopException('Categoria não encontrada.');
        }
        $row = ['kind' => $kind, 'minimum' => Money::decimal($minimum), 'percent' => $amount ? '0.00' : $this->percent($data['percent'] ?? null), 'amount' => $amount ? Money::decimal($amount) : null, 'category_id' => $category ?: null, 'active' => empty($data['active']) ? 0 : 1];
        [$row['starts_at'], $row['ends_at']] = $this->period($data);
        Audit::record('create', 'shop_discount_tiers', Db::insert('shop_discount_tiers', $row), [], $row);
    }

    private function saveGift(array $data, int $userId): void
    {
        $id = (int)($data['id'] ?? 0);
        $current = $id ? Db::one('SELECT * FROM shop_gifts WHERE id=:id', ['id' => $id]) : null;
        if ($id && !$current) {
            throw new ShopException('Este brinde não existe mais.');
        }
        $typed = $this->text($data, 'minimum', 20);
        $minimum = Money::parse($typed);
        if ($typed !== '' && ($minimum === null || $minimum < 0)) {
            throw new ShopException('O valor da compra não é válido.');
        }
        $typed = $this->text($data, 'max_orders', 7);
        if ($typed !== '' && (!ctype_digit($typed) || (int)$typed < 1)) {
            throw new ShopException('Informe quantos pedidos levam o brinde, ou deixe vazio para não ter limite.');
        }
        [$from, $to] = $this->period($data);
        $row = ['minimum' => Money::decimal($minimum ?? 0), 'max_orders' => $typed === '' ? null : (int)$typed, 'together' => empty($data['together']) ? 0 : 1, 'starts_at' => $from, 'ends_at' => $to];
        if (!$current) {
            $row['active'] = empty($data['active']) ? 0 : 1;
        }
        $new = !$current && ($data['source'] ?? '') === 'new';
        if (!$new) {
            $row['variant_id'] = (int)($data['variant_id'] ?? 0);
            if (!Db::value('SELECT 1 FROM shop_variants WHERE id=:v AND active=1', ['v' => $row['variant_id']])) {
                throw new ShopException('Escolha o produto que vai de brinde.');
            }
        }
        // A foto entra antes de gravar, para uma imagem inválida não deixar o cadastro pela metade.
        $photo = $new ? $this->uploadedImage('image', 'brinde', null, 1600) : null;
        $id = Db::transaction(function () use ($id, $row, $new, $photo, $data, $userId): int {
            if ($new) {
                $row['variant_id'] = $this->createGift($data, $photo, $userId);
            }
            if (!$id) {
                return Db::insert('shop_gifts', $row);
            }
            Db::update('shop_gifts', $id, $row);
            return $id;
        });
        Audit::record($current ? 'update' : 'create', 'shop_gifts', $id, [], $row);
    }

    /** O brinde é um produto em rascunho: tem foto, preço e estoque, mas não aparece à venda. Devolve a variação. */
    private function createGift(array $data, ?string $photo, int $userId): int
    {
        $name = $this->text($data, 'name', 180);
        if (mb_strlen($name) < 3) {
            throw new ShopException('Dê um nome ao brinde.');
        }
        $price = $this->text($data, 'price', 20);
        if ((Money::parse($price) ?? 0) <= 0) {
            throw new ShopException('Informe quanto o brinde vale. O cliente vê esse valor riscado, e o seguro do frete usa ele.');
        }
        $stock = (int)$this->text($data, 'stock', 7);
        if ($stock < 1) {
            throw new ShopException('Informe quantas unidades do brinde você tem.');
        }
        $product = $this->saveProduct(['name' => $name, 'status' => 'draft', 'variants' => [[
            'price' => $price, 'stock' => (string)$stock, 'weight_g' => $this->text($data, 'weight_g', 6) ?: '200', 'length_cm' => '16', 'width_cm' => '11', 'height_cm' => '4', 'active' => '1',
        ]]], null, $userId);
        if ($photo) {
            Db::insert('shop_product_images', ['product_id' => $product, 'path' => $photo, 'position' => 1]);
        }
        return (int)Db::value('SELECT id FROM shop_variants WHERE product_id=:p', ['p' => $product]);
    }
}
