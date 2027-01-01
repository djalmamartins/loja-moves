<?php

declare(strict_types=1);

namespace Source\Services\Shop\Paper;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\ItemCode;
use Source\Services\Shop\Money;
use Source\Services\Shop\ShopException;

/** Etiquetas de produto com código de barras, em folha A4 ou em rolo de impressora térmica. */
final class ProductLabels
{
    /** Medidas em mm. "at" é o canto da primeira etiqueta e "step", a distância entre o começo de uma e o da seguinte. */
    public const FORMATS = [
        'a4-65' => ['name' => 'Pimaco A4251, 65 de 38,1 × 21,2 mm', 'page' => [210, 297], 'label' => [38.1, 21.2], 'grid' => [5, 13], 'at' => [4.75, 10.7], 'step' => [40.6, 21.2], 'type' => 6.0],
        'a4-33' => ['name' => 'Pimaco A4256, 33 de 63,5 × 25,4 mm', 'page' => [210, 297], 'label' => [63.5, 25.4], 'grid' => [3, 11], 'at' => [7.25, 8.8], 'step' => [66.0, 25.4], 'type' => 7.0],
        'a4-21' => ['name' => 'Pimaco A4260, 21 de 63,5 × 38,1 mm', 'page' => [210, 297], 'label' => [63.5, 38.1], 'grid' => [3, 7], 'at' => [7.25, 15.15], 'step' => [66.0, 38.1], 'type' => 8.5],
        'a4-14' => ['name' => 'Pimaco A4263, 14 de 99 × 38,1 mm', 'page' => [210, 297], 'label' => [99.0, 38.1], 'grid' => [2, 7], 'at' => [4.7, 15.15], 'step' => [101.6, 38.1], 'type' => 9.0],
        'rolo-33x22' => ['name' => 'Rolo de 3 colunas de 33 × 22 mm', 'page' => [105, 22], 'label' => [33.0, 22.0], 'grid' => [3, 1], 'at' => [1.0, 0.0], 'step' => [35.0, 22.0], 'type' => 6.0, 'thermal' => true],
        'rolo-40x25' => ['name' => 'Rolo de 40 × 25 mm', 'page' => [40, 25], 'label' => [40.0, 25.0], 'grid' => [1, 1], 'at' => [0.0, 0.0], 'step' => [40.0, 25.0], 'type' => 6.5, 'thermal' => true],
        'rolo-50x30' => ['name' => 'Rolo de 50 × 30 mm', 'page' => [50, 30], 'label' => [50.0, 30.0], 'grid' => [1, 1], 'at' => [0.0, 0.0], 'step' => [50.0, 30.0], 'type' => 7.5, 'thermal' => true],
        'rolo-60x40' => ['name' => 'Rolo de 60 × 40 mm', 'page' => [60, 40], 'label' => [60.0, 40.0], 'grid' => [1, 1], 'at' => [0.0, 0.0], 'step' => [60.0, 40.0], 'type' => 9.0, 'thermal' => true],
    ];

    /** Largura da barra mais fina. A térmica comum tem 8 pontos por mm: só múltiplos de 0,125 saem sem borrar. */
    private const MODULES = [0.33, 0.3, 0.264, 0.25];
    private const MODULES_THERMAL = [0.375, 0.25];

    public const LIMIT = 3000;

    /**
     * "12x3,15x1" vira variação => quantidade.
     *
     * @return array<int,int>
     */
    public static function parse(string $list): array
    {
        $quantities = [];
        foreach (explode(',', $list) as $part) {
            if (preg_match('/^(\d{1,9})x(\d{1,4})$/', trim($part), $found) && (int)$found[2] > 0) {
                $quantities[(int)$found[1]] = ($quantities[(int)$found[1]] ?? 0) + (int)$found[2];
            }
        }
        return $quantities;
    }

    /** @return list<object> */
    public static function variants(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $ids = implode(',', array_map('intval', $ids));
        $rows = Db::all("SELECT v.id, v.product_id, v.sku, v.gtin, v.options_json, v.price, v.stock, p.name FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.id IN ({$ids}) ORDER BY FIELD(v.id,{$ids})");
        foreach ($rows as $row) {
            $row->options = Catalog::optionsLabel((string)$row->options_json);
        }
        return $rows;
    }

    /**
     * @param array<int,int> $quantities variação => quantidade
     * @param array{price?:bool,skip?:int,right?:float,down?:float,outline?:bool} $options skip pula etiquetas já usadas; right e down corrigem a posição, em mm
     */
    public static function pdf(array $quantities, string $format, array $options = []): Pdf
    {
        $shape = self::FORMATS[$format] ?? throw new ShopException('Escolha o tamanho da etiqueta.');
        $total = array_sum($quantities);
        if (!$total) {
            throw new ShopException('Inclua pelo menos um produto.');
        }
        if ($total > self::LIMIT) {
            throw new ShopException('São até ' . number_format(self::LIMIT, 0, ',', '.') . ' etiquetas por vez.');
        }
        $variants = self::variants(array_keys($quantities));
        if (!$variants) {
            throw new ShopException('Os produtos escolhidos não existem mais.');
        }
        $pdf = new Pdf($shape['page'], 'Etiquetas de produto');
        [$columns, $rows] = $shape['grid'];
        $slot = max(0, min($columns * $rows - 1, (int)($options['skip'] ?? 0)));
        $fresh = true;
        foreach ($variants as $variant) {
            for ($n = 0; $n < $quantities[(int)$variant->id]; $n++) {
                if ($fresh || $slot === $columns * $rows) {
                    $pdf->page();
                    $slot = $fresh ? $slot : 0;
                    $fresh = false;
                }
                $x = $shape['at'][0] + $slot % $columns * $shape['step'][0] + (float)($options['right'] ?? 0);
                $y = $shape['at'][1] + intdiv($slot, $columns) * $shape['step'][1] + (float)($options['down'] ?? 0);
                if (!empty($options['outline'])) {
                    $pdf->SetDrawColor(150);
                    $pdf->Rect($x, $y, ...$shape['label']);
                }
                self::draw($pdf, $variant, $x, $y, $shape, !empty($options['price']));
                $slot++;
            }
        }
        return $pdf;
    }

    /** O código impresso na etiqueta: o do fabricante, se for válido; senão o SKU; senão o número interno curto. @return array{0:string,1:string,2:int} barras, texto e margem */
    public static function code(object $variant, float $width, bool $thermal): array
    {
        $smallest = $thermal ? min(self::MODULES_THERMAL) : min(self::MODULES);
        $gtin = (string)$variant->gtin;
        if (ItemCode::validGtin($gtin)) {
            $drawn = match (strlen($gtin)) {
                8 => [Barcode::ean8($gtin), $gtin, Barcode::QUIET_EAN],
                14 => [Barcode::code128($gtin), $gtin, Barcode::QUIET_128],
                default => [Barcode::ean13($gtin), $gtin, Barcode::QUIET_EAN],
            };
            if ((strlen($drawn[0]) + 2 * $drawn[2]) * $smallest <= $width) {
                return $drawn;
            }
        }
        if (Barcode::encodable((string)$variant->sku)) {
            $bits = Barcode::code128((string)$variant->sku);
            if ((strlen($bits) + 2 * Barcode::QUIET_128) * $smallest <= $width) {
                return [$bits, (string)$variant->sku, Barcode::QUIET_128];
            }
        }
        $internal = ItemCode::internal((int)$variant->id);
        return [Barcode::code128($internal), $internal, Barcode::QUIET_128];
    }

    /** As faixas têm altura fixa, para nome curto e nome comprido ficarem com as barras na mesma linha. */
    private static function draw(Pdf $pdf, object $variant, float $x, float $y, array $shape, bool $price): void
    {
        [$width, $height] = $shape['label'];
        $pad = $height < 24 ? 1.5 : 2.0;
        $type = $shape['type'];
        $thermal = !empty($shape['thermal']);
        $inner = $width - 2 * $pad;
        $left = $x + $pad;
        $top = $y + $pad;
        $pdf->gray(0);

        $pdf->font($type, true);
        $pdf->block($left, $top, $inner, (string)$variant->name, 2);
        $top += 2 * $pdf->row();

        $priceWidth = 0.0;
        if ($price) {
            $text = Money::format(Money::cents($variant->price));
            $pdf->font($type + 1, true);
            $priceWidth = $pdf->GetStringWidth(Pdf::clean($text)) + 1;
            $pdf->put($left + $inner - $priceWidth, $top, $priceWidth, $text, 'R');
        }
        $pdf->font($type + 1);
        $line = $pdf->row();
        $pdf->font($type);
        $pdf->put($left, $top + ($line - $pdf->row()) / 2, $inner - $priceWidth, (string)$variant->options);
        $top += $line;
        $pdf->font($type - 0.5);
        $pdf->put($left, $top, $inner, 'SKU ' . $variant->sku);
        $top += $pdf->row() + 0.5;

        // O espaço em branco que o leitor pede pode usar a margem da etiqueta.
        [$bits, $text, $quiet] = self::code($variant, $width - 1, $thermal);
        $pdf->font($type);
        $bottom = $y + $height - $pad - $pdf->row();
        $pdf->bars($bits, $x + 0.5, $top, $width - 1, $bottom - 0.4 - $top, $thermal ? self::MODULES_THERMAL : self::MODULES, $quiet);
        $pdf->put($left, $bottom, $inner, $text, 'C');
    }
}
