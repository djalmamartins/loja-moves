<?php
use Source\Services\Shop\Policies;
use Source\Services\Shop\Requests;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$policy = Policies::addresses()['privacidade'] ?? '';
?>
<div class="wrap page page--narrow"><h1>Seus dados pessoais</h1><p>Peça para ver, corrigir ou apagar os dados que a loja tem sobre você. É de graça, e a resposta chega por e-mail em até <?= Requests::DAYS ?> dias.<?php if ($policy !== ''): ?> Saiba mais na <a href="<?= $e($policy) ?>">política de privacidade</a>.<?php endif; ?></p>
<form class="stack" action="<?= url('/meus-dados') ?>" method="post" data-ajax data-reset><?= csrf_input() ?>
    <label class="field">O que você precisa<select name="kind" required><option value="">Escolha</option><?php foreach (Requests::KINDS as $kind => $label): ?><option value="<?= $kind ?>"><?= $label ?></option><?php endforeach; ?></select></label>
    <label class="field">Nome e sobrenome<input name="name" maxlength="120" autocomplete="name" value="<?= $e($customer?->fullName()) ?>" required></label>
    <label class="field">E-mail que você usou na loja<input type="email" name="email" maxlength="190" autocomplete="email" value="<?= $e($customer?->email) ?>" required></label>
    <label class="field">Detalhes<textarea name="message" rows="4" maxlength="1500"></textarea></label>
    <p class="hint">Não mande senha, número de cartão nem foto de documento por aqui.</p>
    <button class="button">Enviar solicitação</button><p class="field-error" data-form-error role="alert"></p></form></div>
