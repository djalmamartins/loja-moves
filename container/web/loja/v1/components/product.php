<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\Store;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$chosen = null;
foreach ($product->variants as $variant) {
    if ($variant->sku === ($_GET['sku'] ?? '')) { $chosen = $variant; break; }
}
$chosen ??= array_values(array_filter($product->variants, static fn(object $v): bool => $v->available > 0))[0] ?? $product->variants[0];
$variants = array_map(static fn(object $v): array => ['id' => (int)$v->id, 'sku' => $v->sku, 'options' => (object)$v->options, 'price' => Money::format(Money::cents($v->price)), 'compare' => Money::cents($v->compare_at) > Money::cents($v->price) ? Money::format(Money::cents($v->compare_at)) : '', 'available' => $v->available] + Pricing::labels(Money::cents($v->price)), $product->variants);
$offer = Pricing::labels(Money::cents($chosen->price));
$labels = Store::profile('attributes', []);
$total = array_sum(array_column($variants, 'available'));
$trail = $product->categories[0] ?? null;
?>
<nav class="wrap trail" aria-label="Você está em"><a href="<?= url('/') ?>">Início</a><?php if ($trail): ?><a href="<?= url("/categoria/{$trail->slug}") ?>"><?= $e($trail->name) ?></a><?php endif; ?></nav>
<article class="wrap product">
    <div class="gallery"><?php if ($product->images): ?><div class="gallery__main"><img data-gallery-main src="<?= image($product->images[0]->path, 1200, 1200) ?>" alt="<?= $e($product->images[0]->alt ?: $product->name) ?>" width="1200" height="1200" fetchpriority="high"></div>
        <?php if (count($product->images) > 1): ?><div class="gallery__thumbs"><?php foreach ($product->images as $i => $image): ?><button type="button" data-value="<?= $e($image->option_value) ?>" data-full="<?= image($image->path, 1200, 1200) ?>" aria-label="Foto <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>><img src="<?= image($image->path, 200, 200) ?>" alt="" width="200" height="200"></button><?php endforeach; ?></div><?php endif; ?><?php else: ?><div class="gallery__main"></div><?php endif; ?></div>
    <div class="product__info">
        <h1><?= $e($product->name) ?></h1><?php if ($product->subtitle): ?><p class="product__subtitle"><?= $e($product->subtitle) ?></p><?php endif; ?><?php if ($reviews['count']): ?><a class="product__rating" href="#avaliacoes"><?php $this->insert('components/partials/stars', $reviews) ?></a><?php endif; ?>
        <form action="<?= url('/carrinho/adicionar') ?>" method="post" data-ajax data-product><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $chosen->id ?>">
            <?php if ($priceHidden): ?><p class="notice">Os preços e a compra são para revendedores. <a href="<?= url('/atacado') ?>">Entre ou peça seu cadastro</a>.</p><?php endif; ?>
            <p class="price price--big" <?= $priceHidden ? 'hidden' : '' ?>><s data-compare <?= Money::cents($chosen->compare_at) > Money::cents($chosen->price) ? '' : 'hidden' ?>><?= Money::format(Money::cents($chosen->compare_at)) ?></s> <span data-price><?= Money::format(Money::cents($chosen->price)) ?></span><small class="price__pix" data-pix <?= $offer['pix'] ? '' : 'hidden' ?>><?= $offer['pix'] ?></small><small data-installments <?= $offer['installments'] ? '' : 'hidden' ?>><?= $offer['installments'] ?></small></p>
            <?php if ($offerEnds): ?><p class="offer-ends">Oferta até <?= date_fmt($offerEnds, 'd/m \à\s H:i') ?></p><?php endif; ?>
            <?php if ($rules): ?><ul class="rules"><?php foreach ($rules as $rule): ?><li><?= $e($rule) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($cashback): ?><p class="offer-ends">Receba <?= Promotions::percentLabel($cashback) ?> de volta para a próxima compra</p><?php endif; ?>
            <?php if ($limits): ?><p class="hint"><?= $e($limits) ?></p><?php endif; ?>
            <?php foreach ($choices as $name => $values): $swatches = Store::profile("options.{$name}.swatches", []); ?><fieldset class="picker"><legend><?= $e($name) ?></legend><div class="choices"><?php foreach ($values as $value): ?><label class="choice"><input type="radio" name="op[<?= $e($name) ?>]" data-option="<?= $e($name) ?>" value="<?= $e($value) ?>" <?= ($chosen->options[$name] ?? '') === $value ? 'checked' : '' ?>><?php if (isset($swatches[$value])): ?><i style="background:<?= $swatches[$value] ?>"></i><?php endif; ?><?= $e($value) ?></label><?php endforeach; ?></div></fieldset><?php endforeach; ?>
            <p class="stock" data-stock></p>
            <div class="buy" <?= $priceHidden ? 'hidden' : '' ?>><label class="quantity">Quantidade<input type="number" name="quantity" value="<?= max(1, (int)$product->min_quantity) ?>" min="1" max="<?= $maxQuantity ?>"></label><button class="button button--big" data-buy <?= $chosen->available ? '' : 'disabled' ?>><?= $total ? 'Colocar no carrinho' : 'Esgotado' ?></button></div>
        </form>
        <form class="alert-me" action="<?= url('/avise-me') ?>" method="post" data-ajax data-reset data-alert hidden><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $chosen->id ?>"><label for="avise">Avise-me quando chegar</label><div><input id="avise" type="email" name="email" autocomplete="email" placeholder="Seu e-mail" value="<?= $e($customer->email ?? '') ?>" required><button class="button button--line">Avisar</button></div><p class="hint">Usamos o e-mail só para este aviso.</p><p class="field-error" data-form-error role="alert"></p></form>
        <form class="freight" <?= $priceHidden ? 'hidden' : '' ?> action="<?= url('/frete') ?>" method="post" data-freight><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $chosen->id ?>"><label for="cep">Calcular entrega</label><div><input id="cep" name="zipcode" inputmode="numeric" autocomplete="postal-code" data-mask="cep" placeholder="00000-000" value="<?= $e($zipcode) ?>" required><button class="button button--line">Calcular</button></div><ul class="freight__quotes" aria-live="polite"></ul></form>
        <?php if ($product->size_chart): ?><details class="fold"><summary>Tabela de medidas</summary><div class="scroll"><table><?php foreach ($product->size_chart as $i => $row): ?><tr><?php foreach ($row as $cell): ?><<?= $i ? 'td' : 'th' ?>><?= $e($cell) ?></<?= $i ? 'td' : 'th' ?>><?php endforeach; ?></tr><?php endforeach; ?></table></div></details><?php endif; ?>
        <?php if ($product->description): ?><details class="fold" open><summary>Descrição</summary><div class="rich"><?= $product->description ?></div></details><?php endif; ?>
        <?php if ($product->attributes || $product->brand): ?><details class="fold"><summary>Ficha</summary><dl class="specs"><?php if ($product->brand): ?><dt>Marca</dt><dd><?= $e($product->brand) ?></dd><?php endif; ?><?php foreach ($product->attributes as $key => $value): ?><dt><?= $e($labels[$key]['label'] ?? $key) ?></dt><dd><?= $e($value) ?></dd><?php endforeach; ?></dl></details><?php endif; ?>
    </div>
</article>
<?php if ($kits): ?><section class="wrap section"><header class="section__head"><h2>Compre junto</h2></header><?php foreach ($kits as $kit) $this->insert('components/partials/kit', ['kit' => $kit, 'heading' => 'h3', 'here' => (int)$product->id]); ?></section><?php endif; ?>
<?php if ($reviews['count']): ?><section class="wrap section" id="avaliacoes"><header class="section__head"><h2>Avaliações de quem comprou</h2><?php $this->insert('components/partials/stars', $reviews) ?></header><ul class="reviews"><?php foreach ($reviews['items'] as $review): ?><li><?php $this->insert('components/partials/stars', ['average' => (float)$review->rating, 'count' => 0]) ?><?php if ($review->body): ?><p><?= nl2br($e($review->body)) ?></p><?php endif; ?><small><strong><?= $e($review->author) ?></strong>, compra confirmada em <?= date_fmt($review->created_at, 'm/Y') ?></small><?php if ($review->reply): ?><blockquote><strong>Resposta da loja</strong><?= nl2br($e($review->reply)) ?></blockquote><?php endif; ?></li><?php endforeach; ?></ul></section><?php endif; ?>
<?php if ($related): ?><section class="wrap section"><header class="section__head"><h2>Combina com</h2></header><div class="grid"><?php foreach ($related as $item) $this->insert('components/partials/card', ['item' => $item]); ?></div></section><?php endif; ?>
<script type="application/json" id="variants"><?= json_encode($variants, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script type="application/ld+json"><?= json_encode(array_filter([
    '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product->name, 'description' => trim(strip_tags((string)$product->description)) ?: $product->subtitle,
    'image' => array_map(static fn(object $i): string => image($i->path, 1200, 1200), $product->images), 'brand' => ['@type' => 'Brand', 'name' => $product->brand ?: CONF_SITE_NAME],
    'aggregateRating' => $reviews['count'] ? ['@type' => 'AggregateRating', 'ratingValue' => $reviews['average'], 'reviewCount' => $reviews['count']] : null,
    'offers' => $priceHidden ? null : array_map(static fn(object $v): array => ['@type' => 'Offer', 'sku' => $v->sku, 'price' => Money::decimal(Money::cents($v->price)), 'priceCurrency' => 'BRL', 'availability' => 'https://schema.org/' . ($v->available ? 'InStock' : 'OutOfStock'), 'url' => url("/produto/{$product->slug}?sku=" . rawurlencode($v->sku))], $product->variants),
]), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
