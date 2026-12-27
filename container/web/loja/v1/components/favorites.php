<?php $this->layout('layouts/loja'); ?>
<div class="wrap page"><h1>Favoritos</h1>
    <div class="grid" data-favorites="<?= url('/favoritos/itens') ?>" aria-live="polite"></div>
    <div class="empty" data-favorites-empty hidden><h2>Nada guardado ainda</h2><p>Toque no coração de um produto para encontrar ele aqui depois. A lista fica neste aparelho.</p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></div></div>
