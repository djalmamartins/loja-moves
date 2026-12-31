<?php

declare(strict_types=1);

namespace Source\Services\Shop\Paper;

/** Desenho dos códigos de barras, como texto de 1 (barra) e 0 (espaço), um caractere por módulo. */
final class Barcode
{
    private const CODE128 = '212222222122222221121223121322131222122213122312132212221213221312231212112232122132122231113222123122123221223211221132221231213212223112312131311222321122321221312212322112322211212123212321232121111323131123131321112313132113132311211313231113231311112133112331132131113123113321133121313121211331231131213113213311213131311123311321331121312113312311332111314111221411431111111224111422121124121421141122141221112214112412122114122411142112142211241211221114413111241112134111111242121142121241114212124112124211411212421112421211212141214121412121111143111341131141114113114311411113411311113141114131311141411131211412211214211232';

    private const EAN_LEFT = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
    private const EAN_PARITY = ['000000', '001011', '001101', '001110', '010011', '011001', '011100', '010101', '010110', '011010'];

    /** Espaço em branco, em módulos, de que o leitor precisa antes e depois das barras. */
    public const QUIET_128 = 10;
    public const QUIET_EAN = 11;

    public static function encodable(string $text): bool
    {
        return $text !== '' && !preg_match('/[^\x20-\x7e]/', $text);
    }

    /** Code 128. Só números em quantidade par usam o conjunto C, com metade da largura. */
    public static function code128(string $text): string
    {
        if (!self::encodable($text)) {
            throw new \InvalidArgumentException('Texto fora do Code 128.');
        }
        $pairs = ctype_digit($text) && strlen($text) % 2 === 0;
        $values = $pairs ? array_map('intval', str_split($text, 2)) : array_map(static fn(string $char): int => ord($char) - 32, str_split($text));
        $start = $pairs ? 105 : 104;
        $sum = $start;
        foreach ($values as $i => $value) {
            $sum += $value * ($i + 1);
        }
        $bits = '';
        foreach ([$start, ...$values, $sum % 103] as $value) {
            $bits .= self::widths(substr(self::CODE128, $value * 6, 6));
        }
        return $bits . self::widths('2331112');
    }

    /** EAN-13; o UPC de 12 números entra com um zero na frente. */
    public static function ean13(string $digits): string
    {
        $digits = str_pad($digits, 13, '0', STR_PAD_LEFT);
        $parity = self::EAN_PARITY[(int)$digits[0]];
        $bits = '101';
        for ($i = 1; $i <= 6; $i++) {
            $left = self::EAN_LEFT[(int)$digits[$i]];
            $bits .= $parity[$i - 1] === '1' ? strrev(self::flip($left)) : $left;
        }
        $bits .= '01010';
        for ($i = 7; $i <= 12; $i++) {
            $bits .= self::flip(self::EAN_LEFT[(int)$digits[$i]]);
        }
        return $bits . '101';
    }

    public static function ean8(string $digits): string
    {
        $bits = '101';
        for ($i = 0; $i < 8; $i++) {
            $left = self::EAN_LEFT[(int)$digits[$i]];
            $bits .= ($i === 4 ? '01010' : '') . ($i < 4 ? $left : self::flip($left));
        }
        return $bits . '101';
    }

    private static function flip(string $bits): string
    {
        return strtr($bits, '01', '10');
    }

    private static function widths(string $widths): string
    {
        $bits = '';
        foreach (str_split($widths) as $i => $width) {
            $bits .= str_repeat($i % 2 ? '0' : '1', (int)$width);
        }
        return $bits;
    }
}
