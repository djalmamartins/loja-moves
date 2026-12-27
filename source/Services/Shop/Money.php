<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Dinheiro em centavos inteiros. Nenhum cálculo da loja usa ponto flutuante. */
final class Money
{
    /** Lê o DECIMAL do banco ou de uma API ("129.90"). */
    public static function cents(string|int|float|null $decimal): int
    {
        if ($decimal === null || $decimal === '') {
            return 0;
        }
        return (int)round((float)$decimal * 100);
    }

    /** Lê o que uma pessoa digitou: "1.299,90", "129,9" ou "129.90". */
    public static function parse(?string $typed): ?int
    {
        $typed = preg_replace('/[^\d,.\-]/', '', (string)$typed);
        if ($typed === '' || $typed === null) {
            return null;
        }
        if (str_contains($typed, ',')) {
            $typed = str_replace(',', '.', str_replace('.', '', $typed));
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $typed)) {
            $typed = str_replace('.', '', $typed);
        }
        return is_numeric($typed) ? self::cents($typed) : null;
    }

    public static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string)(abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function format(int $cents): string
    {
        return 'R$ ' . number_format($cents / 100, 2, ',', '.');
    }

    public static function percent(int $cents, string|int|float $percent): int
    {
        return (int)round($cents * (float)$percent / 100);
    }
}
