<?php
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;

/** Na página de uma peça, perto do botão de compra: o modelo completo em que ela aparece. */
if (!$wholes || ($priceHidden ?? false)) return;
$e = static fn($v): string => htmlspecialchars((string)$v);
// Dos modelos com esta peça, o que tem foto na cor que está aberta.
$colors = array_map('strval', array_values($chosen->options));
$kit = array_values(array_filter($wholes, static fn(object $k): bool => (bool)array_intersect(array_column($k->photos, 'value'), $colors)))[0] ?? $wholes[0];
$photos = array_column(array_reverse($kit->photos), 'path', 'value'); // a primeira de cada cor
$color = array_values(array_intersect($colors, array_keys($photos)))[0] ?? '';
$photo = $color !== '' ? $photos[$color] : Bundles::card($kit)->image;
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/conjunto.css') ?>">
<a class="whole-invite" href="<?= url("/kit/{$kit->slug}" . ($color !== '' ? '?opcao=' . rawurlencode($color) : '')) ?>"><?php if ($photo): ?><img src="<?= image($photo, 200, $high = Layouts::height($photo, 200)) ?>" alt="" width="200" height="<?= $high ?>" loading="lazy"><?php endif; ?>
    <span><small>Leve o conjunto</small><strong><?= $e($kit->name) ?></strong><span class="price"><?php if ($kit->price < $kit->full): ?><s><?= Money::format($kit->full) ?></s> <?php endif; ?><?= Money::format($kit->price) ?></span><small>Escolha <?= Bundles::asks([$kit]) ?> de cada parte</small></span><svg aria-hidden="true"><use href="#i-arrow"/></svg></a>
