<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Invoices;
use Source\Services\Shop\Payments;
use Source\Services\Shop\ShopException;

/** Nota feita em outro emissor e registrada no pedido. */
final class InvoiceTest extends ShopTestCase
{
    /** CNPJ e número inventados, com o dígito verificador certo. */
    private static function key(string $company = '12345678000195', int $number = 4321): string
    {
        $base = '312612' . $company . '55' . '001' . str_pad((string)$number, 9, '0', STR_PAD_LEFT) . '1' . '87654321';
        foreach (range(0, 9) as $digit) {
            if (Invoices::validKey($base . $digit)) {
                return $base . $digit;
            }
        }
        self::fail('Chave sem dígito.');
    }

    private function paid(): int
    {
        $order = $this->order($this->variant());
        Payments::confirmManually((int)$order->id, 1);
        return (int)$order->id;
    }

    private function refused(callable $work, string $message): void
    {
        try {
            $work();
            self::fail("Era esperado: {$message}");
        } catch (ShopException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testKeyFillsNumberAndSeries(): void
    {
        $id = $this->paid();
        Invoices::save($id, '', chunk_split(self::key(), 4, ' '), [], 1);
        $invoice = Invoices::find($id);
        self::assertSame(['4321', '1', self::key(), 'manual'], [$invoice->number, $invoice->series, $invoice->access_key, $invoice->source]);
    }

    public function testXmlBringsTheKeyAndFilesComeBackIntact(): void
    {
        $id = $this->paid();
        $xml = '<?xml version="1.0"?><nfeProc><NFe><infNFe versao="4.00" Id="NFe' . self::key() . '"></infNFe></NFe></nfeProc>';
        $pdf = "%PDF-1.4\n" . random_bytes(5000);
        Invoices::save($id, '', '', ['xml' => $xml, 'pdf' => $pdf], 1);
        self::assertSame('4321', Invoices::find($id)->number);
        self::assertSame(['pdf', 'xml'], Invoices::find($id)->files);
        self::assertSame($pdf, Db::value("SELECT content FROM shop_invoice_files WHERE order_id=:o AND kind='pdf'", ['o' => $id]));
        // Outra nota no lugar leva embora os arquivos da anterior.
        Invoices::save($id, '', self::key(number: 4322), [], 1);
        self::assertSame([], Invoices::find($id)->files);
    }

    public function testCompanyNumberMayHaveLetters(): void
    {
        self::assertTrue(Invoices::validKey(self::key('12ABC34501DE35')));
    }

    public function testRefusesWhatIsNotAnInvoice(): void
    {
        $id = $this->paid();
        $this->refused(fn() => Invoices::save($id, '', substr(self::key(), 0, 40), [], 1), '44 posições');
        $this->refused(fn() => Invoices::save($id, '', '', [], 1), 'Informe');
        $this->refused(fn() => Invoices::save($id, '1', '', ['pdf' => '<html>'], 1), 'PDF');
        $this->refused(fn() => Invoices::save($id, '1', '', ['xml' => '<nfse/>'], 1), 'NF-e');
        $pending = $this->order($this->variant());
        $this->refused(fn() => Invoices::save((int)$pending->id, '1', '', [], 1), 'pagamento');
        self::assertNull(Invoices::find($id));
    }
}
