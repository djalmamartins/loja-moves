<?php

declare(strict_types=1);

namespace Source\Services\Shop\Import;

use Source\Services\Shop\ShopException;

/**
 * Lê CSV e XLSX linha por linha, só como texto. Fórmulas nunca são calculadas: vale o resultado que a planilha guardou.
 *
 * Número de uma célula do XLSX sai sempre com vírgula decimal, para não se confundir com ponto de milhar digitado.
 */
final class Sheet
{
    public const MAX_BYTES = 20 * 1024 * 1024;
    public const MAX_ROWS = 30000;
    private const MAX_COLUMNS = 400;
    /** O XLSX é compactado: um arquivo pequeno pode esconder gigabytes. */
    private const MAX_OPEN = 150 * 1024 * 1024;
    private const MAX_LINE = 16 * 1024 * 1024;
    private const MAX_TEXTS = 60 * 1024 * 1024;
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const LINKS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @return \Generator<int,list<string>> número da linha na planilha => células */
    public static function rows(string $file): \Generator
    {
        $size = (int)@filesize($file);
        if ($size < 1) {
            throw new ShopException('O arquivo está vazio.');
        }
        if ($size > self::MAX_BYTES) {
            throw new ShopException('O arquivo passa de 20 MB. Divida em partes.');
        }
        $start = (string)file_get_contents($file, false, null, 0, 512);
        if (str_starts_with($start, "\xD0\xCF\x11\xE0")) {
            throw new ShopException('Este é um Excel antigo (.xls) ou com senha. Abra, salve como .xlsx ou CSV e envie de novo.');
        }
        if (preg_match('/^(\xEF\xBB\xBF)?\s*<(!doctype|html|table|\?xml)/i', $start)) {
            throw new ShopException('Este arquivo não é uma planilha de verdade. Abra no Excel, salve como .xlsx ou CSV e envie de novo.');
        }
        $count = 0;
        foreach (str_starts_with($start, "PK\x03\x04") ? self::xlsx($file) : self::csv($file) as $line => $cells) {
            if (++$count > self::MAX_ROWS) {
                throw new ShopException('A planilha passa de ' . number_format(self::MAX_ROWS, 0, ',', '.') . ' linhas. Divida em partes.');
            }
            $cells = array_map(self::cell(...), array_slice($cells, 0, self::MAX_COLUMNS));
            if (implode('', $cells) !== '') {
                yield $line => $cells;
            }
        }
    }

    private static function cell(?string $value): string
    {
        $value = trim(str_replace("\u{A0}", ' ', (string)$value));
        // ="0123" é o truque para o Excel não tirar o zero; '=texto é como as planilhas da loja protegem uma fórmula.
        if (preg_match('/^="([^"]*)"$/', $value, $found) || preg_match("/^'([=+\\-@].*)$/su", $value, $found)) {
            $value = $found[1];
        }
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
    }

    private static function csv(string $file): \Generator
    {
        $text = (string)file_get_contents($file);
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', $text[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
        } elseif (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        if (str_contains(substr($text, 0, 4096), "\0")) {
            throw new ShopException('Não reconheci este arquivo. Envie uma planilha CSV ou XLSX.');
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $line = 0;
        if (preg_match('/^"?sep=(.)"?\R/i', $text, $found)) {
            $text = substr($text, strlen($found[0]));
            $line = 1;
        }
        $comma = $found[1] ?? self::delimiter($text);
        $stream = fopen('php://temp/maxmemory:8388608', 'w+');
        fwrite($stream, $text);
        unset($text);
        rewind($stream);
        while (($cells = fgetcsv($stream, null, $comma, '"', '')) !== false) {
            yield ++$line => $cells;
        }
        fclose($stream);
    }

    /** O separador que mais aparece fora das aspas no começo do arquivo. */
    private static function delimiter(string $text): string
    {
        $plain = preg_replace('/"[^"]*"/', '', substr($text, 0, 20000));
        $first = (string)strtok($plain, "\r\n");
        $counts = array_map(static fn(string $sign): int => substr_count($first, $sign), [';' => ';', ',' => ',', "\t" => "\t", '|' => '|']);
        arsort($counts);
        return (string)array_key_first($counts);
    }

    private static function xlsx(string $file): \Generator
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new ShopException('Este servidor não abre .xlsx. Salve a planilha como CSV e envie de novo.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
            throw new ShopException('O arquivo parece estragado. Baixe de novo e envie.');
        }
        $sheet = self::firstSheet($zip);
        $open = [];
        try {
            foreach ([$sheet, 'xl/sharedStrings.xml'] as $entry) {
                if ($zip->locateName($entry) !== false) {
                    $open[$entry] = self::unpack($zip, $entry, self::MAX_OPEN - array_sum(array_map(filesize(...), $open)));
                }
            }
            $zip->close();
            if (!isset($open[$sheet])) {
                throw new ShopException('Não achei nenhuma aba nesta planilha.');
            }
            yield from self::cells($open[$sheet], isset($open['xl/sharedStrings.xml']) ? self::texts($open['xl/sharedStrings.xml']) : []);
        } finally {
            array_map(unlink(...), $open);
        }
    }

    /** Abre uma parte do XLSX num arquivo temporário, contando o que sai de verdade: o tamanho escrito no arquivo pode mentir. */
    private static function unpack(\ZipArchive $zip, string $entry, int $room): string
    {
        $from = $zip->getStream($entry) ?: throw new ShopException('O arquivo parece estragado. Baixe de novo e envie.');
        $path = (string)tempnam(sys_get_temp_dir(), 'aba');
        $to = fopen($path, 'wb');
        $size = $end = 0;
        $tail = '';
        try {
            while (!feof($from)) {
                $piece = (string)fread($from, 65536);
                $size += strlen($piece);
                // Cada linha é montada inteira na memória, então uma linha só também tem limite.
                $tail = substr($tail, -24) . $piece;
                if (preg_match('~</(?:\w{1,10}:)?(?:row|si)\s*>~', $tail)) {
                    $end = $size;
                }
                if ($size > $room || $size - $end > self::MAX_LINE) {
                    throw new ShopException('A planilha é grande demais. Divida em partes.');
                }
                fwrite($to, $piece);
            }
        } catch (ShopException $exception) {
            unlink($path);
            throw $exception;
        } finally {
            fclose($to);
            fclose($from);
        }
        return $path;
    }

    private static function cells(string $file, array $texts): \Generator
    {
        $line = 0;
        foreach (self::elements($file, 'row') as $xml) {
            $row = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
            if ($row === false) {
                throw new ShopException('O arquivo parece estragado. Salve a planilha de novo no Excel e envie.');
            }
            $line = (int)($row->attributes()['r'] ?? 0) ?: $line + 1;
            $cells = [];
            $next = 0;
            foreach ($row->children(self::MAIN)->c as $cell) {
                $place = (string)($cell->attributes()['r'] ?? '');
                $column = $place === '' ? $next : self::column($place);
                $next = $column + 1;
                if ($column >= self::MAX_COLUMNS) {
                    break;
                }
                $cells[$column] = self::value($cell, $texts);
            }
            if ($cells) {
                yield $line => array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
            }
        }
    }

    private static function value(\SimpleXMLElement $cell, array $texts): string
    {
        $inside = $cell->children(self::MAIN);
        $value = (string)$inside->v;
        switch ((string)($cell->attributes()['t'] ?? 'n')) {
            case 's':
                return $texts[(int)$value] ?? '';
            case 'inlineStr':
                return self::joined($inside->is);
            case 'b':
                return $value === '1' ? 'SIM' : 'NÃO';
            case 'e':
                return '';
            case 'str':
            case 'd':
                return $value;
        }
        if (!is_numeric($value)) {
            return $value;
        }
        if (!preg_match('/^-?\d{1,18}$/', $value)) {
            $value = number_format((float)$value, 8, '.', '');
            $value = rtrim(rtrim($value, '0'), '.');
        }
        return str_replace('.', ',', $value);
    }

    /** Texto com formatação vem em pedaços. */
    private static function joined(\SimpleXMLElement $holder): string
    {
        $text = (string)$holder->children(self::MAIN)->t;
        foreach ($holder->children(self::MAIN)->r as $run) {
            $text .= (string)$run->children(self::MAIN)->t;
        }
        return $text;
    }

    /** @return list<string> */
    private static function texts(string $file): array
    {
        $texts = [];
        $total = 0;
        foreach (self::elements($file, 'si') as $xml) {
            $texts[] = $text = self::joined(simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET) ?: new \SimpleXMLElement('<si/>'));
            if (($total += strlen($text)) > self::MAX_TEXTS) {
                throw new ShopException('A planilha é grande demais. Divida em partes.');
            }
        }
        return $texts;
    }

    /** @return \Generator<string> o XML de cada elemento com este nome, sem carregar o arquivo inteiro */
    private static function elements(string $file, string $name): \Generator
    {
        $quiet = libxml_use_internal_errors(true);
        $reader = new \XMLReader();
        try {
            if (!$reader->open($file, null, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new ShopException('O arquivo parece estragado. Baixe de novo e envie.');
            }
            $more = $reader->read();
            while ($more) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ShopException('Não reconheci este arquivo. Envie uma planilha CSV ou XLSX.');
                }
                if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === $name) {
                    yield $reader->readOuterXml();
                    $more = $reader->next();
                } else {
                    $more = $reader->read();
                }
            }
            if (libxml_get_last_error()) {
                throw new ShopException('O arquivo parece estragado. Salve a planilha de novo no Excel e envie.');
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($quiet);
        }
    }

    private static function firstSheet(\ZipArchive $zip): string
    {
        $book = @simplexml_load_string((string)$zip->getFromName('xl/workbook.xml', 1048576), \SimpleXMLElement::class, LIBXML_NONET);
        $links = @simplexml_load_string((string)$zip->getFromName('xl/_rels/workbook.xml.rels', 1048576), \SimpleXMLElement::class, LIBXML_NONET);
        $first = $book ? ($book->children(self::MAIN)->sheets->children(self::MAIN)->sheet[0] ?? null) : null;
        $id = $first ? (string)($first->attributes(self::LINKS)['id'] ?? '') : '';
        foreach ($links && $id !== '' ? $links->children() : [] as $link) {
            if ((string)$link['Id'] === $id) {
                $target = (string)$link['Target'];
                return str_starts_with($target, '/') ? ltrim($target, '/') : "xl/{$target}";
            }
        }
        return 'xl/worksheets/sheet1.xml';
    }

    private static function column(string $place): int
    {
        $number = 0;
        foreach (str_split((string)preg_replace('/[^A-Z]/', '', strtoupper($place))) as $letter) {
            $number = min(99999, $number * 26 + ord($letter) - 64);
        }
        return max(0, $number - 1);
    }

    /** Um XLSX simples, com tudo em texto: o Excel não muda códigos de barras nem tira zeros. @param list<list<string>> $rows */
    public static function xlsxFile(array $rows): string
    {
        $file = tempnam(sys_get_temp_dir(), 'planilha');
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::OVERWRITE);
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . self::LINKS . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . self::LINKS . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . self::LINKS . '/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::LINKS . '"><sheets><sheet name="Produtos" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="' . self::MAIN . '"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf numFmtId="49" applyNumberFormat="1"/><xf numFmtId="49" fontId="1" applyNumberFormat="1" applyFont="1"/></cellXfs></styleSheet>');
        $width = max(array_map('count', $rows));
        $body = '';
        foreach ($rows as $i => $row) {
            $body .= '<row r="' . ($i + 1) . '">';
            foreach ($row as $value) {
                $body .= '<c s="' . ($i ? 0 : 1) . '" t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES) . '</t></is></c>';
            }
            $body .= '</row>';
        }
        // A coluna inteira em texto vale também para o que a pessoa digitar depois.
        $zip->addFromString('xl/worksheets/sheet1.xml', $head . '<worksheet xmlns="' . self::MAIN . '"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="' . $width . '" width="20" style="0" customWidth="1"/></cols><sheetData>' . $body . '</sheetData></worksheet>');
        $zip->close();
        $content = (string)file_get_contents($file);
        unlink($file);
        return $content;
    }
}
