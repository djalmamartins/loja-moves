<?php
use Source\Services\Shop\CheckoutLook;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$path = url('/painel/site/checkout');
$store = ['background' => $theme['paper'], 'panel' => $theme['wash'], 'title' => $theme['ink'], 'button' => $theme['primary']];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Visual do checkout</h1><p class="studio-page-description" data-look-status role="status"><?= $look->pending ? 'Há edições que ainda não foram publicadas.' : 'É o que está na loja agora.' ?></p></div><?php $this->insert('components/site/partials/look-actions', ['look' => $look]) ?></section>
<div class="home-editor" data-look-editor data-view="edit" data-preview="<?= $path ?>/previa">
<div class="home-tabs" role="group" aria-label="Editar ou ver"><button type="button" data-look-view="edit" aria-pressed="true">Editar</button><button type="button" data-look-view="see" aria-pressed="false">Ver o checkout</button></div>
<form class="home-editor__panel cms-look-form" method="post" action="<?= $path ?>" autocomplete="off"><?= csrf_input() ?><input type="hidden" name="look" value="<?= (int)$look->id ?>"><input type="hidden" name="revision" value="<?= $look->revision ?>">
    <section class="studio-panel"><header><div><h2>Cores</h2><p>Campo vazio segue o visual da loja.</p></div></header><div class="cms-block__body">
        <?php foreach (CheckoutLook::COLORS as $name => [$label, $hint]): ?><div class="cms-color"><input type="color" value="<?= $e($values[$name] ?: $store[$name]) ?>" aria-label="<?= $label ?>" data-color="<?= $name ?>" data-default="<?= $e($store[$name]) ?>"><div><strong><?= $label ?></strong><small><?= $hint ?></small></div><input class="studio-input" name="<?= $name ?>" value="<?= $e($values[$name]) ?>" maxlength="7" placeholder="Da loja" aria-label="Código da cor: <?= $label ?>" data-hex="<?= $name ?>"></div><?php endforeach; ?>
    </div></section>
    <section class="studio-panel"><header><div><h2>Topo da página</h2></div></header><div class="cms-block__body">
        <label class="studio-check"><input type="radio" name="header" value="store" <?= $values['header'] === 'store' ? 'checked' : '' ?>>Igual ao resto da loja</label>
        <label class="studio-check"><input type="radio" name="header" value="simple" <?= $values['header'] === 'simple' ? 'checked' : '' ?>>Só o logo, sem menu nem rodapé grande</label>
    </div></section>
    <section class="studio-panel"><header><div><h2>Pagamento</h2></div></header><div class="cms-block__body">
        <?php if (!$payments): ?><p class="cms-hint">Nenhuma forma de pagamento está ligada. Ligue em <a href="<?= url('/painel/loja/pagamentos') ?>">Pagamentos</a>.</p><?php else: ?><p class="cms-label">Ordem em que aparecem</p><ol class="cms-rows cms-order" data-rows><?php foreach ($payments as $key => $option): ?><li class="cms-row" data-row><input type="hidden" name="payments[]" value="<?= $e($key) ?>"><span><?= $e($option['label']) ?></span><?php $this->insert('components/site/partials/controls', ['removable' => false]) ?></li><?php endforeach; ?></ol><?php endif; ?>
        <label class="studio-check"><input type="checkbox" name="preselect" value="1" <?= $values['preselect'] ? 'checked' : '' ?>>Já deixar a primeira marcada</label>
    </div></section>
    <section class="studio-panel"><header><div><h2>Textos e campos</h2></div></header><div class="cms-block__body">
        <label class="studio-field studio-label">Texto do botão<input class="studio-input" name="button_text" maxlength="30" value="<?= $e($values['button_text']) ?>" placeholder="Fazer pedido"></label>
        <label class="studio-field studio-label">Recado abaixo do botão<input class="studio-input" name="message" maxlength="160" value="<?= $e($values['message']) ?>" placeholder="Vazio não mostra"></label>
        <label class="studio-check"><input type="checkbox" name="note" value="1" <?= $values['note'] ? 'checked' : '' ?>>Campo para observação do cliente</label>
        <div><button class="studio-btn sm" type="button" data-look-action="default" data-look-confirm="Voltar o checkout ao padrão? As edições serão trocadas.">Voltar ao padrão</button></div>
    </div></section>
</form>
<?php $this->insert('components/site/partials/look-stage', ['preview' => "{$path}/previa", 'title' => 'Prévia do checkout']) ?>
</div>
