<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Apresentação das marcas. A marca nasce do campo Marca dos produtos; imagem, frase e ordem vêm do perfil da loja ou do
 * painel e ficam em shop_settings, em site.brands: nome => [image, text, position].
 */
final class Brands
{
    private const PHOTOS = 3;

    /** @return list<object> marcas com produto à venda, na ordem escolhida: brand, products, image, text, position e photos */
    public static function all(): array
    {
        $saved = self::saved();
        $brands = Catalog::brands();
        foreach ($brands as $brand) {
            $look = $saved[self::key((string)$brand->brand)] ?? [];
            $brand->image = (string)($look['image'] ?? '');
            $brand->text = (string)($look['text'] ?? '');
            $brand->position = (int)($look['position'] ?? 0);
            // Sem imagem própria, a marca se apresenta com os produtos mais novos.
            $brand->photos = $brand->image !== '' ? [] : array_slice(array_values(array_filter(array_column(Catalog::listing(['brand' => $brand->brand], 'novidades', 9)['items'], 'image'))), 0, self::PHOTOS);
        }
        // Quem não tem posição fica depois, em ordem alfabética.
        usort($brands, static fn(object $a, object $b): int => ($a->position ?: PHP_INT_MAX) <=> ($b->position ?: PHP_INT_MAX) ?: strnatcasecmp($a->brand, $b->brand));
        return $brands;
    }

    public static function find(string $name): ?object
    {
        foreach ($name === '' ? [] : self::all() as $brand) {
            if (self::key((string)$brand->brand) === self::key($name)) {
                return $brand;
            }
        }
        return null;
    }

    /** @param ?string $image caminho novo, '' para tirar ou null para manter */
    public static function save(string $name, ?string $image, string $text, int $position): void
    {
        $brand = self::find($name) ?? throw new ShopException('Essa marca não tem mais produtos à venda.');
        $all = self::saved();
        $all[self::key($name)] = ['image' => $image ?? $brand->image, 'text' => Site::text($text, 160), 'position' => max(0, min(999, $position))];
        Store::set('site.brands', json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** @return array<string,array> */
    private static function saved(): array
    {
        $brands = [];
        foreach ((array)Store::profile('brands', []) as $name => $look) {
            $brands[self::key((string)$name)] = (array)$look;
        }
        return $brands;
    }

    private static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
