<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Http;
use Source\Services\Shop\Zipcodes;

final class ZipcodeTest extends ShopTestCase
{
    public function testFullZipcodeIsAskedOnlyOnce(): void
    {
        $this->answer(static fn(): array => [200, ['logradouro' => 'Avenida Paulista', 'bairro' => 'Bela Vista', 'localidade' => 'São Paulo', 'uf' => 'SP']]);

        $address = ['street' => 'Avenida Paulista', 'district' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP'];
        self::assertSame($address, Zipcodes::find('01310100'));
        self::assertSame($address, Zipcodes::find('01310100'));
        self::assertFalse(Zipcodes::missing('01310100'));
        self::assertCount(1, $this->requests);
    }

    public function testCityZipcodeComesWithoutStreetAndDistrict(): void
    {
        $this->answer(static fn(): array => [200, ['logradouro' => '', 'bairro' => '', 'localidade' => 'Pimenta', 'uf' => 'MG']]);

        self::assertSame(['street' => '', 'district' => '', 'city' => 'Pimenta', 'state' => 'MG'], Zipcodes::find('35585000'));
        self::assertFalse(Zipcodes::missing('35585000'));
    }

    public function testUnknownZipcodeIsMissingWithTextOrBooleanAnswer(): void
    {
        foreach (['99999999' => 'true', '99999998' => true] as $zipcode => $flag) {
            $this->answer(static fn(): array => [200, ['erro' => $flag]]);
            self::assertTrue(Zipcodes::missing((string)$zipcode));
        }
    }

    public function testServiceFailureNeverAccusesTheZipcode(): void
    {
        Http::fake(static fn() => throw new \RuntimeException('Sem resposta'));
        self::assertNull(Zipcodes::find('01310100'));
        self::assertFalse(Zipcodes::missing('01310100'));

        foreach ([[500, []], [429, ['erro' => 'true']], [200, []]] as $i => $reply) {
            $this->answer(static fn(): array => $reply);
            self::assertFalse(Zipcodes::missing("0131010{$i}9"));
        }
    }

    public function testLookupIsRetriedAfterTheServiceComesBack(): void
    {
        Http::fake(static fn() => throw new \RuntimeException('Sem resposta'));
        Zipcodes::find('99999999');
        $this->answer(static fn(): array => [200, ['erro' => 'true']]);
        self::assertFalse(Zipcodes::missing('99999999'), 'Logo depois da falha não insiste.');

        $_SESSION['zipcodes']['99999999']['at'] -= 61;
        self::assertTrue(Zipcodes::missing('99999999'));
    }
}
