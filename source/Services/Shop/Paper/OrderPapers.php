<?php

declare(strict_types=1);

namespace Source\Services\Shop\Paper;

use Source\Services\Shop\Channels;
use Source\Services\Shop\Dispatch;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Shipments;

/** Papéis de trabalho em folha A4: lista de separação e romaneio. */
final class OrderPapers
{
    private const LEFT = 15.0;
    private const WIDTH = 180.0;
    private const BOTTOM = 280.0;

    private function __construct(private readonly Pdf $pdf, private readonly string $title, private readonly string $detail, private float $y = 0.0)
    {
        $pdf->numbered();
    }

    /**
     * Com mais de um pedido, começa pelo total de cada peça a buscar no estoque; depois vem pedido por pedido.
     *
     * @param list<object> $orders
     */
    public static function pickList(array $orders, string $author): Pdf
    {
        $paper = new self(new Pdf([210, 297], 'Lista de separação'), 'Lista de separação', count($orders) . (count($orders) === 1 ? ' pedido' : ' pedidos') . " · impressa por {$author}");
        $paper->open();
        $items = [];
        foreach ($orders as $order) {
            $items[(int)$order->id] = Dispatch::items((int)$order->id);
        }
        if (count($orders) > 1) {
            $paper->totals($orders, $items);
        }
        foreach ($orders as $order) {
            $paper->order($order, $items[(int)$order->id]);
        }
        return $paper->pdf;
    }

    /** Uma folha por forma de entrega, porque quem recebe assina a sua. @param list<object> $orders */
    public static function manifest(array $orders, string $author): Pdf
    {
        $paper = new self(new Pdf([210, 297], 'Romaneio de saída'), 'Romaneio de saída', "Emitido por {$author}");
        $groups = [];
        foreach ($orders as $order) {
            $groups[(string)($order->shipping_label ?: 'Entrega não informada')][] = $order;
        }
        foreach ($groups as $carrier => $list) {
            $paper->open($carrier);
            $paper->carried($list);
            $paper->signatures();
        }
        return $paper->pdf;
    }

    private function open(string $subtitle = ''): void
    {
        $pdf = $this->pdf;
        $pdf->page();
        $pdf->gray(0)->font(16, true);
        $pdf->put(self::LEFT, 14, 120, $this->title);
        $pdf->font(9);
        $pdf->put(self::LEFT + 110, 14, 70, CONF_SITE_NAME, 'R');
        $pdf->put(self::LEFT + 110, 18.5, 70, date('d/m/Y H:i'), 'R');
        $pdf->gray(90);
        $pdf->put(self::LEFT, 22, 110, $this->detail);
        $pdf->gray(0);
        $this->y = 28;
        $pdf->SetDrawColor(120);
        $pdf->Line(self::LEFT, $this->y, self::LEFT + self::WIDTH, $this->y);
        $this->y += 4;
        if ($subtitle !== '') {
            $pdf->font(12, true);
            $this->y = $pdf->block(self::LEFT, $this->y, self::WIDTH, $subtitle) + 3;
        }
    }

    private function need(float $height): bool
    {
        if ($this->y + $height <= self::BOTTOM) {
            return false;
        }
        $this->open();
        return true;
    }

    /** @param list<array{0:string,1:float,2?:string}> $columns nome, largura e alinhamento */
    private function head(array $columns): void
    {
        $this->pdf->SetFillColor(238, 240, 244);
        $this->pdf->Rect(self::LEFT, $this->y, self::WIDTH, 6, 'F');
        $this->pdf->font(8, true);
        $x = self::LEFT;
        foreach ($columns as $column) {
            $this->pdf->put($x + 1.5, $this->y + (6 - $this->pdf->row()) / 2, $column[1] - 3, $column[0], $column[2] ?? 'L');
            $x += $column[1];
        }
        $this->y += 6;
    }

    /** Uma linha da tabela, alta o bastante para o texto mais comprido. "[ ]" vira um quadrado para marcar à caneta. */
    private function cells(array $columns, array $texts): void
    {
        $pdf = $this->pdf;
        $lines = [];
        foreach ($columns as $i => $column) {
            $pdf->font(9, !empty($column[3]));
            $lines[$i] = $pdf->wrap((string)$texts[$i], $column[1] - 3);
        }
        $row = $pdf->row();
        $height = max(8.0, max(array_map('count', $lines)) * $row + 3);
        if ($this->need($height)) {
            $this->head($columns);
        }
        $x = self::LEFT;
        foreach ($columns as $i => $column) {
            if ($texts[$i] === '[ ]') {
                $pdf->SetDrawColor(60);
                $pdf->Rect($x + 1.5, $this->y + ($height - 4) / 2, 4, 4);
            } else {
                $pdf->font(9, !empty($column[3]));
                $top = $this->y + ($height - count($lines[$i]) * $row) / 2;
                foreach ($lines[$i] as $n => $line) {
                    $pdf->SetXY($x + 1.5, $top + $n * $row);
                    $pdf->Cell($column[1] - 3, $row, $line, 0, 0, $column[2] ?? 'L');
                }
            }
            $x += $column[1];
        }
        $this->y += $height;
        $pdf->SetDrawColor(210);
        $pdf->Line(self::LEFT, $this->y, self::LEFT + self::WIDTH, $this->y);
    }

    /** @param array<int,list<object>> $items */
    private function totals(array $orders, array $items): void
    {
        $rows = [];
        foreach ($orders as $order) {
            foreach ($items[(int)$order->id] as $item) {
                $key = $item->sku . '|' . $item->variant_id;
                $rows[$key] ??= ['name' => $item->name, 'options' => (string)$item->options_label, 'sku' => $item->sku, 'gtin' => (string)$item->gtin, 'quantity' => 0, 'orders' => []];
                $rows[$key]['quantity'] += (int)$item->quantity;
                $rows[$key]['orders'][$order->number] = true;
            }
        }
        usort($rows, static fn(array $a, array $b): int => [$a['name'], $a['options']] <=> [$b['name'], $b['options']]);
        $this->pdf->font(11, true);
        $this->pdf->put(self::LEFT, $this->y, self::WIDTH, 'Tudo o que buscar no estoque: ' . array_sum(array_column($rows, 'quantity')) . ' peça(s)');
        $this->y += 7;
        $columns = [['', 8.0], ['Qtd.', 14.0, 'R', true], ['Produto', 60.0], ['SKU', 38.0], ['Código de barras', 30.0], ['Pedidos', 30.0]];
        $this->head($columns);
        foreach ($rows as $row) {
            $numbers = array_keys($row['orders']);
            $shown = count($numbers) > 6 ? implode(', ', array_slice($numbers, 0, 6)) . ' e mais ' . (count($numbers) - 6) : implode(', ', $numbers);
            $this->cells($columns, ['[ ]', (string)$row['quantity'], trim($row['name'] . ' · ' . $row['options'], ' ·'), $row['sku'], $row['gtin'], $shown]);
        }
        $this->y += 8;
    }

    /** @param list<object> $items */
    private function order(object $order, array $items): void
    {
        $pdf = $this->pdf;
        $this->need(46);
        $pdf->font(12, true);
        $pdf->put(self::LEFT, $this->y, 110, $order->number);
        $bits = Barcode::code128((string)$order->number);
        $pdf->bars($bits, self::LEFT + self::WIDTH - strlen($bits) * 0.375, $this->y, strlen($bits) * 0.375, 9, [0.375], 0);
        $line = $this->y + $pdf->row();
        $pdf->font(9);
        $where = trim("{$order->ship_city} - {$order->ship_state}", ' -');
        foreach ([$order->customer_name . ($where !== '' ? " · {$where}" : ''), implode(' · ', array_filter([$order->channel === 'site' ? '' : (Channels::LABELS[$order->channel] ?? $order->channel), (string)$order->shipping_label]))] as $text) {
            $line = $text === '' ? $line : $pdf->block(self::LEFT, $line, 108, $text, 2);
        }
        $this->y = max($line, $this->y + 9) + 1.5;
        if ($order->customer_note) {
            $pdf->font(9, true);
            $this->y = $pdf->block(self::LEFT, $this->y, self::WIDTH, 'Recado do cliente: ' . $order->customer_note) + 1.5;
        }
        $columns = [['', 8.0], ['Qtd.', 14.0, 'R', true], ['Produto', 90.0], ['SKU', 38.0], ['Código de barras', 30.0]];
        $this->head($columns);
        foreach ($items as $item) {
            $this->cells($columns, ['[ ]', (string)$item->quantity, trim($item->name . ' · ' . $item->options_label, ' ·') . ($item->gift ? ' (brinde)' : ''), $item->sku, (string)$item->gtin]);
        }
        foreach (Orders::sets($order) as $set) {
            $pieces = array_map(static fn(array $piece): string => $piece['name'] . ($piece['options'] !== '' ? " ({$piece['options']})" : ''), $set['pieces']);
            $text = "Conjunto {$set['name']}" . ($set['quantity'] > 1 ? " × {$set['quantity']}" : '') . ', embalar junto: ' . implode(' + ', $pieces);
            $pdf->font(9);
            $height = count($pdf->wrap($text, self::WIDTH - 3)) * $pdf->row() + 3;
            $this->need($height);
            $pdf->font(9);
            $pdf->block(self::LEFT + 1.5, $this->y + 1.5, self::WIDTH - 3, $text);
            $this->y += $height;
        }
        $this->y += 9;
    }

    /** @param list<object> $orders */
    private function carried(array $orders): void
    {
        $columns = [['', 8.0, 'R'], ['Pedido', 24.0, 'L', true], ['Destinatário', 50.0], ['Cidade', 38.0], ['CEP', 20.0], ['Vol.', 11.0, 'R'], ['Peso', 17.0, 'R']];
        $columns[] = ['', self::WIDTH - array_sum(array_column($columns, 1))];
        $columns[2][1] += array_pop($columns)[1];
        $this->head($columns);
        $volumes = $grams = 0;
        $unknown = false;
        foreach ($orders as $i => $order) {
            $weight = 0;
            foreach (Dispatch::items((int)$order->id) as $item) {
                $weight = $weight === null || $item->weight_g === null ? null : $weight + (int)$item->weight_g * (int)$item->quantity;
            }
            $volumes += (int)$order->volumes;
            $grams += (int)$weight;
            $unknown = $unknown || $weight === null;
            $tracking = $order->tracking_code ?: (Shipments::current($order)->tracking_code ?? '');
            $this->cells($columns, [
                (string)($i + 1), $order->number, $order->customer_name . ($tracking ? " · rastreio {$tracking}" : ''), trim("{$order->ship_city} - {$order->ship_state}", ' -') ?: 'Não informada',
                AddressLabels::zipcode((string)$order->ship_zipcode), (string)$order->volumes, $weight === null ? 'Sem peso' : self::kilos($weight),
            ]);
        }
        $this->need(12);
        $this->pdf->font(10, true);
        $this->pdf->put(self::LEFT, $this->y + 3, self::WIDTH, count($orders) . ' pedido(s), ' . $volumes . ' volume(s), ' . self::kilos($grams) . ($unknown ? ' sem contar os itens sem peso' : ''), 'R');
        $this->y += 9;
        $this->pdf->font(8)->gray(90);
        $this->pdf->put(self::LEFT, $this->y, self::WIDTH, 'Peso somado do cadastro dos produtos. Pode ser diferente do peso na balança.', 'R');
        $this->pdf->gray(0);
        $this->y += 8;
    }

    private static function kilos(int $grams): string
    {
        return number_format($grams / 1000, 2, ',', '.') . ' kg';
    }

    private function signatures(): void
    {
        $this->need(52);
        $pdf = $this->pdf;
        $pdf->font(9);
        $pdf->put(self::LEFT, $this->y, self::WIDTH, 'Recebi os volumes relacionados acima.');
        $this->y += 20;
        $pdf->SetDrawColor(60);
        $half = (self::WIDTH - 12) / 2;
        foreach ([['Nome de quem retirou', 'Documento'], ['Assinatura', 'Data e hora']] as $pair) {
            foreach ($pair as $i => $label) {
                $x = self::LEFT + $i * ($half + 12);
                $pdf->Line($x, $this->y, $x + $half, $this->y);
                $pdf->font(8);
                $pdf->put($x, $this->y + 1.2, $half, $label);
            }
            $this->y += 20;
        }
    }
}
