<?php
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\ProductPage;
use Source\Services\Shop\Promotions;

$e = static fn($v): string => htmlspecialchars((string)$v);
$fixed = array_sum(array_map(static fn(object $p): int => count($p->variants) === 1 ? Money::cents($p->variants[0]->price) : 0, $kit->products));
$pix = Pricing::pixPercent();
?>
<form class="kit" action="<?= url('/carrinho/kit') ?>" method="post" data-ajax data-kit data-percent="<?= (float)$kit->percent ?>" data-fixed="<?= $fixed ?>"><?= csrf_input() ?><input type="hidden" name="kit" value="<?= (int)$kit->id ?>"><?php foreach ($swap ?? [] as $id): ?><input type="hidden" name="replace[]" value="<?= (int)$id ?>"><?php endforeach; ?>
    <ul class="kit__items"><?php foreach ($kit->products as $product): $first = Bundles::first($product); $picked = $chosen[(int)$product->id]['variant'] ?? 0; ?><li>
        <?php if ($product->images): ?><img src="<?= image($product->images[0]->path, 400, $high = Layouts::height($product->images[0]->path, 400)) ?>" alt="" width="400" height="<?= $high ?>" loading="lazy"><?php endif; ?>
        <?php if ((int)$product->id === ($here ?? 0)): ?><strong><?= $e($product->name) ?></strong><?php else: ?><a href="<?= url("/produto/{$product->slug}") ?>"><strong><?= $e($product->name) ?></strong></a><?php endif; ?>
        <?php if (count($product->variants) === 1): ?><input type="hidden" name="variants[<?= $product->id ?>]" value="<?= $first->id ?>"><small><?= $e(Catalog::optionsLabel($first->options)) ?></small><span class="price"><?= Money::format(Money::cents($first->price)) ?></span>
        <?php else: $lone = array_flip(ProductPage::lone($product->variants)); $gone = array_map(static fn(string $name): array => ProductPage::gone($name, $product->variants), array_combine($names = array_map('strval', array_keys((array)$first->options)), $names)); ?><label><span class="visually-hidden">Opção de <?= $e($product->name) ?></span><select name="variants[<?= $product->id ?>]"><option value="" data-cents="<?= Money::cents($first->price) ?>">Escolha <?= $e(mb_strtolower(implode(' e ', array_keys(array_diff_key($first->options, $lone))) ?: 'a opção')) ?></option><?php foreach ($product->variants as $variant): if ((int)$variant->id !== $picked && array_filter($gone, static fn(array $values, string $name): bool => in_array((string)($variant->options[$name] ?? ''), $values, true), ARRAY_FILTER_USE_BOTH)) continue; ?><option value="<?= $variant->id ?>" data-cents="<?= Money::cents($variant->price) ?>" <?= (int)$variant->id === $picked ? 'selected' : '' ?> <?= $variant->available ? '' : 'disabled' ?>><?= $e(Catalog::optionsLabel(array_diff_key($variant->options, $lone)) ?: Catalog::optionsLabel($variant->options)) ?> · <?= Money::format(Money::cents($variant->price)) ?><?= $variant->available ? '' : ' (esgotado)' ?></option><?php endforeach; ?></select></label><?php endif; ?>
    </li><?php endforeach; ?></ul>
    <div class="kit__total"><<?= $heading ?>><?= $e($kit->name) ?></<?= $heading ?>><p class="price price--big"><?php if ((float)$kit->percent): ?><s data-kit-full><?= Money::format($kit->full) ?></s><?php else: ?><span data-kit-full hidden></span><?php endif; ?> <span data-kit-price><?= Money::format($kit->price) ?></span></p>
        <?php if ((float)$kit->percent): ?><p class="hint"><?= Promotions::percentLabel($kit->percent) ?> de desconto levando tudo.<?= $pix ? ' No Pix, mais ' . Promotions::percentLabel($pix) . '.' : '' ?></p><?php endif; ?><button class="button button--big"><?= ($swap ?? []) ? 'Trocar no carrinho' : 'Levar os ' . count($kit->products) . ' juntos' ?></button><p class="field-error" data-form-error role="alert"></p></div>
</form>
