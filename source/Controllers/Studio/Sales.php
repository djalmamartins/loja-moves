<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Models\User;
use Source\Services\Shop\Db;
use Source\Services\Shop\SaleLinks;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Support\Audit;

/** Venda pela conversa: montar o pedido, mandar o link e registrar o que foi recebido por fora. */
class Sales extends Shop
{
    public function links(?array $data): void
    {
        $user = $this->guard('shop.sales');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $user): array {
                if ($data['action'] !== 'limit' || !$user->can('shop.sales.free')) {
                    throw new ShopException('Seu perfil não pode mudar o limite de desconto.');
                }
                $before = SaleLinks::maxDiscount();
                SaleLinks::setMaxDiscount($this->text($data, 'percent', 10));
                Audit::record('update', 'shop_settings', null, ['sales.max_discount' => $before], ['sales.max_discount' => SaleLinks::maxDiscount()]);
                $this->message->success('Limite salvo.')->flash();
                return ['redirect' => url('/painel/loja/vendas')];
            });
            return;
        }
        SaleLinks::expire();
        $status = is_string($_GET['situacao'] ?? null) && isset(SaleLinks::LABELS[$_GET['situacao']]) ? $_GET['situacao'] : '';
        $where = ['1=1'];
        $params = [];
        if (!$this->seesAll($user)) {
            $where[] = 'l.created_by=:me';
            $params['me'] = $user->id;
        }
        if ($status !== '') {
            $where[] = 'l.status=:status';
            $params['status'] = $status;
        }
        $where = implode(' AND ', $where);
        $pager = $this->pagination('/painel/loja/vendas', (int)Db::value("SELECT COUNT(*) FROM shop_sale_links l WHERE {$where}", $params));
        echo $this->view->render('components/loja/sales', $this->viewData('Vender pela conversa', 'loja-vendas', $user, [
            'links' => Db::all(
                "SELECT l.*, o.number, o.status order_status, o.total order_total, o.customer_name, TRIM(CONCAT(u.first_name,' ',u.last_name)) seller
                 FROM shop_sale_links l LEFT JOIN shop_orders o ON o.id=l.order_id LEFT JOIN users u ON u.id=l.created_by WHERE {$where} ORDER BY l.id DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}",
                $params
            ),
            'status' => $status, 'paginator' => $pager->render('studio-pagination'), 'all' => $this->seesAll($user),
        ]));
    }

    public function create(?array $data): void
    {
        $user = $this->guard('shop.sales');
        if (!empty($data['form_key'])) {
            $this->respond($data, function () use ($data, $user): array {
                $link = SaleLinks::create($data, (int)$user->id, html_entity_decode($user->fullName(), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $user->can('shop.sales.free'));
                Audit::record('create', 'shop_sale_links', $link->id, [], ['products_total' => $link->products_total, 'manual_discount' => $link->manual_discount, 'status' => $link->status]);
                return ['redirect' => url("/painel/loja/venda/{$link->id}")];
            });
            return;
        }
        $copy = empty($_GET['copiar']) ? null : $this->mine((int)$_GET['copiar'], $user);
        echo $this->view->render('components/loja/sale-new', $this->viewData('Novo pedido', 'loja-vendas', $user, [
            'key' => bin2hex(random_bytes(16)), 'copy' => $copy, 'known' => $copy ? SaleLinks::customerOf($copy) : array_fill_keys(['name', 'email', 'document', 'phone', 'zipcode', 'street', 'number', 'complement', 'district', 'city'], ''),
            'start' => $copy ? $this->pieces(SaleLinks::itemsOf($copy)) : [], 'free' => $user->can('shop.sales.free'), 'limit' => SaleLinks::maxDiscount(), 'finds' => $this->seesCustomers($user),
            'pickup' => (string)(Store::setting('shipping.pickup.label') ?: 'Retirar na loja'),
        ]));
    }

    public function link(array $data): void
    {
        $user = $this->guard('shop.sales');
        SaleLinks::expire();
        $link = $this->mine((int)($data['id'] ?? 0), $user);
        if (!$link) {
            redirect('/painel/loja/vendas');
            return;
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $user, $link): array {
                if ($data['action'] !== 'cancel') {
                    throw new ShopException('Ação desconhecida.');
                }
                SaleLinks::cancel((int)$link->id, (int)$user->id);
                Audit::record('update', 'shop_sale_links', $link->id, ['status' => 'open'], ['status' => 'cancelled']);
                $this->message->success('Link cancelado. As peças reservadas voltaram ao estoque.')->flash();
                return ['redirect' => url("/painel/loja/venda/{$link->id}")];
            });
            return;
        }
        $order = $link->order_id ? Db::one('SELECT * FROM shop_orders WHERE id=:id', ['id' => $link->order_id]) : null;
        echo $this->view->render('components/loja/sale', $this->viewData('Venda pela conversa', 'loja-vendas', $user, [
            'link' => $link, 'order' => $order, 'customer' => SaleLinks::customerOf($link), 'items' => SaleLinks::itemsOf($link), 'quote' => SaleLinks::quoteOf($link),
            'held' => (bool)Db::value('SELECT held FROM shop_carts WHERE id=:id', ['id' => (int)$link->cart_id]),
            'seller' => $link->created_by ? (string)Db::value("SELECT TRIM(CONCAT(first_name,' ',last_name)) FROM users WHERE id=:id", ['id' => $link->created_by]) : '',
        ]));
    }

    public function preview(?array $data): void
    {
        $user = $this->guard('shop.sales');
        header('Cache-Control: private, no-store');
        $this->respond($data ?? [], static fn(): array => SaleLinks::preview($data, $user->can('shop.sales.free')));
    }

    public function findProducts(): void
    {
        $this->guard('shop.sales');
        $this->found(SaleLinks::search($this->text($_GET, 'q', 120), (int)($_GET['account'] ?? 0)));
    }

    public function findCustomers(): void
    {
        $user = $this->guard('shop.sales');
        $this->found($this->seesCustomers($user) ? SaleLinks::customers($this->text($_GET, 'q', 100)) : []);
    }

    private function found(array $rows): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Quem só vende vê as próprias vendas; quem cuida dos pedidos vê todas. */
    private function seesAll(User $user): bool
    {
        return $user->can('shop.orders');
    }

    private function seesCustomers(User $user): bool
    {
        return $user->can('shop.orders') || $user->can('users.manage');
    }

    private function mine(int $id, User $user): ?object
    {
        $link = SaleLinks::find($id);
        return $link && ($this->seesAll($user) || (int)$link->created_by === (int)$user->id) ? $link : null;
    }

    private function pieces(array $items): array
    {
        return array_map(static fn(array $i): array => ['id' => $i['variant'], 'quantity' => $i['quantity'], 'name' => $i['name'], 'detail' => $i['options'], 'image' => $i['image'] ? image($i['image'], 120, 120) : ''], $items);
    }
}
