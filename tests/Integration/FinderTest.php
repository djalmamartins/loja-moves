<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Bundles;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;

/** Achar pelo aparelho: o cliente escolhe o dele e vê só o que serve. */
final class FinderTest extends ShopTestCase
{
    private function product(string $name, array $attributes = []): int
    {
        return Db::insert('shop_products', ['name' => $name, 'slug' => strtolower($name), 'status' => 'active', 'attributes_json' => json_encode($attributes, JSON_UNESCAPED_UNICODE)]);
    }

    private function names(string $device): array
    {
        $names = array_column(Catalog::listing(['options' => ['Aparelho' => $device]])['items'], 'name');
        sort($names);
        return $names;
    }

    public function testFilterAlsoFindsWhatTheSpecSheetSaysFits(): void
    {
        $case = $this->product('Capa');
        $this->variant(5, '50.00', ['Aparelho' => 'iPhone 17'], $case);
        $this->variant(5, '50.00', ['Aparelho' => 'iPhone 17 Pro'], $case);
        $this->variant(5, '90.00', [], $this->product('Base', ['compatibilidade' => 'iPhone 17 Pro, iPhone 16']));
        $this->variant(5, '90.00', ['Cor' => 'Preto'], $this->product('Cabo', ['compatibilidade' => 'iPhone 17,iPad Pro']));
        // Tem a opção: vale o que está à venda, e não o que a ficha diz.
        $this->variant(5, '30.00', ['Aparelho' => 'iPhone 16'], $this->product('Vidro', ['compatibilidade' => 'iPhone 17']));
        $this->variant(5, '30.00', [], $this->product('Meia'));

        self::assertSame(['Cabo', 'Capa'], $this->names('iPhone 17'), 'iPhone 17 não é iPhone 17 Pro');
        self::assertSame(['Base', 'Capa'], $this->names('iPhone 17 Pro'));
        self::assertSame(['Base', 'Vidro'], $this->names('iPhone 16'));
        self::assertSame([], $this->names('iPhone'));
    }

    public function testFilteredCardOpensTheProductOnTheChosenOption(): void
    {
        $case = $this->product('Capa');
        $this->variant(5, '40.00', ['Aparelho' => 'iPhone 17', 'Cor' => 'Preto'], $case);
        $gone = $this->variant(0, '45.00', ['Aparelho' => 'iPhone 17 Pro', 'Cor' => 'Preto'], $case);
        $here = $this->variant(5, '50.00', ['Aparelho' => 'iPhone 17 Pro', 'Cor' => 'Azul'], $case);
        $sku = static fn(int $id): string => (string)Db::value('SELECT sku FROM shop_variants WHERE id=:id', ['id' => $id]);

        $card = Catalog::listing(['options' => ['Aparelho' => 'iPhone 17 Pro']])['items'][0];
        self::assertSame("/produto/capa?sku={$sku($here)}", $card->href, 'abre na que tem estoque');
        $card = Catalog::listing(['options' => ['Aparelho' => 'iPhone 17 Pro', 'Cor' => 'Preto']])['items'][0];
        self::assertSame("/produto/capa?sku={$sku($gone)}", $card->href);
        self::assertObjectNotHasProperty('href', Catalog::listing()['items'][0], 'sem filtro, o endereço é o de sempre');
    }

    public function testOnlyALongListNamesThePage(): void
    {
        self::assertTrue(Catalog::long('Aparelho', range(1, 13)));
        self::assertFalse(Catalog::long('Aparelho', range(1, 12)));
        self::assertFalse(Catalog::long('Cor', range(1, 40)), 'cor tem amostra');
    }

    public function testKitInviteSaysSizeOnlyWhenItIsJustSize(): void
    {
        $kit = static fn(array $options): object => (object)['match_option' => 'Cor', 'products' => [(object)['variants' => [(object)['options' => $options]]]]];
        self::assertSame('o tamanho', Bundles::asks([$kit(['Cor' => 'Azul', 'Tamanho' => 'M'])]));
        self::assertSame('as opções', Bundles::asks([$kit(['Cor' => 'Azul', 'Tamanho' => 'M']), $kit(['Aparelho' => 'iPhone 17'])]));
    }

    public function testLongListIsSeparatedByTheStartOfTheName(): void
    {
        $case = $this->product('Capa');
        foreach (['iPhone 15', 'iPhone 16', 'iPhone 17', 'iPad Air'] as $device) {
            $this->variant(5, '50.00', ['Aparelho' => $device], $case);
        }
        self::assertSame(['' => ['iPad Air', 'iPhone 15', 'iPhone 16', 'iPhone 17']], Catalog::grouped('Aparelho'));
        foreach (['iPhone 12', 'iPhone 13', 'iPhone 14', 'iPad Pro', 'Galaxy S26'] as $device) {
            $this->variant(5, '50.00', ['Aparelho' => $device], $case);
        }
        $groups = Catalog::grouped('Aparelho');
        self::assertSame(['iPad', 'iPhone', 'Outros'], array_keys($groups));
        self::assertSame(['Galaxy S26'], $groups['Outros']);
        self::assertSame([], Catalog::grouped('Carro'));
    }

    public function testHomeSectionNeedsAnOptionAndListsWhatIsForSale(): void
    {
        $page = static fn(string $option): array => HomePage::read(['sections' => ['f1' => ['type' => 'finder', 'show' => '1', 'title' => 'Ache a sua', 'option' => $option]]]);
        self::assertStringContainsString('escolha a opção', HomePage::problems($page(''))[0]);
        self::assertSame([], HomePage::problems($page('Tamanho')));
        self::assertSame([], HomePage::ready($page('Tamanho'))[0]['groups'], 'sem produto com a opção, a loja não mostra a seção');
        $this->variant(5, '50.00', ['Tamanho' => 'M'], $this->product('Blusa'));
        self::assertSame(['' => ['M']], HomePage::ready($page('Tamanho'))[0]['groups']);
    }
}
