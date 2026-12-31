<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\ProductPage;
use Source\Services\Shop\Site;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
['chosen' => $chosen, 'offer' => $offer, 'variants' => $variants, 'total' => $total] = ProductPage::options($product, $_GET['sku'] ?? null);
$sale = Layouts::sale();
$specs = ProductPage::specs($product);
$trail = $product->categories[0] ?? null;
?>
<nav class="wrap trail" aria-label="Você está em"><a href="<?= url('/') ?>">Início</a><?php if ($trail): ?><a href="<?= url("/categoria/{$trail->slug}") ?>"><?= $e($trail->name) ?></a><?php endif; ?></nav>
<article class="wrap product">
    <div class="gallery"><?php if ($product->images): ?><div class="gallery__main"><img data-gallery-main src="<?= image($product->images[0]->path, 1200, 1200) ?>" alt="<?= $e($product->images[0]->alt ?: $product->name) ?>" width="1200" height="1200" fetchpriority="high"></div>
        <?php if (count($product->images) > 1): ?><div class="gallery__thumbs"><?php foreach ($product->images as $i => $image): ?><button type="button" data-value="<?= $e($image->option_value) ?>" data-full="<?= image($image->path, 1200, 1200) ?>" aria-label="Foto <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>><img src="<?= image($image->path, 200, 200) ?>" alt="" width="200" height="200"></button><?php endforeach; ?></div><?php endif; ?><?php else: ?><div class="gallery__main"></div><?php endif; ?></div>
    <div class="product__info">
        <h1><?= $e($product->name) ?></h1><?php if ($product->subtitle): ?><p class="product__subtitle"><?= $e($product->subtitle) ?></p><?php endif; ?><?php if ($reviews['count']): ?><a class="product__rating" href="#avaliacoes"><?php $this->insert('components/partials/stars', $reviews) ?></a><?php endif; ?>
        <?php if ($sale === 'buy' && !$priceHidden): ?><form action="<?= url('/carrinho/adicionar') ?>" method="post" data-ajax data-product><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $chosen->id ?>"><input type="hidden" name="quantity" value="<?= max(1, (int)$product->min_quantity) ?>">
            <p class="price price--big"><s data-compare <?= Money::cents($chosen->compare_at) > Money::cents($chosen->price) ? '' : 'hidden' ?>><?= Money::format(Money::cents($chosen->compare_at)) ?></s> <span data-price><?= Money::format(Money::cents($chosen->price)) ?></span><small class="price__pix" data-pix <?= $offer['pix'] ? '' : 'hidden' ?>><?= $offer['pix'] ?></small><small data-installments <?= $offer['installments'] ? '' : 'hidden' ?>><?= $offer['installments'] ?></small></p>
            <?php foreach ($choices as $name => $values): ?><fieldset class="picker"><legend><?= $e($name) ?></legend><div class="choices"><?php foreach ($values as $value): ?><label class="choice"><input type="radio" name="op[<?= $e($name) ?>]" data-option="<?= $e($name) ?>" value="<?= $e($value) ?>" <?= ($chosen->options[$name] ?? '') === $value ? 'checked' : '' ?>><?= $e($value) ?></label><?php endforeach; ?></div></fieldset><?php endforeach; ?>
            <p class="stock" data-stock></p>
            <button class="button button--big" data-buy="Contratar agora" data-none="Sem vagas" <?= $chosen->available ? '' : 'disabled' ?>><?= $total ? 'Contratar agora' : 'Sem vagas' ?></button>
        </form><?php elseif ($sale === 'price' && !$priceHidden): ?><p class="price price--big"><?php if (count($variants) > 1): ?><small>a partir de</small> <?php endif; ?><?= Money::format(min(array_map(static fn(object $v): int => Money::cents($v->price), $product->variants))) ?></p><?php endif; ?>
        <a class="button button--big service-ask<?= $sale === 'buy' ? ' button--line' : '' ?>" href="<?= $e(Site::contact("Olá! Quero saber mais sobre: {$product->name}.")) ?>"<?= CONF_SITE_WHATSAPP ? ' rel="noopener" target="_blank"' : '' ?>><?= $sale === 'buy' ? 'Tirar dúvida' : 'Pedir orçamento' ?></a>
        <?php if ($specs): ?><dl class="specs service-facts"><?php foreach ($specs as [$label, $value]): ?><dt><?= $e($label) ?></dt><dd><?= $e($value) ?></dd><?php endforeach; ?></dl><?php endif; ?>
        <?php if ($product->description): ?><div class="rich service-about"><?= $product->description ?></div><?php endif; ?>
    </div>
</article>
<?php $this->insert('components/partials/product-more') ?>
<?php $this->insert('components/partials/product-data', ['variants' => $sale === 'quote' ? [] : $variants, 'priceHidden' => $priceHidden || $sale === 'quote']) ?>
