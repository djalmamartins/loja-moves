<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\ProductPage;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\SizeGuide;
use Source\Services\Shop\Store;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
['chosen' => $chosen, 'offer' => $offer, 'variants' => $variants, 'total' => $total] = ProductPage::options($product, $_GET['sku'] ?? null);
$specs = ProductPage::specs($product);
$guide = SizeGuide::of($product);
$trail = $product->categories[0] ?? null;
// Foto marcada com uma opção só aparece com ela escolhida. Sem marca, aparece sempre.
$tagged = array_intersect(array_map(static fn(object $i): string => (string)$i->option_value, $product->images), array_map('strval', $chosen->options));
$away = static fn(object $image): bool => $tagged && (string)$image->option_value !== '' && !in_array((string)$image->option_value, $tagged, true);
?>
<nav class="wrap trail" aria-label="Você está em"><a href="<?= url('/') ?>">Início</a><?php if ($trail): ?><a href="<?= url("/categoria/{$trail->slug}") ?>"><?= $e($trail->name) ?></a><?php endif; ?></nav>
<article class="wrap product">
    <div class="gallery"><?php if ($product->images): ?><div class="gallery__main"><img data-gallery-main src="<?= image($product->images[0]->path, 1200, $high = Layouts::height($product->images[0]->path, 1200)) ?>" alt="<?= $e($product->images[0]->alt ?: $product->name) ?>" width="1200" height="<?= $high ?>" fetchpriority="high"></div>
        <?php if (count($product->images) > 1): ?><div class="gallery__thumbs"><?php foreach ($product->images as $i => $image): ?><button type="button" data-value="<?= $e($image->option_value) ?>" data-full="<?= image($image->path, 1200, Layouts::height($image->path, 1200)) ?>" aria-label="Foto <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?><?= $away($image) ? ' hidden' : '' ?>><img src="<?= image($image->path, 200, $high = Layouts::height($image->path, 200)) ?>" alt="" width="200" height="<?= $high ?>"></button><?php endforeach; ?></div><?php endif; ?><?php else: ?><div class="gallery__main"></div><?php endif; ?></div>
    <div class="product__info">
        <h1><?= $e($product->name) ?></h1><?php if ($product->subtitle): ?><p class="product__subtitle"><?= $e($product->subtitle) ?></p><?php endif; ?><?php if ($reviews['count']): ?><a class="product__rating" href="#avaliacoes"><?php $this->insert('components/partials/stars', $reviews) ?></a><?php endif; ?>
        <form action="<?= url('/carrinho/adicionar') ?>" method="post" data-ajax<?= $guide ? ' data-fit="' . $e(json_encode($guide, JSON_UNESCAPED_UNICODE)) . '"' : '' ?> data-product><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $chosen->id ?>">
            <?php if ($priceHidden): ?><p class="notice">Os preços e a compra são para revendedores. <a href="<?= url('/atacado') ?>">Entre ou peça seu cadastro</a>.</p><?php endif; ?>
            <p class="price price--big" <?= $priceHidden ? 'hidden' : '' ?>><s data-compare <?= Money::cents($chosen->compare_at) > Money::cents($chosen->price) ? '' : 'hidden' ?>><?= Money::format(Money::cents($chosen->compare_at)) ?></s> <span data-price><?= Money::format(Money::cents($chosen->price)) ?></span><small class="price__pix" data-pix <?= $offer['pix'] ? '' : 'hidden' ?>><?= $offer['pix'] ?></small><small data-installments <?= $offer['installments'] ? '' : 'hidden' ?>><?= $offer['installments'] ?></small></p>
            <?php if ($offerEnds): ?><p class="offer-ends">Oferta até <?= date_fmt($offerEnds, 'd/m \à\s H:i') ?></p><?php endif; ?>
            <?php if ($rules): ?><ul class="rules"><?php foreach ($rules as $rule): ?><li><?= $e($rule) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($cashback): ?><p class="offer-ends">Receba <?= Promotions::percentLabel($cashback) ?> de volta para a próxima compra</p><?php endif; ?>
            <?php if ($limits): ?><p class="hint"><?= $e($limits) ?></p><?php endif; ?>
            <?php foreach ($choices as $name => $values): $swatches = Store::profile("options.{$name}.swatches", []); ?><fieldset class="picker"><legend><?= $e($name) ?></legend><div class="choices"><?php foreach ($values as $value): ?><label class="choice"><input type="radio" name="op[<?= $e($name) ?>]" data-option="<?= $e($name) ?>" value="<?= $e($value) ?>" <?= ($chosen->options[$name] ?? '') === $value ? 'checked' : '' ?>><?php if (isset($swatches[$value])): ?><i style="background:<?= $swatches[$value] ?>"></i><?php endif; ?><?= $e($value) ?></label><?php endforeach; ?></div></fieldset><?php if ($name === ($guide['option'] ?? null)) $this->insert('components/partials/size-button'); ?><?php endforeach; ?>
            <p class="stock" data-stock></p>
            <div class="buy" <?= $priceHidden ? 'hidden' : '' ?>><label class="quantity">Quantidade<input type="number" name="quantity" value="<?= max(1, (int)$product->min_quantity) ?>" min="1" max="<?= $maxQuantity ?>"></label><button class="button button--big" data-buy <?= $chosen->available ? '' : 'disabled' ?>><?= $total ? 'Colocar no carrinho' : 'Esgotado' ?></button></div>
        </form>
        <?php $this->insert('components/partials/whole-invite', ['chosen' => $chosen]) ?>
        <form class="alert-me" action="<?= url('/avise-me') ?>" method="post" data-ajax data-reset data-alert hidden><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $chosen->id ?>"><label for="avise">Avise-me quando chegar</label><div><input id="avise" type="email" name="email" autocomplete="email" placeholder="Seu e-mail" value="<?= $e($customer->email ?? '') ?>" required><button class="button button--line">Avisar</button></div><p class="hint">Usamos o e-mail só para este aviso.</p><p class="field-error" data-form-error role="alert"></p></form>
        <form class="freight" <?= $priceHidden ? 'hidden' : '' ?> action="<?= url('/frete') ?>" method="post" data-freight><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $chosen->id ?>"><label for="cep">Calcular entrega</label><div><input id="cep" name="zipcode" inputmode="numeric" autocomplete="postal-code" data-mask="cep" placeholder="00000-000" value="<?= $e($zipcode) ?>" required><button class="button button--line">Calcular</button></div><ul class="freight__quotes" aria-live="polite"></ul></form>
        <?php if ($product->size_chart): ?><details class="fold"><summary>Tabela de medidas</summary><div class="scroll"><table><?php foreach ($product->size_chart as $i => $row): ?><tr><?php foreach ($row as $cell): ?><<?= $i ? 'td' : 'th' ?>><?= $e($cell) ?></<?= $i ? 'td' : 'th' ?>><?php endforeach; ?></tr><?php endforeach; ?></table></div></details><?php endif; ?>
        <?php if ($product->description): ?><details class="fold" open><summary>Descrição</summary><div class="rich"><?= $product->description ?></div></details><?php endif; ?>
        <?php if ($specs): ?><details class="fold"><summary>Ficha</summary><dl class="specs"><?php foreach ($specs as [$label, $value]): ?><dt><?= $e($label) ?></dt><dd><?= $e($value) ?></dd><?php endforeach; ?></dl></details><?php endif; ?>
    </div>
</article>
<?php if ($guide) $this->insert('components/partials/size-assets') ?>
<?php $this->insert('components/partials/product-more') ?>
<?php $this->insert('components/partials/product-data', ['variants' => $variants]) ?>
