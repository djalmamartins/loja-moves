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
