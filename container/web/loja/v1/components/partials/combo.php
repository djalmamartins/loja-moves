<?php
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\ProductPage;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\SizeGuide;

/** Conjunto que o cliente monta. O preço daqui é uma prévia: carrinho e pedido calculam de novo. */
$e = static fn($v): string => htmlspecialchars((string)$v);
$percent = (float)$kit->percent;
$guides = [];
foreach ($kit->slots as $slot) foreach ($slot->products as $product) if ($guide = SizeGuide::of($product)) $guides[(int)$product->id] = $guide;
$pix = Pricing::pixPercent();
$asked = [];
foreach ($kit->slots as $slot) foreach ($slot->products as $product) $asked += array_diff_key($product->choices, array_flip(ProductPage::lone($product->variants)));
$colors = (bool)array_filter(array_map('strval', array_keys($asked)), Catalog::isColor(...));
$json = static fn(mixed $value): string => $e(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/conjunto.css') ?>">
<?php if ($guides) $this->insert('components/partials/size-assets') ?>
<header class="combo__head"><h1><?= $e($kit->name) ?></h1><p><?= $kit->description ? nl2br($e($kit->description)) : 'Escolha uma peça de cada parte, ' . ($colors ? 'com o tamanho e a cor' : 'com o tamanho') . ' de cada uma.' ?></p></header>
<form class="split combo" action="<?= url('/carrinho/kit') ?>" method="post" data-ajax data-combo data-percent="<?= $percent ?>"><?= csrf_input() ?><input type="hidden" name="kit" value="<?= (int)$kit->id ?>"><?php foreach ($swap as $id): ?><input type="hidden" name="replace[]" value="<?= (int)$id ?>"><?php endforeach; ?>
    <div class="combo__slots"><?php foreach ($kit->slots as $number => $slot): $mine = $chosen[(int)$slot->id] ?? ['product' => count($slot->products) === 1 ? (int)$slot->products[0]->id : 0, 'variant' => 0]; ?>
        <section class="combo__slot" data-slot="<?= (int)$slot->id ?>" data-label="<?= $e($slot->label) ?>" aria-labelledby="parte-<?= (int)$slot->id ?>">
            <h2 id="parte-<?= (int)$slot->id ?>"><span><?= $number + 1 ?></span><?= $e($slot->label) ?></h2>
            <ul class="combo__pieces"><?php foreach ($slot->products as $product): $cents = Money::cents($product->price); ?><li><label class="combo__piece">
                <input type="radio" name="picked[<?= (int)$slot->id ?>]" value="<?= (int)$product->id ?>" data-name="<?= $e($product->name) ?>" data-cents="<?= $cents ?>" <?= (int)$product->id === $mine['product'] ? 'checked' : '' ?>>
                <?php if ($product->image): ?><img src="<?= image($product->image, 400, $high = Layouts::height($product->image, 400)) ?>" alt="" width="400" height="<?= $high ?>" loading="lazy"><?php else: ?><i class="combo__blank"></i><?php endif; ?>
                <strong><?= $e($product->name) ?></strong><span class="price"><?= Money::cents($product->price_max) > $cents ? '<small>a partir de</small> ' : '' ?><?= Money::format($cents) ?></span></label></li><?php endforeach; ?></ul>
            <?php foreach ($slot->products as $product): $photos = array_map(static fn(string $path): string => image($path, 400, Layouts::height($path, 400)), $product->photos);
                $current = array_values(array_filter($product->variants, static fn(object $v): bool => $v->id === $mine['variant']))[0]->options ?? []; ?>
            <div class="combo__options" data-options="<?= (int)$product->id ?>"<?php if ($guide = $guides[(int)$product->id] ?? null): ?> data-fit-label="<?= $e($slot->label) ?>" data-fit="<?= $json($guide) ?>"<?php endif; ?> data-variants="<?= $json($product->variants) ?>" data-photos="<?= $json((object)$photos) ?>" hidden>
                <?php foreach ($product->choices as $name => $values) $this->insert('components/partials/picker', ['name' => $name, 'values' => $values, 'field' => "op[{$slot->id}][{$product->id}][{$name}]", 'open' => $current[$name] ?? null, 'variants' => $product->variants, 'of' => " de {$product->name}", 'only' => true]); ?>
                <?php if ($guide) $this->insert('components/partials/size-button') ?>
                <a href="<?= url("/produto/{$product->slug}") ?>" target="_blank" rel="noopener">Ver detalhes e medidas</a></div><?php endforeach; ?>
            <input type="hidden" name="variants[<?= (int)$slot->id ?>]" value="" data-variant><p class="field-error" data-slot-error role="alert"></p>
        </section><?php endforeach; ?></div>
    <aside class="summary combo__total"><h2>Seu conjunto</h2>
        <ul class="combo__chosen"><?php foreach ($kit->slots as $slot): ?><li data-chosen="<?= (int)$slot->id ?>"><span class="combo__thumb"></span><span><small><?= $e($slot->label) ?></small><strong data-chosen-name>Escolha a peça</strong><small data-chosen-options></small></span><span class="price" data-chosen-price></span></li><?php endforeach; ?></ul>
        <dl aria-live="polite"><dt>Peças</dt><dd data-combo-full></dd><?php if ($percent): ?><dt>Desconto de <?= Promotions::percentLabel($kit->percent) ?></dt><dd data-combo-cut></dd><?php endif; ?><dt class="total">Total</dt><dd class="total" data-combo-price></dd></dl>
        <?php if ($percent): ?><p class="hint">O desconto entra quando você leva as <?= count($kit->slots) ?> peças.<?= $pix ? ' No Pix, mais ' . Promotions::percentLabel($pix) . '.' : '' ?></p><?php endif; ?>
        <button class="button button--big"><?= $swap ? 'Trocar no carrinho' : 'Levar o conjunto' ?></button><p class="field-error" data-form-error role="alert"></p><?php if ($swap): ?><a class="summary__back" href="<?= url('/carrinho') ?>">Voltar sem trocar</a><?php endif; ?></aside>
</form>
