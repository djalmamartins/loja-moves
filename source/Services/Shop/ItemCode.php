<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Códigos que identificam uma variação num leitor: o código de barras do fabricante (GTIN/EAN), o SKU
 * e um número interno curto, usado na etiqueta quando o SKU não cabe ou tem letra que o leitor não lê.
 *
 * O número interno tem 8 algarismos e começa com 2, faixa que o padrão GS1 reserva para uso dentro da
 * empresa. Assim ele nunca se confunde com o código de um produto de verdade.
 */
final class ItemCode
{
    public static function internal(int $variantId): string
    {
        return '2' . str_pad((string)$variantId, 7, '0', STR_PAD_LEFT);
    }

    public static function validGtin(string $gtin): bool
    {
        if (!preg_match('/^(\d{8}|\d{12,14})$/', $gtin) || (int)$gtin === 0) {
            return false;
        }
        $sum = 0;
        foreach (str_split(strrev(substr($gtin, 0, -1))) as $i => $digit) {
            $sum += (int)$digit * ($i % 2 ? 1 : 3);
        }
        return (10 - $sum % 10) % 10 === (int)substr($gtin, -1);
    }

    public static function matches(string $code, string $sku, string $gtin, int $variantId): bool
    {
        // Alguns leitores tiram ou põem zeros à esquerda no código do fabricante.
        $same = $gtin !== '' && ctype_digit($code) && ltrim($code, '0') === ltrim($gtin, '0') && ltrim($code, '0') !== '';
        return $same || mb_strtoupper($code) === mb_strtoupper($sku) || ($variantId && $code === self::internal($variantId));
    }

    /** @return ?object{id:int,name:string,options:string} */
    public static function find(string $code): ?object
    {
        foreach (self::search($code, 5) as $row) {
            if (self::matches($code, (string)$row->sku, (string)$row->gtin, (int)$row->id)) {
                return $row;
            }
        }
        return null;
    }

    /** Variações por código exato ou parte do nome e do SKU; as exatas vêm primeiro. @return list<object> */
    public static function search(string $text, int $limit = 20): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        $internal = preg_match('/^2(\d{7})$/', $text, $found) ? (int)$found[1] : 0;
        $rows = Db::all(
            "SELECT v.id, v.product_id, p.name, v.options_json, v.sku, v.gtin, v.price, v.stock, v.stock-v.reserved available,
                    (v.sku=:t OR v.id=:n OR (v.gtin<>'' AND TRIM(LEADING '0' FROM v.gtin)=:g)) exact
             FROM shop_variants v JOIN shop_products p ON p.id=v.product_id
             WHERE v.sku=:t OR v.id=:n OR (v.gtin<>'' AND TRIM(LEADING '0' FROM v.gtin)=:g) OR ((p.name LIKE :l OR v.sku LIKE :l) AND p.status<>'archived' AND v.active=1)
             ORDER BY exact DESC, p.name, v.position, v.id LIMIT {$limit}",
            ['t' => $text, 'n' => $internal, 'g' => ctype_digit($text) ? ltrim($text, '0') ?: '-' : '-', 'l' => '%' . addcslashes($text, '%_\\') . '%']
        );
        foreach ($rows as $row) {
            $row->options = Catalog::optionsLabel((string)$row->options_json);
        }
        return $rows;
    }
}
