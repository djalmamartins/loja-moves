<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** O que toda página de produto precisa para montar preço e opções, seja qual for o layout. */
final class ProductPage
{
    /**
     * Opção que abre escolhida e a lista que o loja.js usa para trocar preço e estoque sem recarregar.
     *
     * @return array{chosen:object,offer:array,variants:list<array>,total:int}
     */
    public static function options(object $product, mixed $sku = null): array
    {
        $chosen = null;
        foreach ($product->variants as $variant) {
            if ($variant->sku === $sku) {
                $chosen = $variant;
                break;
            }
        }
        $chosen ??= array_values(array_filter($product->variants, static fn(object $v): bool => $v->available > 0))[0] ?? $product->variants[0];
        $variants = array_map(static fn(object $v): array => ['id' => (int)$v->id, 'sku' => $v->sku, 'options' => (object)$v->options, 'price' => Money::format(Money::cents($v->price)), 'compare' => Money::cents($v->compare_at) > Money::cents($v->price) ? Money::format(Money::cents($v->compare_at)) : '', 'available' => $v->available] + Pricing::labels(Money::cents($v->price), (int)$product->id), $product->variants);
        return ['chosen' => $chosen, 'offer' => Pricing::labels(Money::cents($chosen->price), (int)$product->id), 'variants' => $variants, 'total' => (int)array_sum(array_column($variants, 'available'))];
    }

    /** O SKU com que a página abre numa cor pedida pelo endereço: de preferência um com estoque. */
    public static function skuOf(object $product, string $value): ?string
    {
        $mine = array_filter($product->variants, static fn(object $v): bool => in_array($value, array_map('strval', (array)$v->options), true));
        $ready = array_filter($mine, static fn(object $v): bool => $v->available > 0);
        return array_values($ready ?: $mine)[0]->sku ?? null;
    }

    /** @return array<string,list<string>> nome da opção => valores, na ordem da loja */
    public static function choices(object $product): array
    {
        $choices = [];
        foreach (array_keys(Store::profile('options', [])) as $name) {
            $values = array_values(array_unique(array_filter(array_map(static fn(object $v): string => (string)($v->options[$name] ?? ''), $product->variants))));
            if ($values) {
                $choices[$name] = Catalog::sortOptions($name, $values);
            }
        }
        return $choices;
    }

    /** As opções de cor em que todas as variações são iguais: não há o que escolher. @return list<string> */
    public static function lone(array $variants): array
    {
        $values = [];
        foreach ($variants as $variant) {
            foreach ((array)$variant->options as $name => $value) {
                $values[$name][] = (string)$value;
            }
        }
        return array_map('strval', array_keys(array_filter(
            $values,
            static fn(array $all, string|int $name): bool => count($all) === count($variants) && count(array_unique($all)) === 1 && Catalog::isColor((string)$name),
            ARRAY_FILTER_USE_BOTH
        )));
    }

    /** As cores sem nenhuma unidade, em tamanho nenhum. Vazia quando a opção não é de cor ou quando tudo esgotou. @return list<string> */
    public static function gone(string $name, array $variants): array
    {
        $left = [];
        foreach (Catalog::isColor($name) ? $variants : [] as $variant) {
            $value = (string)(((array)$variant->options)[$name] ?? '');
            if ($value !== '') {
                $left[$value] = ($left[$value] ?? 0) + (int)$variant->available;
            }
        }
        return array_sum($left) ? array_map('strval', array_keys($left, 0, true)) : [];
    }

    /** As escolhas de uma janela de compra, onde não há aviso de chegada: sem a cor única e sem as esgotadas. @param array<string,list<string>> $choices */
    public static function offered(array $choices, array $variants): array
    {
        $choices = array_diff_key($choices, array_flip(self::lone($variants)));
        foreach ($choices as $name => $values) {
            $choices[$name] = array_values(array_diff($values, self::gone((string)$name, $variants)));
        }
        return $choices;
    }

    /** @return list<array{0:string,1:string}> marca e características, prontas para a ficha */
    public static function specs(object $product): array
    {
        $labels = Store::profile('attributes', []);
        $specs = $product->brand ? [['Marca', (string)$product->brand]] : [];
        foreach ($product->attributes as $key => $value) {
            $specs[] = [(string)($labels[$key]['label'] ?? $key), (string)$value];
        }
        return $specs;
    }
}
