<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\Policies;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\SizeGuide;
use Source\Services\Shop\Store;

/** A tabela de medidas vira números só quando dá para confiar nela. A conta é testada no navegador, em tests/Browser. */
final class SizeGuideTest extends ShopTestCase
{
    private const SWIM = [['Tamanho', 'Busto', 'Cintura', 'Quadril'], ['P', '84 cm', '66 cm', '92 cm'], ['M', '90 cm', '72 cm', '98 cm'], ['G', '96 cm', '78 cm', '104 cm']];

    private static function product(array $chart, string $mode = 'auto', array $sizes = ['P', 'M', 'G'], string $option = 'Tamanho'): object
    {
        return (object)['size_chart' => $chart, 'size_guide' => $mode, 'variants' => array_map(static fn(string $size): object => (object)['options' => ['Cor' => 'Azul', $option => $size]], $sizes)];
    }

    public function testReadsTheChartOfTheProduct(): void
    {
        $guide = SizeGuide::read(self::product(self::SWIM))['guide'];
        self::assertSame('Tamanho', $guide['option']);
        self::assertSame(['P', 'M', 'G'], $guide['sizes']);
        self::assertSame(['busto', 'cintura', 'quadril'], array_column($guide['measures'], 'key'));
        self::assertSame([84.0, 90.0, 96.0], $guide['measures'][0]['min']);
    }

    /** @return array<string,array{array,string,list<string>,string}> tabela, modo, tamanhos à venda e o motivo de não sugerir */
    public static function refused(): array
    {
        return [
            'sem tabela' => [[], 'auto', ['P'], ''],
            'bermuda medida esticada' => [[['Tamanho', 'Cintura'], ['P', '36 cm'], ['M', '39 cm']], 'auto', ['P', 'M'], 'doubt'],
            'busto da roupa ao lado do comprimento' => [[['Tamanho', 'Busto', 'Comprimento'], ['P', '108 cm', '130 cm'], ['M', '114 cm', '132 cm']], 'auto', ['P', 'M'], 'doubt'],
            'só medidas da peça' => [[['Tamanho', 'Largura', 'Comprimento'], ['P', '52 cm', '70 cm']], 'auto', ['P'], 'names'],
            'outros tamanhos' => [self::SWIM, 'auto', ['38', '40'], 'sizes'],
            'fora de ordem' => [[['Tamanho', 'Busto'], ['P', '90'], ['M', '84']], 'auto', ['P', 'M'], 'order'],
            'célula vazia' => [[['Tamanho', 'Busto'], ['P', '84'], ['M', '']], 'auto', ['P', 'M'], 'names'],
            'lojista desligou' => [self::SWIM, 'off', ['P', 'M', 'G'], 'off'],
        ];
    }

    #[DataProvider('refused')]
    public function testDoesNotGuessWhenTheChartDoesNotHelp(array $chart, string $mode, array $sizes, string $reason): void
    {
        self::assertSame(['guide' => null, 'reason' => $reason], SizeGuide::read(self::product($chart, $mode, $sizes)));
    }

    public function testShopkeeperSaysTheChartIsOfTheBody(): void
    {
        $guide = SizeGuide::read(self::product([['Tamanho', 'Busto', 'Comprimento', 'Altura'], ['p', '48', '40', '1,00 m'], ['m', '52', '44', '1,10 m']], 'body', ['P', 'M']))['guide'];
        self::assertSame(['P', 'M'], $guide['sizes']);
        self::assertSame(['busto', 'altura'], array_column($guide['measures'], 'key'));
        self::assertSame([100.0, 110.0], $guide['measures'][1]['min']);
    }

    public function testRangesOtherNamesAndChartOnItsSide(): void
    {
        $guide = SizeGuide::read(self::product([['', '35', '36'], ['Comprimento do pé (cm)', '22,5 a 23', '23,1-23,7']], 'auto', ['35', '36'], 'Numeração'))['guide'];
        self::assertSame('Numeração', $guide['option']);
        self::assertSame('Pé', $guide['measures'][0]['name']);
        self::assertSame([[22.5, 23.1], [23.0, 23.7]], [$guide['measures'][0]['min'], $guide['measures'][0]['max']]);
    }

    public function testStartsOffAndKeepsWhatTheShopkeeperWrites(): void
    {
        self::assertNull(SizeGuide::of(self::product(self::SWIM)));
        $names = ['Busto', '', 'Costas'];
        SizeGuide::save(true, 'Qual é o meu?', '1,5', $names, ['Meça', '', 'Do pescoço à cauda']);
        self::assertSame('Qual é o meu?', SizeGuide::label());
        self::assertSame(1.5, SizeGuide::slack());
        self::assertSame(['Busto', 'Costas'], array_column(SizeGuide::measures(), 'name'));
        self::assertSame(['busto'], array_column(SizeGuide::of(self::product(self::SWIM))['measures'], 'key'));
        // Uma medida do próprio lojista, como a do cachorro num pet shop, vale sem marcar produto por produto.
        self::assertNotNull(SizeGuide::of(self::product([['Tamanho', 'Costas'], ['P', '25'], ['M', '32']])));
        foreach ([['', [], ''], ['9', $names, ''], ['2', ['Busto', 'BUSTO (cm)'], '']] as [$slack, $list]) {
            try {
                SizeGuide::save(true, '', $slack, $list, []);
                self::fail('Deveria recusar.');
            } catch (ShopException) {
                self::assertSame('Qual é o meu?', SizeGuide::label());
            }
        }
    }

    public function testListsTheProductsWithoutSuggestionFirst(): void
    {
        foreach ([['Biquíni', self::SWIM], ['Camisa', [['Tamanho', 'Largura'], ['M', '55 cm']]], ['Canga', []]] as [$name, $chart]) {
            $this->variant(5, '10.00', ['Tamanho' => 'M'], Db::insert('shop_products', ['name' => $name, 'slug' => Catalog::uniqueSlug('shop_products', $name), 'status' => 'active', 'size_chart_json' => json_encode($chart)]));
        }
        self::assertSame([['Camisa', 'names'], ['Biquíni', '']], array_map(static fn(object $p): array => [$p->name, $p->reason], SizeGuide::products()));
    }

    public function testPoliciesTellWhereTheMeasuresStay(): void
    {
        self::assertStringNotContainsString('sugerir seu tamanho', Policies::html('privacidade'));
        Store::set('sizes.enabled', '1');
        self::assertStringContainsString('A loja não recebe essas medidas', Policies::html('privacidade'));
        self::assertStringContainsString('guarda seus favoritos e suas medidas (se você marcar essa opção) no seu próprio aparelho', Policies::html('cookies'));
    }
}
