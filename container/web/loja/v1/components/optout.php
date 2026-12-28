<?php $this->layout('layouts/loja'); ?>
<div class="wrap page page--narrow"><h1>Parar de receber lembretes</h1><p>Você deixa de receber lembretes de carrinho e pedidos de avaliação. Os avisos dos seus pedidos continuam chegando.</p>
<form action="<?= url("/lembretes/{$token}") ?>" method="post" data-ajax><?= csrf_input() ?><button class="button">Parar de receber</button><p class="field-error" data-form-error role="alert"></p></form></div>
