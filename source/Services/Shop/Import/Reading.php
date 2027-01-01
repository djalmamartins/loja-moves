<?php

declare(strict_types=1);

namespace Source\Services\Shop\Import;

use Source\Services\Shop\Money;
use Source\Support\SafeHtml;

/**
 * Transforma as linhas da planilha em produtos ou contatos, com o que impede ("erro") e o que só merece atenção ("aviso") em cada linha.
 *
 * Não consulta nem grava nada na loja.
 */
final class Reading
{
    private const MAX_VARIANTS = 250;
    private const MAX_PHOTOS = 30;
    private const YES = ['sim', 's', 'yes', 'y', 'true', '1', 'active', 'ativo', 'visible', 'visivel'];
    private const NO = ['nao', 'n', 'no', 'false', '0', 'draft', 'archived', 'rascunho', 'inativo', 'unlisted'];

    /** @var array<string,list<array<int,string>>> campo => colunas */
    private array $columns = [];
    private array $problems = [];
    private string $weightUnit;
    private string $sizeUnit = 'cm';
    /** A planilha diz em cada linha se é produto ou variação. */
    private bool $typed;

    /**
     * @param list<string> $header
     * @param array<int,string> $map
     * @param string $weightUnit kg, g, lbs ou oz; vazio usa o do cabeçalho
     */
    public function __construct(private readonly string $platform, private readonly array $header, array $map, string $weightUnit = '')
    {
        foreach ($map as $column => $field) {
            $this->columns[$field][] = (int)$column;
        }
        $this->typed = isset($this->columns['type'], $this->columns['parent']);
        $this->weightUnit = $weightUnit ?: self::weightUnit($platform, $header, $map);
        if (isset($this->columns['length'][0]) && ($unit = Formats::unit($header[$this->columns['length'][0]] ?? ''))) {
            $this->sizeUnit = $unit;
        }
    }

    public static function weightUnit(string $platform, array $header, array $map): string
    {
        $column = array_search('weight', $map, true);
        return ($column === false ? '' : Formats::unit($header[$column] ?? '')) ?: (in_array($platform, ['tray', 'shopify'], true) ? 'g' : 'kg');
    }

    /**
     * @param iterable<int,list<string>> $rows
     * @return \Generator<array{line:int,ref:string,name:string,data:array,problems:list<array{0:string,1:int,2:string}>}>
     */
    public function products(iterable $rows): \Generator
    {
        $skus = [];
        foreach ($this->groups($rows) as $ref => $lines) {
            $this->problems = [];
            $product = $this->product((string)$ref, $lines, $skus);
            yield ['line' => $lines[0]['line'], 'ref' => mb_substr((string)$ref, 0, 190), 'name' => $product['name'] ?: 'Sem nome', 'data' => $product, 'problems' => $this->problems];
        }
    }

    /** Junta as linhas do mesmo produto: pelo tipo e pelo pai, ou pelo identificador repetido. @return array<string,list<array>> */
    private function groups(iterable $rows): array
    {
        $groups = [];
        $owners = []; // SKU ou ID do pai => grupo
        $last = null;
        $orphans = [];
        $varies = (bool)array_intersect(['option', 'option1_value', 'option2_value', 'option3_value'], array_keys($this->columns));
        foreach ($rows as $line => $cells) {
            $row = ['line' => $line, 'cells' => $cells, 'role' => ''];
            $group = $this->text($row, 'group');
            $sku = mb_strtoupper($this->text($row, 'sku'));
            if ($this->typed) {
                $types = array_map(trim(...), explode(',', str_replace('_', '-', mb_strtolower($this->text($row, 'type')))));
                $row['role'] = match (true) {
                    (bool)array_intersect($types, ['variation', 'variacao', 'variação']) => 'variant',
                    (bool)array_intersect($types, ['variable', 'com-variacao', 'variavel', 'variável']) => 'parent',
                    (bool)array_intersect($types, ['grouped', 'external', 'agrupado', 'externo']) => 'other',
                    default => '',
                };
                if ($row['role'] === 'variant') {
                    $parent = mb_strtoupper(preg_replace('/^id:/i', '#', $this->text($row, 'parent')));
                    isset($owners[$parent]) ? $groups[$owners[$parent]][] = $row : $orphans[] = [$parent, $row];
                    continue;
                }
            }
            if ($group === '' && !$this->typed && $last !== null && $this->text($row, 'name') === '' && ($varies || $sku . $this->text($row, 'price') === '')) {
                $key = $last; // continuação sem repetir o identificador
            } else {
                $key = $group !== '' ? $group : ($sku !== '' ? $sku : "linha-{$line}");
            }
            // Dois produtos com o mesmo SKU por engano não viram um só.
            if ($group === '' && $key === $sku && isset($groups[$key]) && !in_array($name = $this->text($row, 'name'), ['', $this->text($groups[$key][0], 'name')], true)) {
                $key = "linha-{$line}";
            }
            $last = $key;
            $groups[$key][] = $row;
            if ($this->typed) {
                $sku === '' || $owners[$sku] = $key;
                $group === '' || $owners["#{$group}"] = $key;
            }
        }
        // A variação pode vir antes do pai. Sem pai nenhum, vira um produto com erro, para a pessoa ver a linha.
        foreach ($orphans as [$parent, $row]) {
            isset($owners[$parent]) ? $groups[$owners[$parent]][] = $row : $groups["pai {$parent}"][] = ['role' => 'orphan'] + $row;
        }
        return $groups;
    }

    private function product(string $ref, array $lines, array &$skus): array
    {
        $first = $lines[0];
        $line = $first['line'];
        $name = $this->text($first, 'name');
        if ($first['role'] === 'orphan') {
            $this->error($line, 'A variação aponta para um produto pai que não está na planilha.');
        } elseif ($first['role'] === 'other') {
            $this->error($line, 'Produto agrupado ou vendido em outro site não entra.');
        } elseif (mb_strlen($name) < 3) {
            $this->error($line, 'Falta o nome do produto.');
        }
        if (mb_strlen($name) > 180) {
            $this->warn($line, 'O nome passa de 180 letras e foi cortado.');
        }
        $ncm = preg_replace('/\D/', '', $this->text($first, 'ncm'));
        if ($ncm !== '' && strlen($ncm) !== 8) {
            $this->warn($line, 'O NCM não tem 8 números e ficou de fora.');
            $ncm = '';
        }
        $visible = true;
        foreach ($this->all($first, 'published') as $value) {
            $visible = $visible && self::yes($value, true);
        }
        $product = [
            'name' => mb_substr(trim(html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5)), 0, 180), 'subtitle' => mb_substr(trim(html_entity_decode(strip_tags($this->text($first, 'subtitle')), ENT_QUOTES | ENT_HTML5)), 0, 255),
            'description' => $this->description($first), 'brand' => mb_substr(strip_tags($this->text($first, 'brand')), 0, 120), 'ncm' => $ncm, 'visible' => $visible, 'featured' => self::yes($this->text($first, 'featured'), false),
            'categories' => $this->categories($first), 'old_url' => mb_substr($this->text($first, 'old_url'), 0, 500),
        ];
        $variants = $this->variantLines($lines);
        if (count($variants) > self::MAX_VARIANTS) {
            $this->error($line, 'O produto tem mais de ' . self::MAX_VARIANTS . ' variações.');
            $variants = array_slice($variants, 0, 1);
        }
        $names = $seen = [];
        $product['variants'] = [];
        foreach ($variants as $row) {
            [$variant, $names] = $this->variant($row, $first, $names, $first['role'] === 'parent');
            $key = json_encode($variant['options'], JSON_UNESCAPED_UNICODE);
            if (isset($seen[$key])) {
                $this->error($row['line'], $variant['options'] ? 'Variação repetida: ' . implode(' / ', $variant['options']) . '.' : 'Há mais de uma linha deste produto sem dizer a variação.');
            }
            $seen[$key] = true;
            if ($variant['sku'] !== '') {
                $asked = $variant['sku'];
                for ($n = 2; isset($skus[$variant['sku']]); $n++) {
                    $variant['sku'] = mb_substr($asked, 0, 70) . "-{$n}";
                }
                $skus[$variant['sku']] = true;
                if ($asked !== $variant['sku']) {
                    $this->warn($row['line'], "O SKU {$asked} está repetido. Aqui ele vira {$variant['sku']}.");
                }
            }
            $product['variants'][] = $variant;
        }
        if (!$product['variants'] && !$this->blocked()) {
            $this->error($line, 'O produto tem variações, mas nenhuma está na planilha.');
        }
        $product['photos'] = $this->photos($lines, $product['variants']);
        return $product;
    }

    /** Linhas que são mesmo uma variação: fora o pai e as que só trazem mais uma foto. */
    private function variantLines(array $lines): array
    {
        if (count($lines) === 1) {
            return $lines[0]['role'] === 'parent' ? [] : $lines;
        }
        $valued = array_map(fn(array $row): bool => $this->options($row, [])[0] !== [], $lines);
        $kept = [];
        foreach ($lines as $i => $row) {
            $empty = !$valued[$i] && $this->text($row, 'price') === '' && $this->text($row, 'sku') === '';
            $parent = $i === 0 && !$valued[0] && in_array(true, $valued, true);
            if ($row['role'] !== 'parent' && !$empty && !$parent) {
                $kept[] = $row;
            }
        }
        return $kept;
    }

    /** @return array{0:array,1:array<int,string>} a variação e os nomes de opção, que algumas planilhas só escrevem na primeira linha */
    private function variant(array $row, array $first, array $names, bool $child): array
    {
        $line = $row['line'];
        [$options, $names] = $this->options($row, $names ?: $this->options($first, [])[1]);
        if ($this->typed && $first['role'] === '') {
            $options = []; // no produto simples, atributo é ficha, não escolha de compra
        } elseif ($child && !$options) {
            $this->warn($line, 'A variação não diz o que muda, como cor ou tamanho.');
        }
        foreach ($options as $name => $value) {
            if (mb_strlen($value) > 60) {
                $this->warn($line, "O valor de {$name} passa de 60 letras e foi cortado.");
                $options[$name] = mb_substr($value, 0, 60);
            }
        }
        $sku = mb_strtoupper(strip_tags($this->text($row, 'sku')));
        if (mb_strlen($sku) > 80) {
            $this->error($line, 'O SKU passa de 80 letras.');
        }
        [$price, $compare] = $this->prices($row);
        // Peso e medidas vazios na variação valem os do produto.
        $measure = fn(string $field): string => $this->text($row, $field) !== '' ? $this->text($row, $field) : $this->text($first, $field);
        $grams = (int)round((self::number($measure('weight'), true) ?? 0) * ['kg' => 1000, 'g' => 1, 'lbs' => 453.592, 'oz' => 28.3495][$this->weightUnit]);
        if ($grams < 1) {
            $this->warn($line, 'Sem peso: entra com 300 g, e o frete pode sair errado.');
        } elseif ($grams > 100000) {
            $this->warn($line, 'O peso passa de 100 kg. Confira a unidade do peso.');
        }
        $unit = strtolower($measure('dimension_unit')) ?: $this->sizeUnit;
        $side = static fn(string $typed, float $default): float => min(9999, max(1, round((self::number($typed, true) ?: 0) * (['cm' => 1, 'mm' => .1, 'm' => 100, 'in' => 2.54, 'yd' => 91.44][$unit] ?? 1), 1) ?: $default));
        return [[
            'line' => $line, 'sku' => $sku, 'gtin' => $this->gtin($row), 'options' => $options, 'price' => $price, 'compare_at' => $compare, 'cost' => max(0, $this->money($row, 'cost') ?? 0),
            'stock' => $this->stock($row), 'weight_g' => $grams < 1 ? 300 : min($grams, 4000000), 'length_cm' => $side($measure('length'), 25), 'width_cm' => $side($measure('width'), 20), 'height_cm' => $side($measure('height'), 4),
            'photo' => $this->address($this->text($row, 'variant_image') ?: ($row['role'] === 'variant' ? self::urls($this->text($row, 'images'))[0] ?? '' : '')),
        ], $names];
    }

    /** @return array{0:array<string,string>,1:array<int|string,string>} */
    private function options(array $row, array $names): array
    {
        $options = [];
        foreach ([1, 2, 3] as $n) {
            $name = $this->text($row, "option{$n}_name") ?: ($names[$n] ?? '');
            $value = strip_tags($this->text($row, "option{$n}_value"));
            if ($name !== '') {
                $names[$n] = $name;
            }
            // A Shopify escreve "Title / Default Title" no produto sem variação.
            if ($value !== '' && !(strcasecmp($name, 'Title') === 0 && strcasecmp($value, 'Default Title') === 0)) {
                $options[self::optionName($name ?: "Opção {$n}")] = $value;
            }
        }
        foreach ($this->columns['option'] ?? [] as $column) {
            if (($value = strip_tags($row['cells'][$column] ?? '')) !== '') {
                $options[self::optionName($this->header[$column])] = $value;
            }
        }
        return [$options, $names];
    }

    /** Nome como a loja usa: "Color" e "grade-produto-com-uma-cor" são Cor. Sinais que o cadastro não aceita saem. */
    public static function optionName(string $name): string
    {
        $slug = str_slug(preg_replace('/^grade[-_ ]/i', '', $name));
        return match (true) {
            (bool)preg_match('/^(cor|cores|color|colour|colors|produto-com-uma-cor|produto-com-duas-cores)$/', $slug) => 'Cor',
            (bool)preg_match('/^(tamanho|tamanhos|size|sizes|tam|tamanho-de-.+|tamanho-juvenil-infantil)$/', $slug) => 'Tamanho',
            default => mb_convert_case(mb_substr(trim(preg_replace('/[\[\]"\'\\\\.$<>]+|[-_\s]+/', ' ', preg_replace('/^grade[-_ ]/i', '', $name))), 0, 40), MB_CASE_TITLE_SIMPLE) ?: 'Opção',
        };
    }

    /** @return array{0:int,1:?int} preço de venda e preço riscado, em centavos */
    private function prices(array $row): array
    {
        $line = $row['line'];
        $price = $this->money($row, 'price');
        $sale = $this->money($row, 'sale_price');
        $compare = $this->money($row, 'compare_at');
        if (!$price || $price < 0) {
            $this->error($line, $this->text($row, 'price') === '' ? 'Falta o preço.' : 'O preço não é um valor maior que zero.');
            return [0, null];
        }
        if ($price > 99999999999) {
            $this->error($line, 'O preço é alto demais. Confira o valor.');
            return [0, null];
        }
        if ($sale && $sale > 0) {
            $from = self::date($this->text($row, 'sale_from'));
            $to = self::date($this->text($row, 'sale_to'));
            if ($sale >= $price) {
                $this->warn($line, 'O preço promocional não é menor que o preço, então ficou só o preço.');
            } elseif (($to && $to < date('Y-m-d')) || ($from && $from > date('Y-m-d'))) {
                $this->warn($line, 'A promoção está fora da data e não entrou.');
            } else {
                if ($to) {
                    $this->warn($line, 'A promoção entra sem data para acabar. Use Ofertas para marcar o fim.');
                }
                return [$sale, $price];
            }
        }
        return [$price, $compare && $compare > $price ? $compare : null];
    }

    /** Nulo quando a loja antiga não controlava o estoque deste item. */
    private function stock(array $row): ?int
    {
        $typed = $this->text($row, 'stock');
        $managed = $this->text($row, 'stock_managed');
        $unmanaged = isset($this->columns['stock_managed']) && ($managed === '' || !self::yes($managed, true));
        if ($unmanaged || in_array($typed, ['-', '∞'], true) || ($typed === '' && self::yes($this->text($row, 'in_stock'), !isset($this->columns['in_stock'])))) {
            return null;
        }
        $number = self::number($typed, true);
        if ($number === null && $typed !== '') {
            $this->warn($row['line'], 'O estoque não é um número e entra zerado.');
        } elseif ($number < 0) {
            $this->warn($row['line'], 'O estoque está negativo e entra zerado.');
        }
        return (int)min(1000000, max(0, floor($number ?? 0)));
    }

    private function gtin(array $row): string
    {
        $typed = ltrim($this->text($row, 'gtin'), "'");
        if ($typed === '') {
            return '';
        }
        if (preg_match('/^\d([.,]\d+)?E\+?\d+$/i', $typed)) {
            $this->warn($row['line'], 'O Excel estragou o código de barras (' . $typed . '), e ele ficou de fora.');
            return '';
        }
        $digits = preg_replace('/\D/', '', explode(',', $typed)[0]);
        if (!in_array(strlen($digits), [8, 12, 13, 14], true)) {
            $this->warn($row['line'], 'O código de barras não tem 8, 12, 13 nem 14 números e ficou de fora.');
            return '';
        }
        return $digits;
    }

    private function description(array $row): string
    {
        $html = $this->text($row, 'description');
        if ($html === '') {
            return '';
        }
        if (preg_match('/<(img|iframe|video|embed|object)\b/i', $html)) {
            $this->warn($row['line'], 'A descrição tinha imagem ou vídeo, que não vem junto. O texto entra.');
        }
        $html = preg_replace(['~<(script|style|title|noscript)\b[^>]*>.*?</\1\s*>~is', '~<(/?)h1\b[^>]*>~i'], ['', '<$1h2>'], $html) ?? '';
        if (!preg_match('/<[a-z]/i', $html)) {
            $html = '<p>' . preg_replace(['/\R{2,}/', '/\R|\\\\n/'], ['</p><p>', '<br>'], trim($html)) . '</p>';
        }
        // Na WooCommerce a quebra de linha vem escrita e a descrição pode ter códigos de montagem, como [gallery].
        return SafeHtml::clean($this->platform === 'woocommerce' ? preg_replace(['~\[/?[a-z_]+(\s[^\]\n]*)?\]~i', '/\\\\n/'], ['', ' '], $html) : $html);
    }

    /** @return list<list<string>> caminhos, do nível de cima para o de baixo */
    private function categories(array $row): array
    {
        $paths = [];
        $levels = [];
        foreach ([1, 2, 3, 4, 5] as $n) {
            $levels[] = $this->text($row, "category{$n}");
        }
        $paths[] = $levels;
        $cell = $this->text($row, 'categories');
        if ($cell !== '') {
            if (Formats::categoryTree($this->platform)) {
                // A barra invertida protege uma vírgula ou um ">" que faz parte do nome.
                $pieces = preg_split('/(?<!\\\\),/', $cell);
                array_push($paths, ...array_map(static fn(string $path): array => array_map(static fn(string $name): string => preg_replace('/\\\\([,>])/', '$1', $name), preg_split('/(?<!\\\\)>/', $path)), $pieces));
            } else {
                $paths[] = [$cell];
            }
        }
        $clean = [];
        foreach ($paths as $path) {
            $path = array_values(array_filter(array_map(static fn(string $name): string => mb_substr(trim(html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5)), 0, 120), $path), static fn(string $name): bool => $name !== '' && !in_array(str_slug($name), ['uncategorized', 'sem-categoria'], true)));
            if ($path) {
                $clean[implode('>', $path)] = $path;
            }
        }
        return array_slice(array_values($clean), 0, 20);
    }

    /** @return list<array{url:string,option:?string}> */
    private function photos(array $lines, array $variants): array
    {
        $photos = [];
        foreach ($lines as $row) {
            foreach ($row['role'] === 'variant' ? [] : $this->all($row, 'images') as $cell) {
                foreach (self::urls($cell) as $url) {
                    if (($url = $this->address($url, $row['line'])) !== '') {
                        $photos[$url] ??= $row['line'];
                    }
                }
            }
        }
        // A foto de uma variação fica ligada à primeira opção dela quando não serve a outro valor.
        $values = [];
        foreach ($variants as $variant) {
            if ($variant['photo'] !== '') {
                $photos[$variant['photo']] ??= $variant['line'];
                $options = $variant['options'];
                $values[$variant['photo']][$options['Cor'] ?? reset($options) ?: ''] = true;
            }
        }
        $list = [];
        foreach (array_keys($photos) as $url) {
            $value = count($values[$url] ?? []) === 1 ? (string)array_key_first($values[$url]) : '';
            $list[] = ['url' => $url, 'option' => $value !== '' ? $value : null];
        }
        if (count($list) > self::MAX_PHOTOS) {
            $this->warn($lines[0]['line'], 'São ' . count($list) . ' fotos. Entram as ' . self::MAX_PHOTOS . ' primeiras.');
        }
        return array_slice($list, 0, self::MAX_PHOTOS);
    }

    /** Um endereço pode ter vírgula: só separa quando o próximo pedaço começa outro endereço. @return list<string> */
    private static function urls(string $cell): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('~[\s,;|]+(?=(?:https?:)?//)|\R~i', $cell)), static fn(string $url): bool => $url !== ''));
    }

    private function address(string $url, int $line = 0): string
    {
        $url = rtrim(str_starts_with($url, '//') ? "https:{$url}" : $url, ',; ');
        if ($url === '') {
            return '';
        }
        $url = preg_replace_callback('/[^\x21-\x7E]+/', static fn(array $found): string => rawurlencode($found[0]), $url);
        if (!preg_match('~^https?://[^/]+/~i', $url) || strlen($url) > 1000 || !filter_var($url, FILTER_VALIDATE_URL)) {
            $line && $this->warn($line, 'Uma foto não tem endereço completo na internet e não vem.');
            return '';
        }
        return $url;
    }

    /**
     * Só quem aceitou receber ofertas, com a resposta escrita na planilha.
     *
     * @param iterable<int,list<string>> $rows
     * @return \Generator<array{line:int,ref:string,name:string,data:array,problems:list<array{0:string,1:int,2:string}>}>
     */
    public function contacts(iterable $rows): \Generator
    {
        $seen = [];
        foreach ($rows as $line => $cells) {
            $this->problems = [];
            $row = ['line' => $line, 'cells' => $cells, 'role' => ''];
            $email = mb_strtolower($this->text($row, 'email'));
            $name = $this->text($row, 'full_name') ?: trim($this->text($row, 'first_name') . ' ' . $this->text($row, 'last_name'));
            if (!is_email($email) || strlen($email) > 190) {
                $this->error($line, 'O e-mail está vazio ou não é válido.');
            } elseif (isset($seen[$email])) {
                $this->error($line, 'O e-mail está repetido na planilha.');
            } elseif (!self::yes($this->text($row, 'accepts'), false)) {
                $this->error($line, 'A planilha não diz que a pessoa aceitou receber ofertas.');
            }
            $seen[$email] = true;
            yield ['line' => $line, 'ref' => hash('sha256', $email), 'name' => $this->blocked() ? "Linha {$line}" : mb_substr($email, 0, 190), 'data' => $this->blocked() ? [] : ['email' => $email, 'name' => mb_substr(strip_tags($name), 0, 120)], 'problems' => $this->problems];
        }
    }

    // Leitura de células

    private function text(array $row, string $field): string
    {
        foreach ($this->columns[$field] ?? [] as $column) {
            if (($value = $row['cells'][$column] ?? '') !== '') {
                return $value;
            }
        }
        return '';
    }

    /** @return list<string> */
    private function all(array $row, string $field): array
    {
        return array_values(array_filter(array_map(static fn(int $column): string => $row['cells'][$column] ?? '', $this->columns[$field] ?? []), static fn(string $value): bool => $value !== ''));
    }

    private static function yes(string $value, bool $blank): bool
    {
        $value = $value === '-1' ? 'nao' : str_slug($value); // na WooCommerce, -1 é rascunho
        return $value === '' ? $blank : (in_array($value, self::YES, true) || (!in_array($value, self::NO, true) && $blank));
    }

    private function money(array $row, string $field): ?int
    {
        $typed = $this->text($row, $field);
        $number = self::number($typed, Formats::dotDecimal($this->platform));
        return $number === null ? null : (abs($number) > 1e12 ? PHP_INT_MAX : Money::cents((string)$number));
    }

    /** "1.299,90", "1,299.90", "129.9" e "R$ 129,90". Com $dot, um ponto sozinho é sempre decimal. */
    public static function number(string $typed, bool $dot): ?float
    {
        $typed = trim(preg_replace('/^(R\$|BRL|US\$|\$)|(kg|g|cm|un)$/iu', '', trim($typed)));
        $typed = str_replace([' ', "\u{202F}"], '', $typed);
        if (!preg_match('/^-?[\d.,]*\d[\d.,]*$/', $typed)) {
            return null;
        }
        $comma = strrpos($typed, ',');
        $point = strrpos($typed, '.');
        if ($comma !== false && $point !== false) {
            $typed = $comma > $point ? str_replace(['.', ','], ['', '.'], $typed) : str_replace(',', '', $typed);
        } elseif ($comma !== false) {
            $typed = substr_count($typed, ',') > 1 ? str_replace(',', '', $typed) : str_replace(',', '.', $typed);
        } elseif (substr_count($typed, '.') > 1 || (!$dot && preg_match('/^-?[1-9]\d{0,2}\.\d{3}$/', $typed))) {
            $typed = str_replace('.', '', $typed);
        }
        return is_numeric($typed) ? (float)$typed : null;
    }

    private static function date(string $typed): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $typed, $d)) {
            [$year, $month, $day] = [$d[1], $d[2], $d[3]];
        } elseif (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})~', $typed, $d)) {
            [$year, $month, $day] = [$d[3], $d[2], $d[1]];
        } elseif (preg_match('/^(\d{5})(,\d+)?$/', $typed, $d)) { // data guardada como número pelo Excel
            return gmdate('Y-m-d', ((int)$d[1] - 25569) * 86400);
        } else {
            return null;
        }
        return checkdate((int)$month, (int)$day, (int)$year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    private function error(int $line, string $text): void
    {
        $this->problems[] = ['erro', $line, $text];
    }

    private function warn(int $line, string $text): void
    {
        $this->problems[] = ['aviso', $line, $text];
    }

    private function blocked(): bool
    {
        return in_array('erro', array_column($this->problems, 0), true);
    }
}
