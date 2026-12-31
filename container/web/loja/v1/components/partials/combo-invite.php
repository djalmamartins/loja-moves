<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Promotions;

/** Convite na página do produto: esta peça mais uma de cada outra parte. */
$e = static fn($v): string => htmlspecialchars((string)$v);
$in = null;
foreach ($kit->slots as $slot) {
    foreach ($product->categories as $category) {
        if ($in === null && in_array((int)$category->id, $slot->categories, true)) $in = (int)$slot->id;
    }
}
$others = array_values(array_filter($kit->slots, static fn(object $s): bool => (int)$s->id !== $in));
$photos = [];
foreach ($others as $slot) {
    foreach ($slot->products as $piece) {
        if ($piece->image && (int)$piece->id !== (int)$product->id && count($photos) < 3) $photos[(int)$piece->id] = $piece->image;
    }
}
$link = url("/kit/{$kit->slug}?peca={$product->id}");
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/conjunto.css') ?>">
<div class="combo-invite"><ul class="combo-invite__photos"><?php if ($product->images): ?><li><img src="<?= image($product->images[0]->path, 400, $high = Layouts::height($product->images[0]->path, 400)) ?>" alt="" width="400" height="<?= $high ?>" loading="lazy"></li><?php endif; ?><?php foreach ($photos as $path): ?><li><img src="<?= image($path, 400, $high = Layouts::height($path, 400)) ?>" alt="" width="400" height="<?= $high ?>" loading="lazy"></li><?php endforeach; ?></ul>
    <div><h3><?= $e($kit->name) ?></h3><p>Junte esta peça com <?= $e(implode(' e ', array_map(static fn(object $s): string => $s->label, $others))) ?> e escolha o tamanho e a cor de cada uma.<?= (float)$kit->percent ? ' Levando o conjunto, você ganha ' . Promotions::percentLabel($kit->percent) . ' de desconto.' : '' ?></p><a class="button button--big" href="<?= $link ?>">Montar conjunto</a></div></div>
