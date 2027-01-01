<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\BulkEdit;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Csv;
use Source\Services\Shop\Db;
use Source\Services\Shop\Money;
use Source\Services\Shop\OrderSearch;
use Source\Services\Shop\SalesReport;
use Source\Services\Shop\ShopException;
use Source\Support\Audit;

/** Dia a dia da loja: alteração de vários produtos, relatórios de venda e lista de pedidos. */
class Operations extends Shop
{
    /** Linhas mostradas na conferência; a alteração vale para todas. */
    private const PREVIEW = 300;

    public function bulk(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $user): array {
                $userId = (int)$user->id;
                $back = '/painel/loja/produtos/lote';
                switch ($data['action']) {
                    case 'apply':
                        parse_str(is_string($data['rule'] ?? null) ? $data['rule'] : '', $rule);
                        $skip = array_values(array_filter((array)($data['skip'] ?? []), 'is_string'));
                        $count = BulkEdit::apply($this->bulkFilters($rule), $this->bulkRule($rule), $skip, $this->text($data, 'seen', 64), $userId);
                        $message = "{$count} item(ns) alterado(s). Se precisar, desfaça no histórico abaixo.";
                        break;
                    case 'grid':
                        $count = BulkEdit::saveGrid((array)($data['rows'] ?? []), $userId);
                        $message = "{$count} item(ns) alterado(s).";
                        $query = is_string($data['back'] ?? null) ? $data['back'] : '';
                        $back .= '?' . $query;
                        break;
                    case 'undo':
                        $result = BulkEdit::undo((int)($data['batch'] ?? 0), $userId);
                        $message = "{$result['done']} item(ns) voltaram ao valor anterior." . ($result['kept'] ? " {$result['kept']} ficaram como estão, porque mudaram depois." : '');
                        break;
                    default:
                        throw new ShopException('Ação desconhecida.');
                }
                Audit::record('update', 'shop_batches', $data['action'] === 'undo' ? (int)$data['batch'] : (int)Db::value('SELECT MAX(id) FROM shop_batches'), [], ['resumo' => $message]);
                $this->message->success($message)->flash();
                return ['redirect' => url($back)];
            });
            return;
        }
        $filters = $this->bulkFilters($_GET);
        $rule = $this->bulkRule($_GET);
        $grid = ($_GET['aba'] ?? '') === 'lista';
        $view = ['filters' => $filters, 'rule' => $rule, 'grid' => $grid, 'query' => http_build_query($this->bulkQuery()), 'changes' => null, 'error' => null, 'seen' => '', 'found' => 0, 'rows' => [], 'paginator' => ''];
        try {
            $rows = $grid || isset($_GET['conferir']) ? BulkEdit::select($filters) : [];
            $view['found'] = count($rows);
            if ($grid) {
                $pager = $this->pagination('/painel/loja/produtos/lote', count($rows));
                $view['rows'] = array_slice($rows, $pager->offset(), $pager->limit());
                $view['paginator'] = $pager->render('studio-pagination');
            } elseif (isset($_GET['conferir'])) {
                $changes = BulkEdit::plan($rows, $rule);
                $view = ['changes' => $changes, 'seen' => BulkEdit::fingerprint($changes), 'label' => BulkEdit::describe($rule)] + $view;
            }
        } catch (ShopException $exception) {
            $view['error'] = $exception->getMessage();
        }
        echo $this->view->render('components/loja/bulk', $this->viewData('Alterar vários produtos', 'loja-produtos', $user, $view + [
            'categories' => Catalog::categories(false), 'history' => BulkEdit::history(), 'preview' => self::PREVIEW,
            'brands' => array_column(Db::all("SELECT DISTINCT brand FROM shop_products WHERE brand IS NOT NULL AND brand<>'' ORDER BY brand"), 'brand'),
        ]));
    }

    private function bulkFilters(array $input): array
    {
        return [
            'q' => $this->text($input, 'q', 120), 'category' => (int)$this->text($input, 'categoria', 10), 'brand' => $this->text($input, 'marca', 120),
            'status' => isset(BulkEdit::STATUS[$status = $this->text($input, 'situacao', 10)]) ? $status : '',
            'min' => Money::parse($this->text($input, 'de', 20)), 'max' => Money::parse($this->text($input, 'ate', 20)),
        ];
    }

    private function bulkRule(array $input): array
    {
        $rule = [];
        foreach (['action', 'amount', 'unit', 'direction', 'base', 'rounding', 'mode', 'quantity', 'status_to', 'category_to'] as $key) {
            $rule[$key] = $this->text($input, $key, 20);
        }
        return $rule;
    }

    /** O recorte atual sem o que é do paginador e do roteador. */
    private function bulkQuery(): array
    {
        return array_filter(array_diff_key($_GET, ['route' => 1]), static fn(mixed $value): bool => is_string($value) && $value !== '');
    }

    public function orders(): void
    {
        $user = $this->guard('shop.orders');
        $filters = OrderSearch::clean($_GET);
        [$where, $params] = OrderSearch::where($filters);
        $sum = Db::one("SELECT COUNT(*) orders, COALESCE(SUM(o.total),0) total FROM shop_orders o WHERE {$where}", $params);
        $pager = $this->pagination('/painel/loja/pedidos', (int)$sum->orders);
        echo $this->view->render('components/loja/orders', $this->viewData('Pedidos', 'loja-pedidos', $user, [
            'orders' => Db::all('SELECT o.*, ' . OrderSearch::PAYMENT . " payment FROM shop_orders o WHERE {$where} ORDER BY o.id DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}", $params),
            'filters' => $filters, 'sum' => $sum, 'paginator' => $pager->render('studio-pagination'),
            'services' => array_column(Db::all("SELECT DISTINCT shipping_label FROM shop_orders WHERE shipping_label<>'' ORDER BY shipping_label LIMIT 60"), 'shipping_label'),
            'states' => array_column(Db::all("SELECT DISTINCT ship_state FROM shop_orders WHERE ship_state<>'' ORDER BY ship_state"), 'ship_state'),
        ]));
    }

    public function ordersFile(): void
    {
        $this->guard('shop.orders');
        $byItem = ($_GET['por'] ?? '') === 'item';
        $filters = OrderSearch::clean($_GET);
        Audit::record('export', 'shop_orders', 0, [], ['por' => $byItem ? 'item' : 'pedido'] + $filters);
        Csv::send(($byItem ? 'itens-dos-pedidos-' : 'pedidos-') . date('Y-m-d') . '.csv', OrderSearch::export($filters, $byItem));
    }

    public function salesReports(): void
    {
        $user = $this->guard('shop.orders');
        $report = SalesReport::read($_GET);
        $tables = [];
        foreach (array_keys(SalesReport::TABLES) as $name) {
            $tables[$name] = $report->table($name);
        }
        echo $this->view->render('components/loja/reports', $this->viewData('Relatórios', 'loja-relatorios', $user, [
            'report' => $report, 'totals' => $report->totals(), 'before' => $report->previous()->totals(), 'projection' => $report->projection(), 'returned' => $report->returned(), 'series' => $report->series(), 'tables' => $tables,
        ]));
    }

    public function reportFile(array $data): void
    {
        $this->guard('shop.orders');
        $name = (string)($data['table'] ?? '');
        if (!isset(SalesReport::TABLES[$name])) {
            redirect('/painel/loja/relatorios');
        }
        $report = SalesReport::read($_GET);
        Audit::record('export', 'shop_reports', 0, [], ['tabela' => $name] + $report->query());
        Csv::send("{$name}-{$report->from->format('Y-m-d')}-a-{$report->to->format('Y-m-d')}.csv", $report->export($name));
    }
}
