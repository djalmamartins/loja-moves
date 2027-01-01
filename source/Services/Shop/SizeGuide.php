<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Sugestão de tamanho pela tabela de medidas do próprio produto. Aqui a tabela vira números; a conta é feita no navegador
 * (tamanho.js), para as medidas do corpo nunca chegarem ao servidor.
 */
final class SizeGuide
{
    public const LABEL = 'Descubra seu tamanho';
    public const SLACK = 2.0;
    public const LIMIT = 15;

    /** O que a tabela do produto mostra (shop_products.size_guide). */
    public const MODES = ['auto' => 'A loja reconhece', 'body' => 'Medidas do corpo', 'off' => 'Medidas da peça, sem sugestão'];

    /** Por que um produto com tabela não mostra o botão. */
    public const REASONS = [
        'off' => 'Marcado como medidas da peça.',
        'sizes' => 'A primeira coluna não tem os tamanhos das variações.',
        'names' => 'Nenhuma coluna tem o nome de uma medida da lista, com um número em cada tamanho.',
        'order' => 'As medidas não crescem de um tamanho para o outro.',
        'doubt' => 'Parece ter medidas da peça. Se forem do corpo, marque no produto.',
    ];

    /** Nome => outros nomes, como medir e a faixa em que a loja acredita sozinha que é medida do corpo (null: só quando o lojista marca). */
    private const KNOWN = [
        'Busto' => [['peito', 'torax'], 'Passe a fita na parte mais cheia do busto, sem apertar.', [60, 200]],
        'Cintura' => [[], 'Passe a fita na parte mais fina da cintura.', [50, 200]],
        'Quadril' => [[], 'Passe a fita na parte mais larga do quadril.', [60, 200]],
        'Pé' => [['comprimento do pe', 'tamanho do pe'], 'Meça do calcanhar à ponta do dedo mais comprido.', [8, 35]],
        'Altura' => [[], 'Meça da cabeça ao chão, sem sapatos.', null],
        'Coxa' => [[], 'Passe a fita na parte mais larga da coxa.', null],
        'Braço' => [[], 'Passe a fita na parte mais larga do braço.', null],
        'Punho' => [['pulso'], 'Passe a fita em volta do punho.', null],
        'Pescoço' => [[], 'Passe a fita em volta da base do pescoço.', null],
        'Cabeça' => [[], 'Passe a fita em volta da cabeça, acima das orelhas.', null],
    ];

    /** Colunas que são da peça pronta. Com uma delas ao lado, o busto da tabela pode ser o da roupa, e a loja não arrisca. */
    private const PIECE = '/^(largura|comprimento|manga|ombro|altura da peca|barra|gancho|entreperna|cava)\b/';

    public static function on(): bool
    {
        return Store::enabled('sizes.enabled');
    }

    public static function label(): string
    {
        return trim((string)Store::setting('sizes.label')) ?: self::LABEL;
    }

    public static function slack(): float
    {
        $slack = Store::setting('sizes.slack');
        return is_numeric($slack) ? (float)$slack : self::SLACK;
    }

    /** @return list<array{name:string,how:string}> as medidas que a loja sabe pedir, na ordem em que aparecem */
    public static function measures(): array
    {
        $saved = json_decode((string)Store::setting('sizes.measures'), true);
        return is_array($saved) && $saved ? $saved : array_map(static fn(string $name, array $known): array => ['name' => $name, 'how' => $known[1]], array_keys(self::KNOWN), self::KNOWN);
    }

    /** @param array<mixed> $names @param array<mixed> $hows */
    public static function save(bool $on, string $label, string $slack, array $names, array $hows): void
    {
        $slack = str_replace(',', '.', trim($slack));
        if ($slack !== '' && (!is_numeric($slack) || $slack < 0 || $slack > 5)) {
            throw new ShopException('A diferença aceita vai de 0 a 5 cm.');
        }
        $measures = [];
        foreach ($names as $i => $name) {
            $name = is_string($name) ? mb_substr(trim(strip_tags($name)), 0, 40) : '';
            $key = self::key($name);
            if ($key === '') {
                continue;
            }
            if (isset($measures[$key])) {
                throw new ShopException("A medida {$name} está repetida.");
            }
            $how = is_string($hows[$i] ?? null) ? mb_substr(trim(strip_tags($hows[$i])), 0, 160) : '';
            $measures[$key] = ['name' => $name, 'how' => $how];
        }
        if (!$measures) {
            throw new ShopException('Deixe pelo menos uma medida na lista.');
        }
        if (count($measures) > self::LIMIT) {
            throw new ShopException('A lista vai até ' . self::LIMIT . ' medidas.');
        }
        Store::set('sizes.enabled', $on ? '1' : '0');
        Store::set('sizes.label', mb_substr(trim(strip_tags($label)), 0, 40));
        Store::set('sizes.slack', $slack);
        Store::set('sizes.measures', json_encode(array_values($measures), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** O que a página do produto precisa, ou null quando o botão não aparece. */
    public static function of(object $product): ?array
    {
        return self::on() ? self::read($product)['guide'] : null;
    }

    /**
     * @param object $product com size_chart, size_guide e variants
     * @return array{guide:?array{option:string,slack:float,sizes:list<string>,measures:list<array{key:string,name:string,how:string,min:list<float>,max:list<float>}>},reason:string} reason: chave de REASONS, ou vazio sem tabela
     */
    public static function read(object $product): array
    {
        $no = static fn(string $reason): array => ['guide' => null, 'reason' => $reason];
        $chart = array_values(array_filter((array)$product->size_chart, 'is_array'));
        if (count($chart) < 2) {
            return $no('');
        }
        $mode = $product->size_guide ?? 'auto';
        if ($mode === 'off') {
            return $no('off');
        }
        $found = self::option($chart, $product->variants);
        if (!$found) {
            // Tabela deitada: os tamanhos estão na primeira linha.
            $wide = max(array_map('count', $chart));
            $chart = array_map(static fn(int $i): array => array_map(static fn(array $row): string => (string)($row[$i] ?? ''), $chart), range(0, $wide - 1));
            $found = self::option($chart, $product->variants);
        }
        if (!$found) {
            return $no('sizes');
        }
        [$option, $sizes] = $found;
        $measures = [];
        $reason = 'names';
        $piece = (bool)array_filter($chart[0], static fn(mixed $head): bool => (bool)preg_match(self::PIECE, self::key((string)$head)) && !self::named((string)$head));
        foreach (array_slice($chart[0], 1, null, true) as $column => $head) {
            $known = self::named((string)$head);
            $cells = $known ? array_map(static fn(array $row): ?array => self::number((string)($row[$column] ?? '')), array_slice($chart, 1)) : [null];
            if (in_array(null, $cells, true) || isset($measures[$known['key']])) {
                continue;
            }
            [$min, $max] = [array_column($cells, 0), array_column($cells, 1)];
            [$up, $top] = [$min, $max];
            sort($up);
            sort($top);
            if ($up !== $min || $top !== $max) {
                $reason = 'order';
                continue;
            }
            if ($mode !== 'body' && ($piece || !$known['sure'] || $min[0] < $known['sure'][0] || end($max) > $known['sure'][1])) {
                $reason = 'doubt';
                continue;
            }
            $measures[$known['key']] = ['key' => $known['key'], 'name' => $known['name'], 'how' => $known['how'], 'min' => $min, 'max' => $max];
        }
        return $measures ? ['guide' => ['option' => $option, 'slack' => self::slack(), 'sizes' => $sizes, 'measures' => array_values($measures)], 'reason' => ''] : $no($reason);
    }

    /** @return list<object> produtos com tabela, os sem sugestão primeiro. Cada um com reason vazio quando a sugestão funciona. */
    public static function products(): array
    {
        $products = $rows = [];
        foreach (Db::all("SELECT id, name, status, size_chart_json, size_guide FROM shop_products WHERE status<>'archived' AND JSON_LENGTH(size_chart_json)>1 ORDER BY name") as $product) {
            $product->size_chart = json_decode($product->size_chart_json, true) ?: [];
            $product->variants = [];
            $products[(int)$product->id] = $product;
        }
        foreach ($products ? Db::all('SELECT product_id, options_json FROM shop_variants WHERE active=1 AND product_id IN (' . implode(',', array_keys($products)) . ')') : [] as $variant) {
            $products[(int)$variant->product_id]->variants[] = (object)['options' => json_decode($variant->options_json, true) ?: []];
        }
        foreach ($products as $product) {
            $product->reason = self::read($product)['reason'];
            $rows[] = $product;
        }
        usort($rows, static fn(object $a, object $b): int => ($a->reason === '') <=> ($b->reason === ''));
        return $rows;
    }

    /** Qual opção do produto a primeira coluna da tabela descreve. Os valores voltam escritos como na variação. @return ?array{0:string,1:list<string>} */
    private static function option(array $chart, array $variants): ?array
    {
        $options = [];
        foreach ($variants as $variant) {
            foreach ($variant->options as $name => $value) {
                $options[(string)$name][mb_strtolower(trim((string)$value))] = (string)$value;
            }
        }
        $sizes = array_map(static fn(array $row): string => trim((string)($row[0] ?? '')), array_slice($chart, 1));
        foreach ($options as $name => $values) {
            $named = array_map(static fn(string $size): string => $values[mb_strtolower($size)] ?? $size, $sizes);
            if (array_intersect($named, $values) && !in_array('', $sizes, true)) {
                return [$name, $named];
            }
        }
        return null;
    }

    /** A medida da lista da loja que esta coluna mostra. @return ?array{key:string,name:string,how:string,sure:?array{0:int,1:int}} */
    private static function named(string $head): ?array
    {
        $key = self::key($head);
        foreach (self::measures() as $measure) {
            $names = [self::key($measure['name'])];
            // A medida que o lojista escreveu por conta própria só pode ser do corpo: ele a criou para isso.
            $sure = [0, 300];
            $id = $names[0];
            foreach (self::KNOWN as $name => [$others, , $range]) {
                if (array_intersect($names, $same = [self::key($name), ...$others])) {
                    [$names, $sure, $id] = [$same, $range, self::key($name)];
                    break;
                }
            }
            if ($key !== '' && in_array($key, $names, true)) {
                return ['key' => $id, 'name' => $measure['name'], 'how' => $measure['how'], 'sure' => $sure];
            }
        }
        return null;
    }

    /** "Contorno do busto (cm)" e "BUSTO" são a mesma medida. */
    private static function key(string $text): string
    {
        $text = mb_strtolower((string)preg_replace('/\(.*?\)|\bem cm\b|\bcm\b/iu', ' ', $text));
        $text = strtr($text, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
        $text = trim((string)preg_replace('/[^a-z0-9]+/', ' ', $text));
        return (string)preg_replace('/^(contorno|circunferencia|volta|medida) d[aeo] /', '', $text);
    }

    /** "90 cm", "88 a 92", "86,5-90" ou "1,60 m". @return ?array{0:float,1:float} em centímetros */
    private static function number(string $cell): ?array
    {
        $number = '(\d{1,3}(?:[.,]\d{1,2})?)';
        if (!preg_match("~^\s*{$number}\s*(cm|mm|m)?\s*(?:(?:-|–|a|até|/)\s*{$number}\s*(cm|mm|m)?)?\s*$~iu", $cell, $found)) {
            return null;
        }
        $unit = mb_strtolower(($found[4] ?? '') ?: ($found[2] ?? ''));
        $scale = ['mm' => 0.1, 'm' => 100][$unit] ?? 1;
        $value = static fn(string $text): float => round((float)str_replace(',', '.', $text) * $scale, 2);
        $min = $value($found[1]);
        $max = isset($found[3]) && $found[3] !== '' ? $value($found[3]) : $min;
        return $min > 0 && $max >= $min ? [$min, $max] : null;
    }
}
