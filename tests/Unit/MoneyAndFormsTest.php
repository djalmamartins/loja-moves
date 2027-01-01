<?php

declare(strict_types=1);

namespace LojaTests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Services\Shop\CheckoutForm;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Money;
use Source\Services\Shop\Payment\PixKeyGateway;

final class MoneyAndFormsTest extends TestCase
{
    #[DataProvider('typedAmounts')]
    public function testReadsWhatPeopleType(string $typed, ?int $cents): void
    {
        self::assertSame($cents, Money::parse($typed));
    }

    public static function typedAmounts(): array
    {
        return [['1.299,90', 129990], ['129,9', 12990], ['129.90', 12990], ['1.299', 129900], ['R$ 5', 500], ['', null], ['abc', null]];
    }

    public function testPixCodeHasTheExpectedFieldsAndChecksum(): void
    {
        $code = PixKeyGateway::code('123e4567-e12b-12d3-a456-426655440000', 'Fulano de Tal', 'BRASILIA', 0, '');
        self::assertStringStartsWith('00020126580014br.gov.bcb.pix0136123e4567-e12b-12d3-a456-426655440000520400005303986', $code);
        // Valor de conferência publicado para o CRC16/CCITT-FALSE.
        $crc = new \ReflectionMethod(PixKeyGateway::class, 'crc16');
        self::assertSame('29B1', $crc->invoke(null, '123456789'));
        self::assertSame($crc->invoke(null, substr($code, 0, -4)), substr($code, -4));
    }

    #[DataProvider('zipcodes')]
    public function testFindsTheStateByZipcode(string $zipcode, string $state): void
    {
        self::assertSame($state, Freight::state($zipcode));
    }

    public static function zipcodes(): array
    {
        return [['01310100', 'SP'], ['30130010', 'MG'], ['70040010', 'DF'], ['73700000', 'GO'], ['69005070', 'AM'], ['69301000', 'RR'], ['90010000', 'RS'], ['76801000', 'RO']];
    }

    public function testCheckoutTakesTheStateFromTheZipcodeAndNotFromTheBrowser(): void
    {
        $form = new CheckoutForm(['name' => "Ana D'Ávila", 'email' => 'ANA@Example.com', 'document' => '529.982.247-25', 'phone' => '(31) 98765-4321', 'zipcode' => '30130-010', 'street' => 'Rua <b>A</b>', 'number' => '1', 'district' => 'Centro', 'city' => 'BH', 'state' => 'SP'], false);
        self::assertSame([], $form->errors);
        self::assertSame('MG', $form->customer['ship_state']);
        self::assertSame('ana@example.com', $form->customer['customer_email']);
        self::assertSame('Rua A', $form->customer['ship_street']);
    }

    public function testRejectsDocumentWithOneWrongCheckDigit(): void
    {
        self::assertTrue(is_document('11222333000181'));
        self::assertFalse(is_document('11222333000182'));
        self::assertFalse(is_document('52998224724'));
    }

    /** O exemplo 12.ABC.345/01DE-35 é o da Receita Federal. */
    public function testCompanyNumberMayHaveLetters(): void
    {
        foreach (['12ABC34501DE35', '12.ABC.345/01DE-35', '12.abc.345/01de-35', '11.222.333/0001-81', '529.982.247-25'] as $valid) {
            self::assertTrue(is_document($valid), $valid);
        }
        foreach (['12ABC34501DE53', '12ABD34501DE35', '12ABC34501DE3A', '12ABC34501DE3', '5299822472A', '00000000000000', '11111111111', ''] as $invalid) {
            self::assertFalse(is_document($invalid), $invalid);
        }
        self::assertSame('12ABC34501DE35', clean_document(' 12.abc.345/01de-35 '));
        self::assertSame(['12.ABC.345/01DE-35', '11.222.333/0001-81', '529.982.247-25', '123'], array_map('format_document', ['12abc34501de35', '11222333000181', '52998224725', '123']));
        $form = new CheckoutForm(['name' => 'Ana Souza', 'email' => 'ana@example.com', 'document' => '12.abc.345/01de-35', 'phone' => '(31) 98765-4321'], true);
        self::assertSame('12ABC34501DE35', $form->customer['customer_document']);
        self::assertArrayNotHasKey('document', $form->errors);
    }

    public function testMissingPhotoShowsAPlaceholderInsteadOfBreakingThePage(): void
    {
        self::assertStringEndsWith('/sem-foto.svg', (string)image('images/nao-existe.jpg', 100, 100));
    }
}
