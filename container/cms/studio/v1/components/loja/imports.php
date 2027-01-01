<?php
use Source\Services\Shop\Import\Formats;
use Source\Services\Shop\Import\Imports;
use Source\Services\Shop\Import\Sheet;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$page = url('/painel/loja/importar');
$states = ['review' => ['pending', 'Falta conferir'], 'running' => ['pending', 'Importando'], 'done' => ['active', 'Pronta'], 'undoing' => ['pending', 'Desfazendo'], 'undone' => ['archived', 'Desfeita']];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title">Trazer de outra loja</h1><p class="studio-page-description">Envie a planilha exportada da sua loja atual. Nada entra antes de você conferir, e dá para desfazer.</p></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Enviar a planilha</h2></header>
        <form class="loja-gap import-send" data-import-send data-piece="<?= Imports::PIECE ?>" data-max="<?= Sheet::MAX_BYTES ?>" action="<?= $page ?>/envio" method="post"><?= csrf_input() ?>
            <?php if ($contacts): ?><fieldset><legend class="studio-label">O que há nela</legend><div class="import-choices">
                <label class="studio-check"><input type="radio" name="kind" value="products" checked><span>Produtos<small>Com variações, categorias, preços, estoque e fotos.</small></span></label>
                <label class="studio-check"><input type="radio" name="kind" value="contacts"><span>Contatos<small>Só quem aceitou receber ofertas. Senha, CPF e endereço nunca são lidos.</small></span></label></div></fieldset><?php else: ?><input type="hidden" name="kind" value="products"><?php endif; ?>
            <div class="import-drop" data-import-drop>
                <label class="studio-btn primary"><input type="file" accept=".csv,.xlsx,.txt" data-import-file><ion-icon name="cloud-upload-outline"></ion-icon><span>Escolher a planilha</span></label>
                <p class="loja-help">CSV ou XLSX, até 20 MB e 30 mil linhas. Também dá para arrastar o arquivo até aqui.</p>
                <div class="import-bar" data-import-bar hidden><progress max="100" value="0" aria-label="Envio da planilha"></progress></div>
                <p class="import-status" data-import-status role="status"></p>
            </div>
        </form></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">De onde você vem</h2></header>
        <ul class="loja-list">
            <?php foreach (['Nuvemshop' => 'Produtos > Exportar. As fotos não vêm na planilha deles.', 'Shopify' => 'Produtos > Exportar > CSV.', 'WooCommerce' => 'Produtos > Exportar, com todas as colunas.', 'Loja Integrada' => 'Exportar produtos, em XLSX.', 'Tray' => 'Exportar produtos.'] as $name => $how): ?><li><span><strong><?= $name ?></strong><small><?= $how ?></small></span></li><?php endforeach; ?>
            <li><span><strong>Outra plataforma ou planilha sua</strong><small>Use o nosso modelo: <a href="<?= $page ?>/modelo.xlsx">baixar em Excel</a> ou <a href="<?= $page ?>/modelo.csv">em CSV</a>.</small></span></li>
        </ul></section>
</div>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Planilhas enviadas</h2></header>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Arquivo</th><th>Itens</th><th>Entraram</th><th>Situação</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php $shown = 0; foreach ($history as $row): if ($row->kind === 'contacts' && !$contacts) continue; $shown++; ?><tr><td class="import-name"><a href="<?= $page . '/' . $row->id ?>"><strong><?= $e($row->file_name) ?></strong></a><small><?= $e(implode(' · ', array_filter([$row->kind === 'contacts' ? 'Contatos' : 'Produtos', Formats::PLATFORMS[$row->platform] ?? '', date_fmt($row->created_at, 'd/m/Y H:i'), trim((string)$row->author)]))) ?></small></td>
        <td><?= number_format((int)$row->items, 0, ',', '.') ?></td><td><?= number_format((int)$row->done, 0, ',', '.') ?></td><td><span class="loja-status <?= $states[$row->status][0] ?>"><?= $states[$row->status][1] ?></span></td>
        <td class="studio-table-action"><a class="studio-btn sm" href="<?= $page . '/' . $row->id ?>">Abrir</a></td></tr><?php endforeach; ?>
    <?php if (!$shown): ?><tr><td colspan="5"><div class="studio-empty">As planilhas enviadas aparecem aqui.</div></td></tr><?php endif; ?></tbody></table></div></section>
<?php $this->start('scripts') ?><script src="<?= themeStudio('/assets/js/import.js', 'default') . '?v=' . filemtime(dirname(__DIR__, 2) . '/assets/js/import.js') ?>" defer></script><?php $this->stop() ?>
