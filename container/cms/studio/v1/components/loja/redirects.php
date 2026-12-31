<?php
use Source\Services\Shop\Redirects;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/enderecos');
$action = static fn(string $name, string $field, string $value, string $label, string $confirm = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $name . '"><input type="hidden" name="' . $field . '" value="' . $e($value) . '"><button class="studio-btn sm"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Configurações</p><h1 class="studio-page-title">Endereços antigos</h1><p class="studio-page-description">Leve quem chega por um link antigo para a página certa da loja nova, sem perder a visita nem a posição no Google.</p></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><form class="studio-list-filter ajax_off" method="get"><label><ion-icon name="search-outline"></ion-icon><input class="studio-input" type="search" name="q" value="<?= $e($search) ?>" placeholder="Endereço antigo ou novo" aria-label="Endereço antigo ou novo"></label></form></header>
        <div class="studio-table-wrap"><table class="studio-table loja-paths"><thead><tr><th>De</th><th>Para</th><th>Visitas</th><th class="studio-table-action"></th></tr></thead><tbody>
        <?php if (!$redirects): ?><tr><td colspan="4"><div class="studio-empty"><?= $search !== '' ? 'Nada encontrado.' : 'Nenhum endereço cadastrado.' ?></div></td></tr><?php endif; ?>
        <?php foreach ($redirects as $row): ?><tr><td><strong><?= $e($row->source) ?></strong><small><?= Redirects::KINDS[$row->kind] ?></small></td><td><?= $e($row->target) ?></td><td><?= (int)$row->hits ?><?php if ($row->last_hit_at): ?><small><?= date_fmt($row->last_hit_at, 'd/m/Y') ?></small><?php endif; ?></td><td class="studio-table-action"><?= $action('delete', 'id', (string)$row->id, 'Excluir', 'Excluir este endereço? Quem chegar por ele verá a página de não encontrado.') ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?= $pager->render('studio-pagination') ?></section>
    <div>
        <section class="studio-panel" id="novo"><header class="studio-panel-header"><h2 class="studio-panel-title">Novo endereço</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
            <label class="studio-field studio-label">Endereço antigo<input class="studio-input" name="source" maxlength="500" required value="<?= $e($source) ?>" placeholder="/camiseta-preta"></label>
            <label class="studio-field studio-label">Leva para<input class="studio-input" name="target" maxlength="500" required list="loja-paginas" placeholder="/produto/camiseta-preta"></label>
            <datalist id="loja-paginas"><option value="/">Página inicial</option><option value="/loja">Todos os produtos</option><?php foreach ($categories as $category): ?><option value="/categoria/<?= $e($category->slug) ?>"><?= $e($category->name) ?></option><?php endforeach; ?><?php foreach ($products as $product): ?><option value="<?= $e($product->path) ?>"><?= $e($product->name) ?></option><?php endforeach; ?></datalist>
            <label class="studio-field studio-label">Vale para<select class="studio-select" name="kind"><?php foreach (Redirects::KINDS as $key => $label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach; ?></select></label>
            <p class="loja-help">Só funciona quando a página antiga não existe na loja. Uma página que existe nunca é trocada.</p><div><button class="studio-btn primary">Salvar endereço</button></div></form></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Trazer uma lista</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="import">
            <label class="studio-field studio-label">Um por linha: antigo ; novo<textarea class="studio-input" name="lines" rows="5" required placeholder="/camiseta-preta ; /produto/camiseta-preta"></textarea></label><p class="loja-help">Pode colar duas colunas de uma planilha. Se uma linha tiver erro, nada é salvo.</p><div><button class="studio-btn">Salvar lista</button></div></form></section>
    </div>
</div>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Páginas procuradas que não existem</h2></header><div class="studio-table-wrap"><table class="studio-table loja-paths"><thead><tr><th>Endereço</th><th>Visitas</th><th>Última</th><th class="studio-table-action"></th></tr></thead><tbody>
    <?php if (!$missing): ?><tr><td colspan="4"><div class="studio-empty">Ninguém chegou a uma página que não existe.</div></td></tr><?php endif; ?>
    <?php foreach ($missing as $row): ?><tr><td><strong><?= $e($row->path) ?></strong></td><td><?= (int)$row->hits ?></td><td><?= date_fmt($row->last_at, 'd/m/Y H:i') ?></td><td class="studio-table-action"><div class="loja-actions"><a class="studio-btn sm" href="<?= $post ?>?antigo=<?= rawurlencode($row->path) ?>#novo">Redirecionar</a><?= $action('ignore', 'path', $row->path, 'Dispensar') ?></div></td></tr><?php endforeach; ?></tbody></table></div></section>
