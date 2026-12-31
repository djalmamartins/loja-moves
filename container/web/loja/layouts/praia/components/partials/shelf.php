<?php
/** Vitrine com título no centro. $peek deixa aparecer o começo do próximo cartão, para convidar a passar. */
$row = $carousel ?? false;
?>
<section class="wrap section praia-shelf<?= ($peek ?? false) ? ' praia-shelf--peek' : '' ?>"><header class="section__head"><h2><?= htmlspecialchars($title) ?></h2></header><div class="praia-row"><?php if ($row) $this->insert('components/partials/arrows', ['what' => 'Produtos']); ?><div class="grid<?= $row ? ' grid--row' : '' ?>"><?php foreach ($items as $item) $this->insert('components/partials/card', ['item' => $item]); ?></div></div></section>
