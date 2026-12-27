<?php
$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$custom = $menus['items'] !== null;
$columns = array_pad($menus['footer'], 3, ['title' => '', 'items' => []]);
$rows = function (string $name, array $items, int $limit): void { ?>
    <ul class="cms-rows" data-rows data-limit="<?= $limit ?>"><?php foreach ($items as $i => $item) $this->insert('components/site/partials/menu-item', compact('name', 'i', 'item')); ?></ul>
    <template><?php $this->insert('components/site/partials/menu-item', ['name' => $name, 'i' => '__i__', 'item' => []]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon>Adicionar item</button>
<?php };
?>
<section class="studio-page-header"><div><p class="studio-eyebrow"><?= \Source\Services\Sites\Modules::say('Loja virtual') ?></p><h1 class="studio-page-title">Menus</h1><p class="studio-page-description">Os caminhos do topo e do rodapé. Escolha um destino da lista ou escreva o endereço.</p></div><div class="studio-page-actions"><a class="studio-btn" href="<?= url('/') ?>" target="_blank"><ion-icon name="open-outline"></ion-icon>Ver a loja</a></div></section>
<form class="cms-form" method="post" action="<?= url('/painel/site/menus') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
<section class="studio-panel"><header><div><h2>Modelo do menu</h2></div><a class="studio-btn sm" href="<?= url('/painel/site/menus/previa') ?>" target="_blank" rel="noopener"><ion-icon name="open-outline"></ion-icon>Ver o menu grande</a></header><div class="cms-block__body">
    <label class="studio-check"><input type="radio" name="style" value="simple" <?= $menus['style'] === 'mega' ? '' : 'checked' ?>><span>Ao lado do logo<small>Os itens numa linha, com submenus. Bom para poucas categorias.</small></span></label>
    <label class="studio-check"><input type="radio" name="style" value="mega" <?= $menus['style'] === 'mega' ? 'checked' : '' ?>><span>Menu grande<small>Uma barra com "Todas as categorias", que abre um painel com fotos, subcategorias, marcas e banner. Os itens do menu do topo viram links ao lado.</small></span></label>
    <p class="cms-hint">As fotos e as subcategorias vêm de <a href="<?= url('/painel/loja/categorias') ?>">Categorias</a>, e o banner, de <a href="<?= url('/painel/slides') ?>">Banners</a>. Para ter colunas, crie subcategorias dentro de subcategorias.</p>
</div></section>
<section class="studio-panel"><header><div><h2>Menu do topo</h2><p>Aparece em todas as páginas. Um item pode abrir um submenu com até <?= \Source\Services\Shop\Site::SUBITEMS ?> itens.</p></div></header><div class="cms-block__body">
    <div class="cms-choice"><label class="studio-check"><input type="radio" name="header_mode" value="auto" data-menu-mode <?= $custom ? '' : 'checked' ?>>Automático: categorias e subcategorias, marcas, kits e ofertas</label><label class="studio-check"><input type="radio" name="header_mode" value="custom" data-menu-mode <?= $custom ? 'checked' : '' ?>>Escolher os itens</label></div>
    <div data-menu-custom <?= $custom ? '' : 'hidden' ?>><ul class="cms-rows cms-menu" data-rows data-limit="<?= \Source\Services\Shop\Site::ITEMS ?>"><?php foreach ($menus['items'] ?? $automatic as $i => $item) $this->insert('components/site/partials/menu-group', compact('i', 'item')); ?></ul>
        <template><?php $this->insert('components/site/partials/menu-group', ['i' => '__i__', 'item' => []]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon>Adicionar item</button></div>
</div></section>
<?php foreach ($columns as $n => $column): ?><section class="studio-panel"><header><div><h2>Rodapé, coluna <?= $n + 1 ?></h2><p>Uma coluna sem itens não aparece.</p></div></header><div class="cms-block__body">
    <label class="studio-field studio-label cms-short">Título da coluna<input class="studio-input" name="footer[<?= $n ?>][title]" maxlength="40" value="<?= $e($column['title']) ?>"></label>
    <?php $rows("footer[{$n}][items]", $column['items'], 10) ?>
</div></section><?php endforeach; ?>
<?php $this->insert('components/site/partials/destinations', ['destinations' => $destinations]) ?>
<div class="cms-save"><?php if ($customized): ?><button class="studio-btn" name="action" value="reset" formnovalidate data-confirm-submit="Voltar os menus ao padrão da loja?">Voltar ao padrão</button><?php endif; ?><button class="studio-btn primary">Salvar menus</button></div>
</form>
