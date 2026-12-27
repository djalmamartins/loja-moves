<?php
$this->layout('layouts/studio');
$v = static fn(string $key): string => htmlspecialchars((string)($site->{$key} ?? ''));
$main = $site && $site->is_main;
?>
<section class="studio-page-header"><div><h1 class="studio-page-title"><?= $site ? $v('name') : 'Novo site' ?></h1><p class="studio-page-description"><?= $site ? 'O nome e a cor aparecem no topo do painel.' : 'Ele entra neste mesmo painel e começa fora do ar, para você montar com calma.' ?></p></div><a class="studio-btn" href="<?= url('/painel/sites') ?>">Voltar</a></section>
<form class="studio-form cms-form cms-site-form" action="<?= url($site ? "/painel/sites/{$site->id}" : '/painel/site-novo') ?>" method="post"><?= csrf_input() ?><input type="hidden" name="action" value="save">
    <section class="studio-panel"><div class="studio-fields-two">
        <label>Nome do site<input name="name" maxlength="80" value="<?= $v('name') ?>" required></label>
        <label>O que ele é<input name="kind" maxlength="60" value="<?= $v('kind') ?>" placeholder="Ex.: Site institucional, Delivery, Federação"></label>
        <label>Cor<input type="color" name="color" value="<?= $v('color') ?: '#1f6feb' ?>"></label>
        <label>Endereços<input name="domains" value="<?= htmlspecialchars(implode(', ', $site->domains ?? [])) ?>" placeholder="exemplo.com.br" autocapitalize="off" spellcheck="false"><small>Separe por vírgula. O primeiro é o principal. Não precisa repetir com www.</small></label>
    </div></section>
    <?php if (!$site): ?><section class="studio-panel"><fieldset class="cms-pick"><legend>Começar com um modelo</legend><?php foreach ($templates as $i => $name): ?><label><input type="radio" name="template" value="<?= htmlspecialchars($name) ?>" <?= $i ? '' : 'checked' ?>><?= htmlspecialchars($name) ?></label><?php endforeach; ?></fieldset><p class="cms-hint">Depois você liga e desliga cada módulo.</p></section><?php endif; ?>
    <?php if ($main): ?><p class="cms-note">Telefone, WhatsApp, e-mail e texto do Google do site principal ficam em <a href="<?= url('/painel/settings') ?>">Configurações</a>.</p><?php else: ?>
    <section class="studio-panel"><header><div><h2>Contato e Google</h2></div></header><div class="studio-fields-two">
        <label>Telefone<input class="mask-phone" name="phone" maxlength="30" value="<?= $v('phone') ?>" inputmode="tel"></label>
        <label>WhatsApp<input class="mask-phone" name="whatsapp" maxlength="30" value="<?= $v('whatsapp') ?>" inputmode="tel"></label>
        <label>E-mail<input type="email" name="email" maxlength="190" value="<?= $v('email') ?>"></label>
        <label>Título no Google<input name="title" maxlength="160" value="<?= $v('title') ?>"></label>
    </div><label>Descrição no Google<textarea name="description" rows="3" maxlength="255"><?= $v('description') ?></textarea></label></section>
    <section class="studio-panel"><label class="cms-check"><input type="checkbox" name="enabled" value="1" <?= !empty($site->enabled) ? 'checked' : '' ?>><span><b>Site no ar</b><small>Desligado, só quem está logado no painel consegue ver.</small></span></label></section><?php endif; ?>
    <div class="cms-form__actions"><button class="studio-btn primary"><?= $site ? 'Salvar site' : 'Cadastrar site' ?></button></div>
</form>
