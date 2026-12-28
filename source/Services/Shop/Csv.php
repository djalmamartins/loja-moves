<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Planilha CSV que o Excel em português abre com colunas e acentos certos. */
final class Csv
{
    /** @param iterable<list<mixed>> $rows */
    public static function send(string $filename, iterable $rows): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, no-store');
        self::write(fopen('php://output', 'w'), $rows);
    }

    /** @param resource $output */
    public static function write($output, iterable $rows): void
    {
        fwrite($output, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($output, array_map(self::cell(...), $row), ';', '"', '');
        }
    }

    /** Planilhas executam células que começam com estes sinais. Números negativos passam. */
    private static function cell(mixed $value): string
    {
        $value = (string)$value;
        return preg_match('/^[=+\-@\t\r]/', $value) && !preg_match('/^-?\d+(,\d+)?$/', $value) ? "'{$value}" : $value;
    }
}
