<?php
/** Vitrine com título no centro. Em carrossel, as setas ficam à direita, logo acima das fotos. */
$row = $carousel ?? false;
// A vitrine de ofertas ganha fundo e um caminho para todas elas.
$sale ??= false;
?>
<section class="wrap section praia-shelf<?= $sale ? ' praia-sale' : '' ?>"><header class="section__head"><h2><?= htmlspecialchars($title) ?></h2></header><?php if ($row) $this->insert('components/partials/arrows', ['what' => 'Produtos']); ?><div class="grid<?= $row ? ' grid--row' : '' ?>"><?php foreach ($items as $item) $this->insert('components/partials/card', ['item' => $item]); ?></div><?php if ($sale): ?><a class="button" href="<?= url('/ofertas') ?>">Ver todas as ofertas</a><?php endif; ?></section>
