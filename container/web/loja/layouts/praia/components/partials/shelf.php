<?php
/** Vitrine com título no centro. Em carrossel, as setas ficam à direita, logo acima das fotos. */
$row = $carousel ?? false;
?>
<section class="wrap section praia-shelf"><header class="section__head"><h2><?= htmlspecialchars($title) ?></h2></header><?php if ($row) $this->insert('components/partials/arrows', ['what' => 'Produtos']); ?><div class="grid<?= $row ? ' grid--row' : '' ?>"><?php foreach ($items as $item) $this->insert('components/partials/card', ['item' => $item]); ?></div></section>
