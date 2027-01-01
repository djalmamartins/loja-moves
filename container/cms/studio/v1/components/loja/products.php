<?php
use Source\Services\Shop\Money;

$this->layout('layouts/studio');
$labels = ['active' => 'À venda', 'draft' => 'Rascunho', 'archived' => 'Arquivado', 'set' => 'Só no conjunto'];
$groups = [];
foreach ($sets as $set) foreach ($set->pieces as $piece) $groups[$piece->id][] = $set;
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title">Produtos</h1><p class="studio-page-description">Preço, estoque e variações de tudo o que você vende.</p></div><div class="loja-actions"><a class="studio-btn" href="<?= url('/painel/loja/produtos/lote') . htmlspecialchars(($query = http_build_query(array_filter(['q' => $search, 'situacao' => $status]))) ? "?{$query}" : '') ?>"><ion-icon name="layers-outline"></ion-icon>Alterar vários</a><a class="studio-btn" href="<?= url('/painel/loja/produto?conjunto=novo') ?>"><ion-icon name="link-outline"></ion-icon>Novo conjunto</a><a class="studio-btn primary" href="<?= url('/painel/loja/produto') ?>"><ion-icon name="add-outline"></ion-icon>Novo produto</a></div></section>
<section class="studio-panel"><header class="studio-panel-header"><form class="studio-list-filter ajax_off" method="get"><label><ion-icon name="search-outline"></ion-icon><input class="studio-input" type="search" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Nome, SKU ou código de barras"></label>
    <select class="studio-select" name="status" aria-label="Situação" onchange="this.form.submit()"><option value="">Todas as situações</option><?php foreach ($labels as $key => $label): ?><option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select><button class="studio-btn">Buscar</button></form></header>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Produto</th><th>Preço</th><th>Disponível</th><th>Situação</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php if (!$products): ?><tr><td colspan="5"><div class="studio-empty"><?= $search || $status ? 'Nada encontrado com esse filtro.' : 'Cadastre o primeiro produto da loja.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($products as $item): ?><tr>
        <td><div class="loja-item"><?php if ($item->image): ?><img class="loja-thumb" src="<?= image($item->image, 120, 120) ?>" alt=""><?php else: ?><span class="loja-thumb"></span><?php endif; ?><span><a href="<?= url("/painel/loja/produto/{$item->id}") ?>"><strong><?= htmlspecialchars((string)$item->name) ?></strong></a><small><?= (int)$item->variants ?> variação(ões)<?php foreach (array_slice($groups[$item->id] ?? [], 0, 2) as $i => $set): ?><?= $i ? ', ' : ' · Conjunto: ' ?><a href="<?= url("/painel/loja/produto/{$set->pieces[0]->id}?conjunto={$set->id}") ?>"><?= htmlspecialchars($set->name) ?></a><?php endforeach; ?><?= count($groups[$item->id] ?? []) > 2 ? ' e mais ' . (count($groups[$item->id]) - 2) : '' ?></small></span></div></td>
        <td><?= Money::format(Money::cents($item->price_min)) ?><?php if ($item->price_max > $item->price_min): ?><small>até <?= Money::format(Money::cents($item->price_max)) ?></small><?php endif; ?></td>
        <td><?= (int)$item->available ?></td><td><span class="loja-status <?= $item->status ?>"><?= $labels[$item->status] ?></span></td>
        <td class="studio-table-action"><div class="studio-row-actions"><?php if ($item->status === 'active'): ?><a href="<?= url("/produto/{$item->slug}") ?>" target="_blank" title="Ver na loja"><ion-icon name="open-outline"></ion-icon></a><?php endif; ?><a href="<?= url("/painel/loja/produto/{$item->id}") ?>" title="Editar"><ion-icon name="create-outline"></ion-icon></a></div></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?></section>
