<?php $this->layout('layouts/loja'); ?>
<div class="wrap page page--narrow"><h1>Confirmar e-mail</h1><p>Depois de confirmar, você recebe as ofertas e novidades da loja. Dá para sair quando quiser, por um link em cada e-mail.</p>
<form action="<?= url("/contato/confirmar/{$token}") ?>" method="post" data-ajax><?= csrf_input() ?><button class="button">Confirmar</button><p class="field-error" data-form-error role="alert"></p></form></div>
