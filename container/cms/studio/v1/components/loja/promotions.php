<?php
use Source\Controllers\Studio\Marketing;
use Source\Services\Shop\Promotions;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/promocoes');
$action = static fn(string $name, object $row, string $label, string $confirm = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $name . '"><input type="hidden" name="id" value="' . (int)$row->id . '"><button class="studio-btn sm"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
$picked = $editing ? array_map(static fn(object $p): int => (int)$p->id, $editing->products) : [];
$slots = max(3, min(Marketing::KIT_LIMIT, count($picked) + 1));
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja</p><h1 class="studio-page-title">Promoções</h1><p class="studio-page-description">Descontos que entram sozinhos no carrinho. Kit e desconto progressivo não somam: vale o maior. Cupom e Pix entram sobre o que sobra.</p></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Kits e compre junto</h2></header><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Kit</th><th>Desconto</th><th>Situação</th><th class="studio-table-action"></th></tr></thead><tbody>
        <?php if (!$kits): ?><tr><td colspan="4"><div class="studio-empty">Nenhum kit criado.</div></td></tr><?php endif; ?>
        <?php foreach ($kits as $kit): $blocked = count($kit->products) < 2 ? 'Faltam produtos' : (array_filter($kit->products, static fn(object $p): bool => $p->status !== 'active') ? 'Produto fora de venda' : (array_filter($kit->products, static fn(object $p): bool => $p->available < 1) ? 'Produto esgotado' : '')); ?><tr><td><strong><?= $e($kit->name) ?></strong><small><?= $e(implode(' + ', array_column($kit->products, 'name'))) ?></small></td><td><?= Promotions::percentLabel($kit->percent) ?></td><td><span class="loja-status <?= !$kit->active ? '' : ($blocked ? 'pending' : 'active') ?>"><?= !$kit->active ? 'Desligado' : ($blocked ?: 'Na loja') ?></span></td>
            <td class="studio-table-action"><div class="loja-actions"><a class="studio-btn sm" href="<?= $post ?>?editar=<?= $kit->id ?>#kit">Editar</a><?= $action('kit_toggle', $kit, $kit->active ? 'Desligar' : 'Ligar') ?><?= $action('kit_delete', $kit, 'Excluir', 'Excluir este kit? Os pedidos já feitos não mudam.') ?></div></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="studio-panel" id="kit"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $editing ? 'Editar kit' : 'Novo kit' ?></h2></header><form class="loja-gap" method="post" action="<?= $post ?>" enctype="multipart/form-data"><?= csrf_input() ?><input type="hidden" name="action" value="kit"><input type="hidden" name="id" value="<?= (int)($editing->id ?? 0) ?>">
        <div class="studio-fields-two"><label class="studio-field studio-label">Nome<input class="studio-input" name="name" maxlength="160" required value="<?= $e($editing->name ?? '') ?>"></label><label class="studio-field studio-label">Desconto (%)<input class="studio-input" name="percent" inputmode="decimal" value="<?= $editing ? $e(rtrim(Promotions::percentLabel($editing->percent), '%')) : '' ?>" placeholder="10"></label></div>
        <?php for ($i = 0; $i < $slots; $i++): ?><label class="studio-field studio-label">Produto <?= $i + 1 ?><select class="studio-select" name="products[]" <?= $i < 2 ? 'required' : '' ?>><option value=""><?= $i < 2 ? 'Escolha' : 'Nenhum' ?></option><?php foreach ($products as $product): ?><option value="<?= $product->id ?>" <?= ($picked[$i] ?? 0) === (int)$product->id ? 'selected' : '' ?>><?= $e($product->name) ?></option><?php endforeach; ?></select></label><?php endfor; ?>
        <?php if ($slots < Marketing::KIT_LIMIT): ?><p class="loja-help">Para mais produtos, salve e edite: aparece mais um campo, até <?= Marketing::KIT_LIMIT ?>.</p><?php endif; ?>
        <label class="studio-field studio-label">Descrição<textarea class="studio-input" name="description" rows="2" maxlength="500"><?= $e($editing->description ?? '') ?></textarea></label>
        <label class="studio-field studio-label">Foto (opcional)<input class="studio-input" type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
        <?php if ($editing?->image): ?><label class="studio-check"><input type="checkbox" name="remove_image" value="1">Tirar a foto atual</label><?php endif; ?>
        <p class="loja-help">O kit aparece em Kits e, como Compre junto, na página de cada produto. O cliente escolhe a cor e o tamanho de cada peça.</p>
        <div class="loja-actions"><button class="studio-btn primary"><?= $editing ? 'Salvar kit' : 'Criar kit' ?></button><?php if ($editing): ?><a class="studio-btn" href="<?= $post ?>">Cancelar</a><?php endif; ?></div></form></section>
</div>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Desconto progressivo</h2></header><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Regra</th><th>Situação</th><th class="studio-table-action"></th></tr></thead><tbody>
        <?php if (!$tiers): ?><tr><td colspan="3"><div class="studio-empty">Nenhuma regra criada.</div></td></tr><?php endif; ?>
        <?php foreach ($tiers as $tier): ?><tr><td><strong><?= $e(Promotions::rule($tier)) ?></strong></td><td><span class="loja-status <?= $tier->active ? 'active' : '' ?>"><?= $tier->active ? 'Ativa' : 'Desligada' ?></span></td><td class="studio-table-action"><div class="loja-actions"><?= $action('tier_toggle', $tier, $tier->active ? 'Desligar' : 'Ligar') ?><?= $action('tier_delete', $tier, 'Excluir', 'Excluir esta regra?') ?></div></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Nova regra</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="tier">
        <label class="studio-field studio-label">Contar por<select class="studio-select" name="kind"><option value="quantity">Quantidade de peças</option><option value="subtotal">Valor em reais</option></select></label>
        <div class="studio-fields-two"><label class="studio-field studio-label">A partir de<input class="studio-input" name="minimum" inputmode="decimal" required placeholder="3"></label><label class="studio-field studio-label">Desconto (%)<input class="studio-input" name="percent" inputmode="decimal" required placeholder="10"></label></div>
        <label class="studio-field studio-label">Onde vale<select class="studio-select" name="category_id"><option value="">Loja toda</option><?php foreach ($categories as $category): ?><option value="<?= $category->id ?>"><?= $e($category->name) ?></option><?php endforeach; ?></select></label>
        <p class="loja-help">Crie uma regra por degrau, como 2 peças com 5% e 3 peças com 10%. Vale a melhor para o cliente.</p><div><button class="studio-btn primary">Criar regra</button></div></form></section>
</div>
