<?php $this->layout('layouts/loja'); ?>
<div class="wrap page page--narrow"><h1>Sair da lista</h1><p>Você deixa de receber ofertas e novidades da loja por e-mail. Os avisos dos seus pedidos continuam chegando.</p>
<form action="<?= url("/contato/sair/{$token}") . ($send ? "?e={$send}" : '') ?>" method="post" data-ajax><?= csrf_input() ?><button class="button">Sair da lista</button><p class="field-error" data-form-error role="alert"></p></form></div>
