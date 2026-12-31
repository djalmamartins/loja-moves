<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Dispatch;
use Source\Services\Shop\ItemCode;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Paper\AddressLabels;
use Source\Services\Shop\Paper\Barcode;
use Source\Services\Shop\Paper\OrderPapers;
use Source\Services\Shop\Paper\Pdf;
use Source\Services\Shop\Paper\ProductLabels;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\StockExits;

/** Conferência, saída, saída avulsa e papéis impressos. */
final class DispatchTest extends ShopTestCase
{
    private int $user;

    protected function setUp(): void
    {
        parent::setUp();
        Db::run("DELETE FROM users WHERE email='estoque@saida.test'");
        $this->user = Db::insert('users', ['first_name' => 'Bia', 'last_name' => 'Estoque', 'email' => 'estoque@saida.test', 'document' => '80000000001', 'password' => 'x']);
    }

    protected function tearDown(): void
    {
        Db::run("DELETE FROM users WHERE email='estoque@saida.test'");
        parent::tearDown();
    }

    private function paid(int $variant, int $quantity = 1): int
    {
        $id = (int)$this->order($variant, $quantity)->id;
        Orders::transition($id, 'paid');
        return $id;
    }

    private function refused(callable $work, string $message): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
            return;
        }
        self::fail("Deveria recusar: {$message}");
    }

    private static function text(Pdf $pdf): string
    {
        $text = '';
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf->Output('S'), $streams);
        foreach ($streams[1] as $stream) {
            $text .= @gzuncompress($stream) ?: '';
        }
        return mb_convert_encoding(strtr($text, ['\\(' => '(', '\\)' => ')']), 'UTF-8', 'Windows-1252');
    }

    public function testCheckingAndLeavingNeverTouchTheStock(): void
    {
        $variant = $this->variant(10);
        $id = $this->paid($variant, 2);
        self::assertSame([8, 0], $this->stock($variant));
        $sku = (string)Db::value('SELECT sku FROM shop_variants WHERE id=:v', ['v' => $variant]);
        self::assertStringContainsString('Peça', Dispatch::scan($id, mb_strtolower($sku), $this->user));
        self::assertSame('processing', Orders::find($id)->status);
        self::assertNull(Dispatch::of($id)->checked_at);
        Dispatch::scan($id, ItemCode::internal($variant), $this->user);
        self::assertSame('Bia Estoque', Dispatch::of($id)->checked_name);
        $this->refused(fn() => Dispatch::scan($id, $sku, $this->user), 'já está completo');
        Dispatch::volumes($id, 2);
        Dispatch::leave($id, $this->user);
        $dispatch = Dispatch::of($id);
        self::assertSame(['shipped', 'Bia Estoque', 2], [Orders::find($id)->status, $dispatch->left_name, (int)$dispatch->volumes]);
        self::assertSame([8, 0], $this->stock($variant));
        $this->refused(fn() => Dispatch::leave($id, $this->user), 'aguardando saída');
        self::assertSame(1, (int)Db::value("SELECT COUNT(*) FROM shop_stock_moves WHERE variant_id=:v", ['v' => $variant]));
    }

    public function testScanRefusesWhatIsNotInTheOrder(): void
    {
        $id = $this->paid($this->variant());
        $other = $this->variant();
        $this->refused(fn() => Dispatch::scan($id, ItemCode::internal($other), $this->user), 'não é deste pedido');
        $this->refused(fn() => Dispatch::scan($id, 'NADA', $this->user), 'não encontrado');
        self::assertSame(0, (int)Db::value('SELECT SUM(checked) FROM shop_order_items'));
        self::assertSame('paid', Orders::find($id)->status);
        $pending = (int)$this->order($other)->id;
        $this->refused(fn() => Dispatch::all($pending, true, $this->user), 'pedido pago');
    }

    public function testManufacturerCodeWorksWithAndWithoutLeadingZeros(): void
    {
        $variant = $this->variant();
        Db::update('shop_variants', $variant, ['gtin' => '036000291452']);
        $id = $this->paid($variant, 2);
        Dispatch::scan($id, '0036000291452', $this->user);
        Dispatch::scan($id, '36000291452', $this->user);
        self::assertNotNull(Dispatch::of($id)->checked_at);
        self::assertSame($variant, (int)ItemCode::find('0036000291452')->id);
    }

    public function testCountingByHandStaysWithinTheOrderAndCanBeReopened(): void
    {
        $id = $this->paid($this->variant(), 3);
        $item = (int)Dispatch::items($id)[0]->id;
        Dispatch::set($id, $item, 99, $this->user);
        self::assertSame(3, (int)Dispatch::items($id)[0]->checked);
        self::assertNotNull(Dispatch::of($id)->checked_at);
        Dispatch::set($id, $item, 1, $this->user);
        self::assertNull(Dispatch::of($id)->checked_at);
        $foreign = (int)Dispatch::items($this->paid($this->variant()))[0]->id;
        $this->refused(fn() => Dispatch::set($id, $foreign, 1, $this->user), 'não é deste pedido');
    }

    public function testQueueFollowsTheOrder(): void
    {
        $count = static fn(string $tab): int => Dispatch::count(Dispatch::clean(['aba' => $tab]));
        $id = $this->paid($this->variant());
        $this->order($this->variant());
        self::assertSame([1, 0, 0], array_map($count, ['separar', 'conferidos', 'sairam']));
        Dispatch::all($id, true, $this->user);
        self::assertSame([0, 1, 0], array_map($count, ['separar', 'conferidos', 'sairam']));
        // A transportadora avisou da postagem antes de alguém registrar: vale como saída, sem responsável.
        Orders::transition($id, 'shipped');
        self::assertSame([0, 0, 1], array_map($count, ['separar', 'conferidos', 'sairam']));
        self::assertNull(Dispatch::of($id)->left_name);
        $first = Dispatch::of($id)->left_at;
        Orders::transition($id, 'delivered', $this->user);
        self::assertSame([$first, null], [Dispatch::of($id)->left_at, Dispatch::of($id)->left_name]);
        self::assertSame(0, Dispatch::count(Dispatch::clean(['aba' => 'sairam', 'ate' => '2020-01-01'])));
    }

    public function testDocumentsRefuseOrdersThatWillNotShip(): void
    {
        $open = $this->paid($this->variant());
        $pending = $this->order($this->variant());
        $this->refused(fn() => Dispatch::chosen("{$open},{$pending->id}"), $pending->number);
        $this->refused(fn() => Dispatch::chosen('abc'), 'pelo menos um');
        self::assertCount(1, Dispatch::chosen("{$open},{$open}"));
    }

    public function testLooseExitTakesStockOnceAndCanBeUndone(): void
    {
        $a = $this->variant(5);
        $b = $this->variant(1);
        $id = StockExits::register([$a => 2, $b => 1], 'exit_loss', 'Molhou', $this->user);
        self::assertSame([[3, 0], [0, 0]], [$this->stock($a), $this->stock($b)]);
        self::assertSame(['exit_loss', $this->user], [(string)Db::value('SELECT reason FROM shop_stock_moves WHERE variant_id=:v', ['v' => $a]), (int)Db::value('SELECT user_id FROM shop_stock_moves WHERE variant_id=:v', ['v' => $a])]);
        StockExits::undo($id, $this->user);
        self::assertSame([[5, 0], [1, 0]], [$this->stock($a), $this->stock($b)]);
        $this->refused(fn() => StockExits::undo($id, $this->user), 'já foi desfeita');
        self::assertSame([5, 0], $this->stock($a));
    }

    public function testLooseExitNeverTakesReservedPieces(): void
    {
        $variant = $this->variant(2);
        $free = $this->variant(9);
        $this->order($variant, 2);
        $this->refused(fn() => StockExits::register([$free => 1, $variant => 1], 'exit_use', '', $this->user), '0 livre');
        self::assertSame([[2, 2], [9, 0]], [$this->stock($variant), $this->stock($free)]);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_stock_exits'));
        $this->refused(fn() => StockExits::register([$free => 1], 'exit_other', '', $this->user), 'motivo na observação');
        $this->refused(fn() => StockExits::register([$free => -3], 'exit_loss', '', $this->user), 'pelo menos uma peça');
    }

    public function testGtinIsPrintedOnlyWhenValid(): void
    {
        self::assertTrue(ItemCode::validGtin('7891000315507'));
        self::assertTrue(ItemCode::validGtin('96385074'));
        self::assertFalse(ItemCode::validGtin('7891000315508'));
        self::assertFalse(ItemCode::validGtin('0000000000000'));
        $item = (object)['id' => 12, 'gtin' => '7891000315507', 'sku' => 'CAM-01'];
        self::assertSame('7891000315507', ProductLabels::code($item, 37, false)[1]);
        $item->gtin = '7891000315508';
        self::assertSame('CAM-01', ProductLabels::code($item, 37, false)[1]);
        $item->sku = 'CAMISETA-OVERSIZED-ROXA-GG';
        self::assertSame('20000012', ProductLabels::code($item, 37, false)[1]);
        $item->sku = 'CALÇA';
        self::assertSame('20000012', ProductLabels::code($item, 37, true)[1]);
        self::assertSame(95, strlen(Barcode::ean13('7891000315507')));
    }

    public function testEveryLabelFormatFitsThePage(): void
    {
        foreach (ProductLabels::FORMATS + AddressLabels::FORMATS as $key => $format) {
            foreach ([0, 1] as $axis) {
                $at = $format['at'][$axis] ?? 0;
                $end = $at + ($format['grid'][$axis] - 1) * ($format['step'][$axis] ?? $format['label'][$axis]) + $format['label'][$axis];
                self::assertLessThanOrEqual($format['page'][$axis] + 0.01, $end, $key);
                // Sobra igual dos dois lados: a folha pode entrar virada.
                self::assertEqualsWithDelta($at, $format['page'][$axis] - $end, 0.11, $key);
            }
            self::assertGreaterThanOrEqual(strlen(Barcode::ean13('7891000315507')) * 0.25, $format['label'][0]);
        }
    }

    public function testLabelsCountPagesAndSkipUsedOnes(): void
    {
        $a = $this->variant();
        $b = $this->variant();
        self::assertSame([$a => 3, $b => 64], ProductLabels::parse("{$a}x3,{$b}x64,lixo,5x0"));
        self::assertSame(2, ProductLabels::pdf([$a => 3, $b => 64], 'a4-65')->PageNo());
        self::assertSame(1, ProductLabels::pdf([$a => 1, $b => 64], 'a4-65')->PageNo());
        self::assertSame(2, ProductLabels::pdf([$a => 1, $b => 64], 'a4-65', ['skip' => 1])->PageNo());
        self::assertStringContainsString('R$ 100,00', self::text(ProductLabels::pdf([$a => 1], 'rolo-50x30', ['price' => true])));
        self::assertStringNotContainsString('R$', self::text(ProductLabels::pdf([$a => 1], 'rolo-50x30')));
        $this->refused(static fn() => ProductLabels::pdf([$a => 5000], 'a4-65'), 'por vez');
    }

    public function testAddressLabelPrintsOnePerVolumeWithoutPersonalNumbers(): void
    {
        $id = $this->paid($this->variant());
        Dispatch::volumes($id, 5);
        $pdf = AddressLabels::pdf(Dispatch::chosen((string)$id), 'a4-4');
        self::assertSame(2, $pdf->PageNo());
        $text = self::text($pdf);
        foreach (['Ana Souza', "Rua A,\u{a0}1", 'CEP 30130-010', 'Volume 5 de 5', 'Rua da Loja, 10', AddressLabels::NOTICE] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertStringNotContainsString('52998224725', $text);
        self::assertStringNotContainsString('31987654321', $text);
        Db::update('shop_orders', $id, ['ship_street' => null]);
        $this->refused(static fn() => AddressLabels::pdf(Dispatch::chosen((string)$id), 'a4-4'), 'Sem endereço completo');
    }

    public function testPickListAndManifestShowEveryPieceOfASet(): void
    {
        $variant = $this->variant();
        $one = $this->paid($variant, 2);
        $two = $this->paid($variant, 1);
        Db::update('shop_orders', $one, ['sets_json' => json_encode([['name' => 'Verão', 'quantity' => 1, 'pieces' => [['name' => 'Top Folha', 'options' => 'Verde / M'], ['name' => 'Calcinha Folha', 'options' => 'Areia / P']]]])]);
        $orders = Dispatch::chosen("{$two},{$one}");
        $text = self::text(OrderPapers::pickList($orders, 'Bia'));
        foreach (['Tudo o que buscar no estoque: 3 peça(s)', 'Top Folha (Verde / M) + Calcinha Folha (Areia / P)', $orders[0]->number, $orders[1]->number] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertStringNotContainsString('Rua A', $text);
        $manifest = OrderPapers::manifest($orders, 'Bia');
        self::assertSame(1, $manifest->PageNo());
        self::assertStringContainsString('2 pedido(s), 2 volume(s), 0,90 kg', self::text($manifest));
        Db::update('shop_orders', $two, ['shipping_label' => 'Outra']);
        self::assertSame(2, OrderPapers::manifest(Dispatch::chosen("{$two},{$one}"), 'Bia')->PageNo());
    }

    public function testPaperSurvivesTextOutsideThePdfFonts(): void
    {
        self::assertSame('Ana Conceição', mb_convert_encoding(Pdf::clean("Ana 🌴 Conceic\u{0327}a\u{0303}o"), 'UTF-8', 'Windows-1252'));
    }
}
