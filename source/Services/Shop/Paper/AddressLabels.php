<?php

declare(strict_types=1);

namespace Source\Services\Shop\Paper;

use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** Etiqueta simples de endereço, para quem posta por conta própria. Não paga frete nem substitui a da transportadora. */
final class AddressLabels
{
    public const FORMATS = [
        'a4-4' => ['name' => 'Folha A4, 4 por folha', 'page' => [210, 297], 'label' => [105.0, 148.5], 'grid' => [2, 2]],
        '100x150' => ['name' => 'Térmica de 100 × 150 mm', 'page' => [100, 150], 'label' => [100.0, 150.0], 'grid' => [1, 1]],
    ];

    public const NOTICE = 'Etiqueta de endereço. Não é frete pago nem etiqueta de transportadora.';

    /** @param list<object> $orders pedidos com "volumes" */
    public static function pdf(array $orders, string $format): Pdf
    {
        $shape = self::FORMATS[$format] ?? throw new ShopException('Escolha o tamanho da etiqueta.');
        $missing = array_filter($orders, static fn(object $o): bool => trim((string)$o->ship_street) === '' || !preg_match('/^\d{8}$/', (string)$o->ship_zipcode) || trim((string)$o->ship_city) === '');
        if ($missing) {
            throw new ShopException('Sem endereço completo: ' . implode(', ', array_column($missing, 'number')) . '. São pedidos de retirada ou de marketplace, que tem etiqueta própria. Desmarque esses pedidos.');
        }
        self::sender();
        $pdf = new Pdf($shape['page'], 'Etiquetas de endereço');
        [$columns, $rows] = $shape['grid'];
        $slot = $columns * $rows;
        foreach ($orders as $order) {
            for ($volume = 1; $volume <= (int)$order->volumes; $volume++) {
                if ($slot === $columns * $rows) {
                    $pdf->page();
                    if ($columns > 1) {
                        self::cuts($pdf, $shape);
                    }
                    $slot = 0;
                }
                self::draw($pdf, $order, $volume, $slot % $columns * $shape['label'][0], intdiv($slot, $columns) * $shape['label'][1], $shape['label']);
                $slot++;
            }
        }
        return $pdf;
    }

    /** @return list<string> */
    private static function sender(): array
    {
        if (trim(CONF_SITE_ADDR_STREET) === '' || trim(CONF_SITE_ADDR_CITY) === '') {
            throw new ShopException('Complete o endereço da loja em Configurações, Dados da loja: ele sai como remetente.');
        }
        $zipcode = preg_replace('/\D/', '', (string)(Store::setting('shipping.origin_zipcode') ?: CONF_SITE_ADDR_ZIPCODE));
        return [CONF_SITE_NAME, implode(', ', array_filter([CONF_SITE_ADDR_STREET, CONF_SITE_ADDR_NUMBER, CONF_SITE_ADDR_COMPLEMENT])), trim(CONF_SITE_ADDR_DISTRICT . ' - ' . CONF_SITE_ADDR_CITY . '/' . CONF_SITE_ADDR_STATE, ' -'), 'CEP ' . self::zipcode($zipcode)];
    }

    public static function zipcode(string $digits): string
    {
        return strlen($digits) === 8 ? substr($digits, 0, 5) . '-' . substr($digits, 5) : $digits;
    }

    private static function cuts(Pdf $pdf, array $shape): void
    {
        $pdf->SetDrawColor(190);
        $pdf->Line($shape['label'][0], 0, $shape['label'][0], $shape['page'][1]);
        $pdf->Line(0, $shape['label'][1], $shape['page'][0], $shape['label'][1]);
    }

    private static function draw(Pdf $pdf, object $order, int $volume, float $x, float $y, array $label): void
    {
        $pad = 7.0;
        $left = $x + $pad;
        $width = $label[0] - 2 * $pad;
        $pdf->SetDrawColor(0);
        $pdf->gray(0);

        $top = $y + $pad;
        $pdf->font(9, true);
        $pdf->put($left, $top, $width / 2, "Pedido {$order->number}");
        $pdf->put($left + $width / 2, $top, $width / 2, "Volume {$volume} de {$order->volumes}", 'R');
        $top += $pdf->row() + 2;
        $pdf->Line($left, $top, $left + $width, $top);
        $top += 3;

        // Medido de baixo para cima: remetente, código e aviso têm lugar fixo; o destinatário usa o que sobra.
        $notice = $y + $label[1] - $pad - 3;
        $codeTop = $notice - 17;
        $senderTop = $codeTop - 28;

        $pdf->font(8, true);
        $pdf->put($left, $top, $width, 'DESTINATÁRIO');
        $top += $pdf->row() + 1;
        // O número fica preso à última palavra da rua, para não cair sozinho na linha de baixo.
        $street = trim((string)$order->ship_street) . (trim((string)$order->ship_number) !== '' ? ",\u{a0}" . trim((string)$order->ship_number) : '');
        $place = "{$order->ship_city} - {$order->ship_state}";
        // Endereço nunca é cortado: se for comprido, a letra diminui até caber.
        for ($size = 15.0; $size >= 6; $size -= 0.5) {
            $height = 0.0;
            foreach ([[$order->customer_name, true, $size], [$street, false, $size - 1], [(string)$order->ship_complement, false, $size - 1], [(string)$order->ship_district, false, $size - 1], [$place, false, $size - 1]] as [$text, $bold, $points]) {
                $pdf->font($points, $bold);
                $height += trim((string)$text) === '' ? 0 : count($pdf->wrap((string)$text, $width)) * $pdf->row();
            }
            $pdf->font($size + 5, true);
            if ($top + $height + 2 + $pdf->row() <= $senderTop - 3) {
                break;
            }
        }
        $pdf->font($size, true);
        $top = $pdf->block($left, $top, $width, (string)$order->customer_name) + 0.5;
        $pdf->font($size - 1);
        foreach ([$street, (string)$order->ship_complement, (string)$order->ship_district, $place] as $text) {
            if (trim($text) !== '') {
                $top = $pdf->block($left, $top, $width, $text);
            }
        }
        $pdf->font($size + 5, true);
        $pdf->put($left, $top + 1.5, $width, 'CEP ' . self::zipcode((string)$order->ship_zipcode));

        $pdf->Line($left, $senderTop, $left + $width, $senderTop);
        $pdf->font(8, true);
        $pdf->put($left, $senderTop + 3, $width, 'REMETENTE');
        $line = $senderTop + 3 + $pdf->row() + 0.5;
        foreach (self::sender() as $i => $text) {
            $pdf->font(9, $i === 0);
            $line = $pdf->block($left, $line, $width, $text, $i === 1 ? 2 : 1);
        }

        $pdf->bars(Barcode::code128((string)$order->number), $left, $codeTop, $width, 10, [0.5, 0.375, 0.25]);
        $pdf->font(8);
        $pdf->put($left, $codeTop + 10.8, $width, (string)$order->number, 'C');
        $pdf->font(7)->gray(60);
        $pdf->put($left, $notice, $width, self::NOTICE, 'C');
        $pdf->gray(0);
    }
}
