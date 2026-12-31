<?php
$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
// Uma, duas ou quatro marcas ficam em duas colunas; as outras quantidades, em três.
$wide = in_array(count($brands), [1, 2, 4], true);
?>
<div class="wrap page"><h1>Marcas</h1><ul class="brands<?= $wide ? ' brands--wide' : '' ?>"><?php foreach ($brands as $brand): ?><li><a href="<?= url('/loja') . '?marca=' . rawurlencode($brand->brand) ?>"><?php $this->insert('components/partials/brand-picture', ['brand' => $brand, 'e' => $e, 'lazy' => true]) ?><span class="brands__name"><strong><?= $e($brand->brand) ?></strong><small><?= (int)$brand->products === 1 ? '1 produto' : (int)$brand->products . ' produtos' ?></small><svg aria-hidden="true"><use href="#i-arrow"/></svg></span></a></li><?php endforeach; ?></ul></div>
