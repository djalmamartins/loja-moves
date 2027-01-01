<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Db;
use Source\Services\Shop\Dispatch;
use Source\Services\Shop\ItemCode;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Paper\AddressLabels;
use Source\Services\Shop\Paper\OrderPapers;
use Source\Services\Shop\Paper\ProductLabels;
use Source\Services\Shop\Shipments;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\StockExits;
use Source\Support\Audit;

/**
 * Separação, saída e etiquetas.
 *
 * O que traz nome ou endereço de cliente pede a permissão de pedidos; o que mexe em estoque ou catálogo pede a de catálogo.
 * A auditoria guarda quantos documentos saíram e de quais pedidos, nunca o conteúdo.
 */
class Dispatching extends Shop
{
    public function queue(?array $data): void
    {
        $user = $this->guard('shop.orders');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $user): array {
                $done = 0;
                $failed = [];
                foreach (Dispatch::chosen($data['ids'] ?? [], []) as $order) {
                    try {
                        Dispatch::leave((int)$order->id, (int)$user->id);
                        $done++;
                    } catch (ShopException $exception) {
                        $failed[] = $exception->getMessage();
                    }
                }
                Audit::record('update', 'shop_dispatches', null, [], ['saidas' => $done]);
                $text = $done === 1 ? 'Saída de 1 pedido registrada.' : "Saída de {$done} pedidos registrada.";
                $failed ? $this->message->warning(trim(($done ? $text . ' ' : '') . implode(' ', $failed)))->flash() : $this->message->success($text)->flash();
                return ['redirect' => url('/painel/loja/saidas' . ($done ? '?aba=sairam' : ''))];
            });
            return;
        }
        $filters = Dispatch::clean($_GET);
        // Ler o código do pedido na busca abre a conferência dele.
        if ($filters['q'] !== '' && ($found = Db::one('SELECT id, status FROM shop_orders WHERE number=:n', ['n' => mb_strtoupper($filters['q'])]))) {
            redirect(in_array($found->status, ['paid', 'processing'], true) ? "/painel/loja/pedido/{$found->id}/conferir" : "/painel/loja/pedido/{$found->id}");
            return;
        }
        $counts = [];
        foreach (array_keys(Dispatch::TABS) as $tab) {
            $counts[$tab] = Dispatch::count(['tab' => $tab] + $filters);
        }
        $pager = $this->pagination('/painel/loja/saidas', $counts[$filters['tab']]);
        $orders = Dispatch::rows($filters, $pager->limit(), $pager->offset());
        foreach ($orders as $order) {
            $order->label = Shipments::current($order)?->status;
        }
        echo $this->view->render('components/loja/dispatch', $this->viewData('Separação e saída', 'loja-saidas', $user, [
            'filters' => $filters, 'counts' => $counts, 'orders' => $orders, 'paginator' => $pager->render('studio-pagination'),
            'services' => array_column(Db::all("SELECT DISTINCT shipping_label FROM shop_orders WHERE shipping_label<>'' ORDER BY shipping_label LIMIT 60"), 'shipping_label'),
        ]));
    }

    public function check(array $data): void
    {
        $user = $this->guard('shop.orders');
        $id = (int)($data['id'] ?? 0);
        $order = Orders::find($id);
        if (!$order) {
            redirect('/painel/loja/saidas');
            return;
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $id, $user): array {
                $userId = (int)$user->id;
                switch ($data['action']) {
                    case 'scan':
                        try {
                            return self::progress($id, Dispatch::scan($id, $this->text($data, 'code', 80), $userId));
                        } catch (ShopException $exception) {
                            return ['error' => $exception->getMessage()] + self::progress($id);
                        }
                    case 'count':
                        Dispatch::set($id, (int)($data['item'] ?? 0), (int)($data['quantity'] ?? 0), $userId);
                        return self::progress($id);
                    case 'all':
                    case 'none':
                        Dispatch::all($id, $data['action'] === 'all', $userId);
                        return self::progress($id);
                    case 'volumes':
                        Dispatch::volumes($id, (int)($data['volumes'] ?? 0));
                        return ['saved' => true];
                    case 'leave':
                        $link = $this->text($data, 'tracking_url', 255);
                        if ($link !== '' && !preg_match('~^https://~', $link)) {
                            throw new ShopException('O link de rastreio precisa começar com https://');
                        }
                        Dispatch::volumes($id, (int)($data['volumes'] ?? 1));
                        $code = $this->text($data, 'tracking_code', 80);
                        Dispatch::leave($id, $userId, $code !== '' || $link !== '' ? ['tracking_code' => $code ?: null, 'tracking_url' => $link ?: null] : []);
                        Audit::record('update', 'shop_orders', $id, [], ['status' => 'shipped']);
                        $this->message->success('Saída registrada.')->flash();
                        return ['redirect' => url("/painel/loja/pedido/{$id}")];
                }
                throw new ShopException('Ação desconhecida.');
            });
            return;
        }
        echo $this->view->render('components/loja/check', $this->viewData("Conferir {$order->number}", 'loja-saidas', $user, [
            'order' => $order, 'items' => Dispatch::items($id), 'dispatch' => Dispatch::of($id), 'shipment' => Shipments::current($order),
        ]));
    }

    private static function progress(int $orderId, string $counted = ''): array
    {
        $items = [];
        foreach (Dispatch::items($orderId) as $item) {
            $items[] = ['id' => (int)$item->id, 'checked' => (int)$item->checked, 'quantity' => (int)$item->quantity];
        }
        return ['items' => $items, 'counted' => $counted, 'done' => Dispatch::of($orderId)->checked_at !== null];
    }

    public function pickList(): void
    {
        $user = $this->guard('shop.orders');
        $this->paper(static fn(array $orders) => OrderPapers::pickList($orders, $user->fullName()), 'separacao');
    }

    public function manifest(): void
    {
        $user = $this->guard('shop.orders');
        $this->paper(static fn(array $orders) => OrderPapers::manifest($orders, $user->fullName()), 'romaneio');
    }

    public function addresses(): void
    {
        $this->guard('shop.orders');
        $format = $this->text($_GET, 'formato', 20);
        $this->paper(static fn(array $orders) => AddressLabels::pdf($orders, $format), 'enderecos');
    }

    public function carrierLabels(): void
    {
        $this->guard('shop.orders');
        try {
            $orders = Dispatch::chosen($_GET['ids'] ?? '', ['pending']);
            $link = Shipments::printMany($orders);
        } catch (ShopException $exception) {
            $this->refuse($exception, '/painel/loja/saidas');
            return;
        }
        Audit::record('export', 'shop_shipments', null, [], ['etiquetas' => count($orders)]);
        header('Cache-Control: private, no-store');
        header("Location: {$link}", true, 302);
    }

    /** @param callable(list<object>):\Source\Services\Shop\Paper\Pdf $draw */
    private function paper(callable $draw, string $name): void
    {
        try {
            $orders = Dispatch::chosen($_GET['ids'] ?? '');
            $pdf = $draw($orders);
        } catch (ShopException $exception) {
            $this->refuse($exception, '/painel/loja/saidas');
            return;
        }
        Audit::record('export', 'shop_orders', count($orders) === 1 ? (int)$orders[0]->id : null, [], ['papel' => $name, 'pedidos' => count($orders)]);
        $pdf->send("{$name}-" . date('Y-m-d') . '.pdf');
    }

    private function refuse(ShopException $exception, string $back): void
    {
        $this->message->warning($exception->getMessage())->flash();
        redirect($back);
    }

    public function labels(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        $variants = [];
        if ($product = (int)$this->text($_GET, 'produto', 10)) {
            $variants = ProductLabels::variants(array_map('intval', array_column(Db::all('SELECT id FROM shop_variants WHERE product_id=:p AND active=1 ORDER BY position, id', ['p' => $product]), 'id')));
        }
        echo $this->view->render('components/loja/labels', $this->viewData('Etiquetas de produto', 'loja-etiquetas', $user, ['variants' => $variants]));
    }

    public function productLabels(): void
    {
        $this->guard('shop.catalog');
        $shift = static fn(string $value): float => max(-10.0, min(10.0, (float)str_replace(',', '.', $value)));
        try {
            $quantities = ProductLabels::parse($this->text($_GET, 'itens', 6000));
            $pdf = ProductLabels::pdf($quantities, $this->text($_GET, 'formato', 20), [
                'price' => !empty($_GET['preco']), 'outline' => !empty($_GET['contorno']), 'skip' => (int)$this->text($_GET, 'inicio', 3) - 1,
                'right' => $shift($this->text($_GET, 'direita', 6)), 'down' => $shift($this->text($_GET, 'baixo', 6)),
            ]);
        } catch (ShopException $exception) {
            $this->refuse($exception, '/painel/loja/produtos/etiquetas');
            return;
        }
        $pdf->send('etiquetas-' . date('Y-m-d') . '.pdf');
    }

    /** Busca de peças usada nas etiquetas e na saída avulsa. */
    public function lookup(): void
    {
        $this->guard('shop.catalog');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        echo json_encode(array_map(self::piece(...), ItemCode::search($this->text($_GET, 'q', 120))), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return array<string,mixed> */
    public static function piece(object $variant): array
    {
        return [
            'id' => (int)$variant->id, 'name' => $variant->name, 'detail' => implode(' · ', array_filter([$variant->options, $variant->sku])),
            'stock' => max(0, (int)$variant->stock), 'free' => max(0, (int)($variant->available ?? $variant->stock)), 'price' => Money::format(Money::cents($variant->price)),
            'exact' => !empty($variant->exact), 'gtin' => ItemCode::validGtin((string)$variant->gtin) ? 'ok' : ($variant->gtin ? 'invalid' : ''),
        ];
    }

    public function exits(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $user): array {
                if ($data['action'] === 'undo') {
                    $id = (int)($data['exit_id'] ?? 0);
                    StockExits::undo($id, (int)$user->id);
                    $text = 'Saída desfeita. As peças voltaram ao estoque.';
                } else {
                    $quantities = [];
                    foreach ((array)($data['items'] ?? []) as $variant => $quantity) {
                        $quantities[(int)$variant] = is_scalar($quantity) ? (int)$quantity : 0;
                    }
                    $id = StockExits::register($quantities, $this->text($data, 'reason', 40), $this->text($data, 'note', 255), (int)$user->id);
                    $text = 'Saída registrada e estoque atualizado.';
                }
                Audit::record($data['action'] === 'undo' ? 'update' : 'create', 'shop_stock_exits', $id);
                $this->message->success($text)->flash();
                return ['redirect' => url('/painel/loja/estoque/saida')];
            });
            return;
        }
        $pager = $this->pagination('/painel/loja/estoque/saida', (int)Db::value('SELECT COUNT(*) FROM shop_stock_exits'));
        $exits = StockExits::rows($pager->limit(), $pager->offset());
        echo $this->view->render('components/loja/exits', $this->viewData('Saída avulsa', 'loja-estoque', $user, [
            'exits' => $exits, 'items' => StockExits::items(array_map(static fn(object $exit): int => (int)$exit->id, $exits)), 'paginator' => $pager->render('studio-pagination'),
        ]));
    }
}
