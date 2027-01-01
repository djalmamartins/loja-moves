<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Confere se todo preço, prazo e porcentagem da resposta veio da loja. O que o cliente escreveu não conta como prova. */
final class Promises
{
    public static function hold(string $reply, string $facts): bool
    {
        return !array_diff(self::money($reply), self::money($facts)) && !array_diff(self::terms($reply), self::terms($facts))
            && (!preg_match('/gr[aá]tis/iu', $reply) || preg_match('/gr[aá]tis/iu', $facts));
    }

    /** @return list<string> em centavos */
    private static function money(string $text): array
    {
        preg_match_all('/(?:R\$\s*)(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?|(\d+)(?:,(\d{1,2}))?\s*reais/iu', $text, $found, PREG_SET_ORDER);
        return array_map(static function (array $one): string {
            $whole = ($one[1] ?? '') !== '' ? $one[1] : ($one[3] ?? '0');
            $rest = ($one[1] ?? '') !== '' ? ($one[2] ?? '') : ($one[4] ?? '');
            return str_replace('.', '', $whole) . str_pad($rest, 2, '0');
        }, $found);
    }

    /** @return list<string> número com a unidade, como "7 d" ou "10 %" */
    private static function terms(string $text): array
    {
        $numbers = ['dois' => 2, 'duas' => 2, 'três' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6, 'sete' => 7, 'oito' => 8, 'nove' => 9, 'dez' => 10, 'quinze' => 15, 'trinta' => 30];
        preg_match_all('/(?<![\p{L}\d])(\d+(?:,\d+)?|' . implode('|', array_keys($numbers)) . ')(?:\s*(?:a|ou|e|-)\s*(\d+))?\s*(%|por cento|dias?|horas?|semanas?|m[eê]s|meses|anos?|x(?![\p{L}\d])|vezes|parcelas?)/iu', $text, $found, PREG_SET_ORDER);
        $terms = [];
        foreach ($found as $one) {
            $unit = mb_strtolower($one[3]);
            $unit = $unit === 'por cento' ? '%' : (['v' => 'x', 'p' => 'x'][$unit[0]] ?? $unit[0]);
            foreach (array_filter([$one[1], $one[2]], static fn(string $number): bool => $number !== '') as $number) {
                $terms[] = ($numbers[mb_strtolower($number)] ?? $number) . ' ' . $unit;
            }
        }
        return $terms;
    }
}
