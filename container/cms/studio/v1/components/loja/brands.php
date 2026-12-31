<?php
use Source\Services\Shop\Site;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title">Marcas</h1><p class="studio-page-description">Como cada marca aparece na página Marcas da loja.</p></div><a class="studio-btn" href="<?= url('/marcas') ?>" target="_blank" rel="noopener"><ion-icon name="open-outline"></ion-icon>Ver na loja</a></section>
<div class="loja-cols">
    <section class="studio-panel"><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Marca</th><th>Produtos</th><th>Imagem</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
        <?php if (!$brands): ?><tr><td colspan="4"><div class="studio-empty">Nenhum produto à venda tem marca.</div></td></tr><?php endif; ?>
        <?php foreach ($brands as $brand): ?><tr><td><strong><?= $e($brand->brand) ?></strong><small><?= $e($brand->text) ?></small></td><td><?= (int)$brand->products ?></td><td><span class="loja-status <?= $brand->image !== '' ? 'active' : '' ?>"><?= $brand->image !== '' ? 'Própria' : 'Dos produtos' ?></span></td>
            <td class="studio-table-action"><div class="studio-row-actions"><a href="?<?= $e(http_build_query(['editar' => $brand->brand])) ?>" title="Editar"><ion-icon name="create-outline"></ion-icon></a></div></td></tr><?php endforeach; ?>
    </tbody></table></div></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $editing ? $e($editing->brand) : 'Nova marca' ?></h2></header>
        <?php if (!$editing): ?><p class="cms-hint loja-gap">Uma marca aparece aqui quando um produto à venda usa o nome dela no campo Marca. <a href="<?= url('/painel/loja/produtos') ?>">Abrir os produtos</a></p><?php else: ?>
        <form class="loja-gap" method="post" enctype="multipart/form-data" action="<?= url('/painel/loja/marcas') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save"><input type="hidden" name="brand" value="<?= $e($editing->brand) ?>">
            <div><p class="cms-label">Imagem, 1200 × 800 pixels</p><?php $this->insert('components/site/partials/picture', ['id' => 'marca-imagem', 'name' => 'library_image', 'file' => 'image', 'value' => '', 'src' => $editing->image === '' ? '' : Site::picture($editing->image, 600, 400)]) ?><?php if ($editing->image !== ''): ?><label class="studio-check"><input type="checkbox" name="remove_image" value="1">Tirar a imagem e usar as fotos dos produtos</label><?php endif; ?></div>
            <label class="studio-field studio-label">Frase<input class="studio-input" name="text" maxlength="160" value="<?= $e($editing->text) ?>" placeholder="Vazio não mostra"></label>
            <label class="studio-field studio-label">Ordem<input class="studio-input" type="number" name="position" min="0" max="999" value="<?= $editing->position ?: '' ?>" placeholder="Vazio fica depois, em ordem alfabética"></label>
            <div class="loja-actions"><button class="studio-btn primary">Salvar marca</button><a class="studio-btn" href="<?= url('/painel/loja/marcas') ?>">Cancelar</a></div></form><?php endif; ?></section>
</div>
