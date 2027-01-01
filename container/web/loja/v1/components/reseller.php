<?php
$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$status = $request->status ?? '';
?>
<div class="wrap page"><h1>Atacado</h1>
<?php if ($status === 'approved'): ?><div class="empty"><h2>Você compra com preço de atacado</h2><p>Os preços da loja já aparecem com o valor de revendedor. Cupons, kits, brindes e cashback não somam.</p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></div>
<?php elseif ($status === 'pending'): ?><div class="empty"><h2>Recebemos seu cadastro</h2><p>A loja está conferindo os dados de <?= $e($request->company) ?>. Avisamos por e-mail quando houver resposta.</p></div>
<?php elseif (!$customer): ?><div class="empty"><h2>Compra para revender?</h2><p>Entre ou crie sua conta e mande os dados da empresa. Depois da aprovação, a loja mostra os preços de atacado.</p><a class="button" href="<?= url('/conta/entrar?ir=atacado') ?>">Entrar ou criar conta</a></div>
<?php else: ?><?php if ($status === 'rejected'): ?><p class="notice">Seu cadastro anterior não foi aprovado. Você pode corrigir os dados e mandar de novo.</p><?php endif; ?>
<form class="stack stack--narrow" action="<?= url('/atacado') ?>" method="post" data-ajax><?= csrf_input() ?>
    <label class="field">Nome da empresa<input name="company" maxlength="180" autocomplete="organization" value="<?= $e($request->company ?? '') ?>" required></label>
    <label class="field">CNPJ<input name="document" autocapitalize="characters" autocomplete="off" spellcheck="false" data-mask="document" value="<?= $e($request->document ?? '') ?>" required></label>
    <label class="field">Inscrição estadual (opcional)<input name="state_register" maxlength="30" value="<?= $e($request->state_register ?? '') ?>"></label>
    <label class="field">Conte onde você vende (opcional)<textarea name="note" rows="3" maxlength="500"><?= $e($request->note ?? '') ?></textarea></label>
    <button class="button">Mandar cadastro</button><p class="field-error" data-form-error role="alert"></p></form><?php endif; ?></div>
