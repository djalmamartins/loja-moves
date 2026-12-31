<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\BulkEdit;
use Source\Services\Shop\Csv;
use Source\Services\Shop\Db;
use Source\Services\Shop\Orders;
use Source\Services\Shop\OrderSearch;
use Source\Services\Shop\Payments;
use Source\Services\Shop\PlanLimits;
use Source\Services\Shop\SalesReport;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Stock;

/** Alteração em lote, relatórios e lista de pedidos. */
final class OperationsTest extends ShopTestCase
{
    private function apply(array $action, array $filters = [], array $skip = []): int
    {
        return BulkEdit::apply($filters, $action, $skip, BulkEdit::fingerprint(BulkEdit::plan(BulkEdit::select($filters), $action)), null);
    }

    private function row(int $variantId): object
    {
        return Db::one('SELECT v.*, p.status FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.id=:v', ['v' => $variantId]);
    }

    private function lastBatch(): int
    {
        return (int)Db::value('SELECT MAX(id) FROM shop_batches');
    }

    public function testRoundsToTheNearestEnding(): void
    {
        self::assertSame(10990, BulkEdit::round(11000, '90'));
        self::assertSame(11099, BulkEdit::round(11060, '99'));
        self::assertSame(11000, BulkEdit::round(11049, '00'));
        self::assertSame(30, BulkEdit::round(30, '00'), 'nunca zera um preço');
        self::assertSame(11001, BulkEdit::round(11001, ''));
    }

    public function testRaisesPricesOnlyInTheSelectionAndUndoes(): void
    {
        $cheap = $this->variant(5, '50.00');
        $dear = $this->variant(5, '200.00');
        self::assertSame(1, $this->apply(['action' => 'price', 'amount' => '10', 'unit' => 'percent', 'direction' => 'up', 'rounding' => '90'], ['min' => 10000]));
        self::assertSame('50.00', $this->row($cheap)->price);
        self::assertSame('219.90', $this->row($dear)->price);
        self::assertSame(['done' => 1, 'kept' => 0], BulkEdit::undo($this->lastBatch(), null));
        self::assertSame('200.00', $this->row($dear)->price);
        $this->expectException(ShopException::class);
        BulkEdit::undo($this->lastBatch(), null);
    }

    public function testThePlanLimitHoldsForNewProductsAndForTheOnesComingBack(): void
    {
        $this->variant();
        $this->variant();
        try {
            PlanLimits::use(2, null);
            self::assertSame(2, $this->apply(['action' => 'status', 'status_to' => 'archived']));
            $this->variant();
            PlanLimits::products();
            foreach ([static fn() => PlanLimits::products(2), fn() => BulkEdit::undo($this->lastBatch(), null), fn() => $this->apply(['action' => 'status', 'status_to' => 'active'])] as $case => $over) {
                try {
                    $over();
                    self::fail("Passou do limite: {$case}");
                } catch (ShopException $exception) {
                    self::assertStringContainsString('vai até 2 produtos', $exception->getMessage());
                }
            }
            self::assertSame(2, (int)Db::value("SELECT COUNT(*) FROM shop_products WHERE status='archived'"));
            // Baixar de plano não tira do ar o que já existe.
            PlanLimits::use(0, null);
            $this->assertSame(1, $this->apply(['action' => 'status', 'status_to' => 'draft'], ['status' => 'active']));
        } finally {
            PlanLimits::use(null, null);
        }
    }

    public function testRefusesAPriceThatWouldReachZero(): void
    {
        $this->variant(5, '50.00');
        $this->expectExceptionMessage('ficaria zerado');
        $this->apply(['action' => 'price', 'amount' => '50', 'unit' => 'money', 'direction' => 'down']);
    }

    public function testPriceFromCostSkipsVariantsWithoutCost(): void
    {
        $with = $this->variant();
        $without = $this->variant();
        Db::update('shop_variants', $with, ['cost' => '40.00']);
        self::assertSame(1, $this->apply(['action' => 'price', 'amount' => '100', 'unit' => 'percent', 'direction' => 'up', 'base' => 'cost']));
        self::assertSame('80.00', $this->row($with)->price);
        self::assertSame('100.00', $this->row($without)->price);
    }

    public function testRepeatingASaleDoesNotDiscountTwice(): void
    {
        $id = $this->variant();
        $this->apply(['action' => 'sale', 'amount' => '20']);
        self::assertSame(['80.00', '100.00'], [$this->row($id)->price, $this->row($id)->compare_at]);
        $this->apply(['action' => 'sale', 'amount' => '30']);
        self::assertSame(['70.00', '100.00'], [$this->row($id)->price, $this->row($id)->compare_at]);
        $this->apply(['action' => 'sale_end']);
        self::assertSame(['100.00', null], [$this->row($id)->price, $this->row($id)->compare_at]);
    }

    public function testUndoingStockKeepsTheSalesMadeMeanwhile(): void
    {
        $id = $this->variant(5);
        $this->apply(['action' => 'stock', 'mode' => 'add', 'quantity' => '10']);
        Stock::adjust($id, 12, null);
        BulkEdit::undo($this->lastBatch(), null);
        self::assertSame(2, (int)$this->row($id)->stock);
    }

    public function testStockNeverGoesNegativeAndRefusesText(): void
    {
        $id = $this->variant(5);
        $this->apply(['action' => 'stock', 'mode' => 'remove', 'quantity' => '9']);
        self::assertSame(0, (int)$this->row($id)->stock);
        $this->expectException(ShopException::class);
        $this->apply(['action' => 'stock', 'mode' => 'set', 'quantity' => '-3']);
    }

    public function testRefusesToApplyWhenSomethingChangedAfterThePreview(): void
    {
        $id = $this->variant();
        $action = ['action' => 'price', 'amount' => '10', 'unit' => 'percent', 'direction' => 'up'];
        $seen = BulkEdit::fingerprint(BulkEdit::plan(BulkEdit::select([]), $action));
        Db::update('shop_variants', $id, ['price' => '120.00']);
        try {
            BulkEdit::apply([], $action, [], $seen, null);
            self::fail('Aplicou sobre outro preço.');
        } catch (ShopException) {
            self::assertSame('120.00', $this->row($id)->price);
        }
    }

    public function testSkipsWhatThePersonMarkedAndKeepsLaterEditsOnUndo(): void
    {
        [$a, $b, $c] = [$this->variant(), $this->variant(), $this->variant()];
        self::assertSame(2, $this->apply(['action' => 'price', 'amount' => '10', 'unit' => 'money', 'direction' => 'up'], [], ["variant:{$b}"]));
        self::assertSame(['110.00', '100.00', '110.00'], [$this->row($a)->price, $this->row($b)->price, $this->row($c)->price]);
        Db::update('shop_variants', $c, ['price' => '150.00']);
        self::assertSame(['done' => 1, 'kept' => 1], BulkEdit::undo($this->lastBatch(), null));
        self::assertSame(['100.00', '150.00'], [$this->row($a)->price, $this->row($c)->price]);
    }

    public function testChangesStatusAndCategoryPerProduct(): void
    {
        $id = $this->variant();
        $product = (int)$this->row($id)->product_id;
        $this->variant(5, '100.00', ['Cor' => 'Azul'], $product);
        $category = Db::insert('shop_categories', ['name' => 'Verão', 'slug' => 'verao']);
        self::assertSame(1, $this->apply(['action' => 'category_add', 'category_to' => (string)$category]));
        self::assertCount(2, BulkEdit::select(['category' => $category]));
        self::assertSame(1, $this->apply(['action' => 'status', 'status_to' => 'archived'], ['category' => $category]));
        self::assertSame('archived', $this->row($id)->status);
        BulkEdit::undo($this->lastBatch(), null);
        self::assertSame('active', $this->row($id)->status);
        $this->apply(['action' => 'category_remove', 'category_to' => (string)$category]);
        self::assertCount(0, BulkEdit::select(['category' => $category]));
    }

    public function testGridSavesOnlyEditedFields(): void
    {
        $id = $this->variant(5);
        Stock::adjust($id, 3, null);
        $row = ['price' => '89,90', 'price_was' => '100,00', 'compare_at' => '100', 'compare_at_was' => '', 'cost' => '', 'cost_was' => '', 'stock' => '5', 'stock_was' => '5'];
        self::assertSame(1, BulkEdit::saveGrid([$id => $row], null));
        $saved = $this->row($id);
        self::assertSame(['89.90', '100.00', 3], [$saved->price, $saved->compare_at, (int)$saved->stock], 'a venda feita durante a edição não é desfeita');
        $this->expectExceptionMessage('preço antigo precisa ser maior');
        BulkEdit::saveGrid([$id => ['compare_at' => '50', 'compare_at_was' => '100,00']], null);
    }

    private function sale(int $variantId, string $paidAt, int $quantity = 1): object
    {
        $order = $this->order($variantId, $quantity);
        Payments::confirmManually((int)$order->id, 1);
        Db::update('shop_orders', (int)$order->id, ['paid_at' => $paidAt, 'created_at' => $paidAt]);
        return Orders::find((int)$order->id);
    }

    public function testReportCountsPaidOrdersByPaymentDate(): void
    {
        $id = $this->variant(50);
        $first = $this->sale($id, '2026-03-10 23:59:59', 2);
        $this->sale($id, '2026-03-01 00:00:00');
        $this->sale($id, '2026-02-28 12:00:00');
        $refunded = $this->sale($id, '2026-03-05 10:00:00');
        Db::update('shop_orders', (int)$refunded->id, ['status' => 'refunded']);
        $this->order($id);

        $report = SalesReport::read(['periodo' => 'mes'], new \DateTimeImmutable('2026-03-10 15:00'));
        $totals = $report->totals();
        self::assertSame([34000, 2, 17000, 3], [$totals['sales'], $totals['orders'], $totals['average'], $totals['pieces']]);
        self::assertSame(12000, $report->previous()->totals()['sales']);
        self::assertSame((int)round(12000 + 22000 + 12000 / 9 * 21), $report->projection(), 'o que já vendeu hoje entra na conta');
        $quiet = SalesReport::read(['periodo' => 'mes', 'canal' => 'mercadolivre'], new \DateTimeImmutable('2026-03-10'));
        self::assertNull($quiet->projection(), 'sem venda até ontem não há ritmo para prever');
        $series = $report->series()['points'];
        self::assertCount(10, $series);
        self::assertSame([12000, 22000], [$series['2026-03-01'], $series['2026-03-10']]);
        self::assertSame([3, 30000], [$report->table('produtos')[0]->quantity, $report->table('produtos')[0]->total]);
        self::assertSame(1, $report->table('cancelados')[0]->quantity);
        self::assertSame('Confirmado no painel', $report->table('pagamentos')[0]->label);
        self::assertSame($first->customer_email, $report->table('clientes')[0]->detail);
        foreach (array_keys(SalesReport::TABLES) as $name) {
            self::assertNotEmpty(iterator_to_array($report->export($name), false));
        }
        self::assertSame(0, SalesReport::read(['periodo' => 'mes', 'canal' => 'mercadolivre'], new \DateTimeImmutable('2026-03-10'))->totals()['orders']);
    }

    public function testLongPeriodsGroupByMonthAndInvalidDatesFallBack(): void
    {
        $today = new \DateTimeImmutable('2026-03-10');
        $report = SalesReport::read(['periodo' => 'datas', 'de' => '2026-03-31', 'ate' => '2025-10-31'], $today);
        self::assertSame(['2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03'], array_keys($report->series()['points']));
        $report = SalesReport::read(['periodo' => 'datas', 'de' => '2026-02-31', 'ate' => ['x']], $today);
        self::assertSame(30, $report->days());
    }

    public function testFiltersAndExportsOrders(): void
    {
        $id = $this->variant(20);
        $a = $this->sale($id, '2026-03-10 10:00:00', 2);
        $b = $this->order($id);
        Db::update('shop_orders', (int)$a->id, ['customer_name' => '=HYPERLINK("x")', 'ship_state' => 'BA']);
        Db::update('shop_orders', (int)$b->id, ['ship_state' => 'SP']);
        $find = static function (array $input): array {
            [$where, $params] = OrderSearch::where(OrderSearch::clean($input));
            return array_map('intval', array_column(Db::all("SELECT o.id FROM shop_orders o WHERE {$where} ORDER BY o.id", $params), 'id'));
        };
        $both = [(int)$a->id, (int)$b->id];
        self::assertSame($both, $find([]));
        self::assertSame($both, $find(['status' => 'nada', 'de' => '31/12/2026', 'q' => ['x']]), 'filtro inválido é ignorado');
        self::assertSame([$both[0]], $find(['de' => '2026-03-10', 'ate' => '2026-03-10']));
        self::assertSame([$both[0]], $find(['pagamento' => 'manual']));
        self::assertSame([$both[1]], $find(['uf' => 'SP', 'status' => 'pending']));
        self::assertSame($both, $find(['produto' => Db::value('SELECT sku FROM shop_variants WHERE id=:v', ['v' => $id])]));
        self::assertSame([], $find(['q' => '%']), 'o % digitado é texto');

        $stream = fopen('php://memory', 'w+');
        Csv::write($stream, OrderSearch::export(OrderSearch::clean(['uf' => 'BA']), true));
        rewind($stream);
        $csv = stream_get_contents($stream);
        self::assertStringStartsWith("\xEF\xBB\xBFPedido;Data;", $csv);
        self::assertStringContainsString("'=HYPERLINK", $csv);
        self::assertStringContainsString(';2;100,00;200,00', $csv);
        self::assertCount(3, iterator_to_array(OrderSearch::export([], false), false));
    }
}
