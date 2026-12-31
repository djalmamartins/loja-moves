<?php
use Source\Services\Shop\Money;
?>
<script type="application/json" id="variants"><?= json_encode($variants, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script type="application/ld+json"><?= json_encode(array_filter([
    '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product->name, 'description' => trim(strip_tags((string)$product->description)) ?: $product->subtitle,
    'image' => array_map(static fn(object $i): string => image($i->path, 1200, 1200), $product->images), 'brand' => ['@type' => 'Brand', 'name' => $product->brand ?: CONF_SITE_NAME],
    'aggregateRating' => $reviews['count'] ? ['@type' => 'AggregateRating', 'ratingValue' => $reviews['average'], 'reviewCount' => $reviews['count']] : null,
    'offers' => $priceHidden ? null : array_map(static fn(object $v): array => ['@type' => 'Offer', 'sku' => $v->sku, 'price' => Money::decimal(Money::cents($v->price)), 'priceCurrency' => 'BRL', 'availability' => 'https://schema.org/' . ($v->available ? 'InStock' : 'OutOfStock'), 'url' => url("/produto/{$product->slug}?sku=" . rawurlencode($v->sku))], $product->variants),
]), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
