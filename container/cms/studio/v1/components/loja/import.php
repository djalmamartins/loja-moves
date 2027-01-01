<?php
use Source\Services\Shop\Import\Formats;
use Source\Services\Shop\Import\Imports;
use Source\Services\Shop\Money;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$many = static fn($n): string => number_format((int)$n, 0, ',', '.');
$count = static fn(int $n, string $one, string $more): string => $many($n) . ' ' . ($n === 1 ? $one : $more);
$page = url("/painel/loja/importar/{$import->id}");
$status = $import->status;
$people = $import->kind === 'contacts';
$choices = $import->choices;
$working = in_array($status, ['running', 'undoing'], true);
$button = static fn(string $action, string $label, string $confirm = '', string $class = ''): string => '<form method="post" action="' . $page . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $action . '"><button class="studio-btn ' . $class . '"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
$done = (int)($progress->states['done'] ?? 0);
$failed = (int)($progress->states['failed'] ?? 0);
$out = (int)($progress->states['skipped'] ?? 0) + (int)($progress->states['kept'] ?? 0);
$undo = $people ? 'Tirar de Contatos quem entrou por esta planilha?' : 'Desfazer esta importação? Produtos que já tiveram pedido ou que você mudou depois continuam na loja.';
?>
<section class="studio-page-header"><div class="import-name"><p class="studio-eyebrow"><a href="<?= url('/painel/loja/importar') ?>">Trazer de outra loja</a></p><h1 class="studio-page-title"><?= $e($import->file_name) ?></h1><p class="studio-page-description"><?= $people ? 'Contatos' : 'Produtos' ?> · <?= $e(Formats::PLATFORMS[$import->platform] ?? '') ?> · enviada em <?= date_fmt($import->created_at, 'd/m/Y H:i') ?></p></div>
    <div class="loja-actions"><?= $status === 'review' ? $button('discard', 'Descartar', 'Descartar esta planilha? Nada dela entrou na loja.') : '' ?><?= $status === 'done' && $done ? $button('undo', 'Desfazer', $undo) : '' ?></div></section>

<?php if ($working): ?>
<section class="studio-panel import-work" data-import-progress="<?= $page ?>?andamento=1" data-status="<?= $status ?>"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= $status === 'running' ? 'Importando' : 'Desfazendo' ?></h2><p class="loja-help">Pode fechar esta página: o trabalho continua sozinho.</p></div><?= $status === 'running' ? $button('stop', 'Parar', 'Parar agora? O que já entrou continua na loja.') : '' ?></header>
    <div class="import-bar"><progress max="<?= max(1, $progress->total + $progress->photos) ?>" value="<?= $progress->total + $progress->photos - $progress->left - $progress->photos_left ?>" aria-label="Andamento"></progress></div>
    <p class="import-status" data-import-text role="status"><?= $status === 'running' ? $many($progress->total - $progress->left) . ' de ' . $many($progress->total) . ($people ? ' contatos' : ' produtos') . ($progress->photos ? ' · ' . $many($progress->photos - $progress->photos_left) . ' de ' . $many($progress->photos) . ' fotos' : '') : 'Faltam ' . $many($progress->left) ?></p>
    <?php if ($progress->stuck): ?><div class="loja-note import-stuck"><span>O trabalho parou no meio.</span><?= $button('resume', 'Continuar', '', 'sm') ?></div><?php endif; ?></section>
<?php elseif ($status !== 'review'): ?>
<section class="loja-kpis">
    <div><span><?= $status === 'undone' ? 'Desfeitos' : 'Entraram' ?></span><strong><?= $many($status === 'undone' ? ($progress->states['undone'] ?? 0) : $done) ?></strong></div>
    <div><span><?= $status === 'undone' ? 'Continuam na loja' : 'Ficaram de fora' ?></span><strong><?= $many($out) ?></strong><small><?= $status === 'undone' ? 'Veja o motivo na lista' : 'Já estavam na loja' ?></small></div>
    <div><span>Não entraram</span><strong><?= $many($failed + (int)($progress->states['blocked'] ?? 0)) ?></strong><small>Veja o motivo na lista</small></div>
    <?php if (!$people): ?><div><span>Fotos</span><strong><?= $many($progress->photos - $progress->photos_failed) ?></strong><small><?= $progress->photos_failed ? $count($progress->photos_failed, 'não veio', 'não vieram') : 'Nenhuma falhou' ?></small></div><?php endif; ?>
</section>
<?php if ($status === 'done' && ($drafts || $failed || $progress->photos_failed)): ?><section class="studio-panel import-next">
    <?php if ($drafts): ?><div><p><strong><?= $count($drafts, 'produto está', 'produtos estão') ?> em rascunho.</strong> Confira alguns antes de mostrar na loja.</p><?= $button('publish', 'Colocar à venda', "Colocar à venda " . $count($drafts, 'produto', 'produtos') . '?', 'primary') ?></div><?php endif; ?>
    <?php if ($failed || $progress->photos_failed): ?><div><p><?= implode(' e ', array_filter([$failed ? $count($failed, 'item não entrou', 'itens não entraram') : '', $progress->photos_failed ? $count($progress->photos_failed, 'foto não veio', 'fotos não vieram') : ''])) ?>.</p><?= $button('retry', 'Tentar de novo') ?></div><?php endif; ?>
</section><?php endif; ?>
<?php elseif ($missing): ?>
<p class="loja-note">Não reconheci a coluna de <strong><?= $e(mb_strtolower(implode(' nem a de ', $missing))) ?></strong>. Diga abaixo qual é, e a planilha é lida de novo.</p>
<?php else: ?>
<?php $new = $summary->ready - $summary->known; ?><section class="loja-kpis">
    <div><span><?= $people ? 'Contatos prontos' : 'Produtos novos' ?></span><strong><?= $many($new) ?></strong><small><?= $people ? 'de ' . $many($summary->items) . ' na planilha' : $count($summary->variants, 'variação nova', 'variações novas') ?></small></div>
    <?php if (!$people): ?><div><span>Já na loja</span><strong><?= $many($summary->known) ?></strong><small>Pelo SKU ou por outra planilha</small></div><?php endif; ?>
    <div><span>Com aviso</span><strong><?= $many($summary->warned) ?></strong><small>Entram mesmo assim</small></div>
    <div><span>Com erro</span><strong><?= $many($summary->blocked) ?></strong><small>Não entram</small></div>
</section>
<?php if ($summary->ready): ?>
<form class="loja-cols" method="post" action="<?= $page ?>"><?= csrf_input() ?><input type="hidden" name="action" value="run">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Como trazer</h2></header><div class="loja-gap import-how">
    <?php if ($people): ?>
        <p>Entram só os contatos que a planilha marca como autorizados. Quem já está em Contatos não muda, e nenhum e-mail é enviado agora.</p>
        <label class="studio-check"><input type="checkbox" name="declared" value="1" required><span>Declaro que estas pessoas autorizaram receber ofertas desta loja e que posso usar a lista.<small>A declaração fica guardada com o seu nome. Trocar só de plataforma mantém a autorização; lista comprada ou de outra empresa, não.</small></span></label>
    <?php else: ?>
        <?php if ($new): ?><fieldset><legend class="studio-label">Produtos novos</legend><div class="import-choices">
            <label class="studio-check"><input type="radio" name="visibility" value="draft" checked><span>Entram como rascunho<small>Ninguém vê até você colocar à venda.</small></span></label>
            <label class="studio-check"><input type="radio" name="visibility" value="file"><span>Entram como estavam<small>Os visíveis vão direto para a loja<?= $summary->draft ? '; ' . $count($summary->draft, 'escondido fica', 'escondidos ficam') . ' em rascunho' : '' ?>.</small></span></label></div></fieldset><?php endif; ?>
        <?php if ($summary->known): ?><fieldset><legend class="studio-label">Produtos que já estão na loja</legend><div class="import-choices">
            <label class="studio-check"><input type="radio" name="existing" value="skip" checked><span>Não mexer<small>Ficam como estão.</small></span></label>
            <label class="studio-check"><input type="radio" name="existing" value="update"><span>Atualizar preço e estoque<small>Só das variações com o mesmo SKU. Nome, texto e fotos não mudam.</small></span></label></div></fieldset><?php endif; ?>
        <?php if ($choices['options']): $known = array_keys(Store::profile('options', [])); ?><fieldset><legend class="studio-label">Nome das variações aqui na loja</legend><div class="loja-filters">
            <?php foreach ($choices['options'] as $name => $target): ?><label><?= $e($name) ?><select class="studio-select" name="options[<?= bin2hex((string)$name) ?>]"><?php foreach ($known as $own): ?><option <?= $own === $target ? 'selected' : '' ?>><?= $e($own) ?></option><?php endforeach; ?><?php if (!in_array((string)$name, $known, true)): ?><option value="<?= $e($name) ?>" <?= (string)$name === $target ? 'selected' : '' ?>>Criar <?= $e($name) ?></option><?php endif; ?></select></label><?php endforeach; ?></div></fieldset><?php endif; ?>
        <div class="loja-filters">
            <?php if ($summary->unlimited): ?><label>Estoque sem controle<input class="studio-input" name="unlimited" type="number" min="0" max="1000000" value="<?= (int)$choices['unlimited'] ?>"></label><?php endif; ?>
            <?php if ($new): ?><label>Começo do endereço antigo<input class="studio-input" name="old_path" maxlength="100" value="<?= $e($choices['old_path']) ?>" placeholder="/produtos/"></label><?php endif; ?></div>
        <?php if ($summary->unlimited): ?><p class="loja-help"><?= $count($summary->unlimited, 'variação não tinha', 'variações não tinham') ?> controle de estoque. Aqui toda peça tem quantidade: com 0, aparece como esgotada.</p><?php endif; ?>
        <?php if ($new): ?><p class="loja-help">Com o começo do endereço, quem chegar por um link antigo do Google cai no produto certo. Confira abrindo um produto na loja antiga. Em branco, só usa os endereços que vierem na planilha.</p><?php endif; ?>
    <?php endif; ?>
        <div><button class="studio-btn primary"><?= $people ? 'Trazer ' . $count($summary->ready, 'contato', 'contatos') : 'Começar a importar' ?></button></div></div></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Confira antes</h2><?php if ($problems): ?><a class="studio-btn sm" href="<?= $page ?>/avisos.csv">Baixar avisos</a><?php endif; ?></header>
        <ul class="loja-list import-notes">
            <?php if (!$people && $summary->room !== null && $new > $summary->room): ?><li class="is-bad"><span>Seu plano tem lugar para mais <?= $count($summary->room, 'produto', 'produtos') ?>. Os outros não entram, mas dá para tentar de novo depois de mudar de plano.</span></li><?php endif; ?>
            <?php if (!$people): ?>
            <li><span><?= $summary->photos ? $count($summary->photos, 'foto será copiada', 'fotos serão copiadas') . ' da loja antiga. Não feche a loja antiga antes de terminar.' : 'Esta planilha não traz fotos. Elas precisam ser colocadas em cada produto.' ?></span></li>
            <?php if ($summary->categories): ?><li><span><?= $count(count($summary->categories), 'categoria será criada', 'categorias serão criadas') ?><small><?= $e(implode(', ', array_slice($summary->categories, 0, 8))) ?><?= count($summary->categories) > 8 ? ' e mais ' . (count($summary->categories) - 8) : '' ?>. Só aparece no menu quando tiver produto à venda.</small></span></li><?php endif; ?>
            <?php endif; ?>
            <?php foreach (array_slice($problems, 0, 10, true) as $key => $times): [$type, $text] = explode('|', $key, 2); ?><li class="<?= $type === 'erro' ? 'is-bad' : 'is-warn' ?>"><span><?= $e($text) ?></span><b><?= $many($times) ?></b></li><?php endforeach; ?>
        </ul></section>
</form>
<?php else: ?><p class="loja-note">Nada desta planilha pode entrar. Veja os motivos na lista, corrija e envie de novo.</p><?php endif; ?>
<?php endif; ?>

<?php if ($status === 'review'): ?>
<section class="studio-panel"><details class="loja-details" <?= $missing ? 'open' : '' ?>><summary>Colunas da planilha: <?= count($import->mapping) ?> de <?= count($import->header) ?> reconhecidas</summary>
    <form class="loja-gap" method="post" action="<?= $page ?>"><?= csrf_input() ?><input type="hidden" name="action" value="map">
        <div class="loja-filters"><label>Plataforma<select class="studio-select" name="platform"><?php foreach (Formats::PLATFORMS as $key => $label): ?><option value="<?= $key ?>" <?= $key === $import->platform ? 'selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?></select></label>
            <?php if (!$people): ?><label>Peso está em<select class="studio-select" name="weight_unit"><?php foreach (['' => 'Como o arquivo diz', 'kg' => 'Quilos', 'g' => 'Gramas', 'lbs' => 'Libras', 'oz' => 'Onças'] as $key => $label): ?><option value="<?= $key ?>" <?= $key === $choices['weight_unit'] ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label><?php endif; ?></div>
        <div class="loja-filters import-map"><?php foreach ($import->header as $column => $title): if ($title === '') continue; ?><label><span title="<?= $e($title) ?>"><?= $e($title) ?></span><select class="studio-select" name="map[<?= (int)$column ?>]"><option value="">Não trazer</option><?php foreach (Formats::fields($import->kind) as $key => $label): ?><option value="<?= $key ?>" <?= ($import->mapping[$column] ?? '') === $key ? 'selected' : '' ?>><?= $e($label) ?></option><?php endforeach; ?></select></label><?php endforeach; ?></div>
        <div><button class="studio-btn">Ler de novo</button></div></form></details></section>
<?php endif; ?>

<?php if (!$missing): ?>
<nav class="studio-tabs" aria-label="Filtro"><?php foreach ($filters as $key => $label): ?><a class="<?= $key === $filter ? 'active' : '' ?>" <?= $key === $filter ? 'aria-current="page"' : '' ?> href="<?= $page . ($key === '' ? '' : "?ver={$key}") ?>"><?= $label ?></a><?php endforeach; ?></nav>
<section class="studio-panel">
    <div class="studio-table-wrap"><table class="studio-table import-items"><thead><tr><th>Linha</th><th><?= $people ? 'Contato' : 'Produto' ?></th><?php if (!$people): ?><th>Preço</th><th>Estoque</th><th>Fotos</th><?php endif; ?><th>Situação</th></tr></thead><tbody>
    <?php if (!$items): ?><tr><td colspan="6"><div class="studio-empty">Nada com este filtro.</div></td></tr><?php endif; ?>
    <?php foreach ($items as $item): $data = json_decode((string)$item->data, true) ?: []; $variants = $data['variants'] ?? []; $prices = array_filter(array_column($variants, 'price')); $texts = array_values(array_column(json_decode((string)$item->problems, true) ?: [], null, 2)); $link = $item->state !== 'undone' ? ($item->target_id ?? $item->known_id) : null; ?>
        <tr><td><?= (int)$item->line ?></td><td class="import-name"><?php if ($link && !$people): ?><a href="<?= url("/painel/loja/produto/{$link}") ?>"><strong><?= $e($item->name ?: 'Sem nome') ?></strong></a><?php else: ?><strong><?= $e($item->name ?: 'Sem nome') ?></strong><?php endif; ?><?php if (!$people): ?><small><?= $e(implode(' · ', array_filter([count($variants) > 1 ? count($variants) . ' variações' : ($variants[0]['sku'] ?? ''), implode(', ', array_map(static fn(array $path): string => implode(' > ', $path), $data['categories'] ?? []))]))) ?></small><?php endif; ?></td>
        <?php if (!$people): ?><td class="import-price"><?= $prices ? Money::format(min($prices)) : '' ?><?php if ($prices && max($prices) > min($prices)): ?><small>até <?= Money::format(max($prices)) ?></small><?php endif; ?></td><td><?= $many(array_sum(array_column($variants, 'stock'))) ?></td><td><?= count($data['photos'] ?? []) ?></td><?php endif; ?>
        <td class="import-state"><span class="loja-status <?= ['ready' => $item->known_id ? 'set' : 'active', 'blocked' => 'error', 'done' => 'active', 'failed' => 'error'][$item->state] ?? 'archived' ?>"><?= $item->state === 'ready' && $item->known_id ? 'Já na loja' : Imports::STATES[$item->state] ?></span><?php foreach (array_slice($item->note !== null ? [['', 0, $item->note]] : $texts, 0, 3) as $text): ?><small><?= $e($text[2]) ?></small><?php endforeach; ?><?= $item->note === null && count($texts) > 3 ? '<small>e mais ' . (count($texts) - 3) . '</small>' : '' ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $pager->render('studio-pagination') ?><?php if ($status !== 'review'): ?><p class="loja-help"><a href="<?= $page ?>/avisos.csv">Baixar todos os avisos em planilha</a></p><?php endif; ?></section>
<?php endif; ?>
<?php $this->start('scripts') ?><script src="<?= themeStudio('/assets/js/import.js', 'default') . '?v=' . filemtime(dirname(__DIR__, 2) . '/assets/js/import.js') ?>" defer></script><?php $this->stop() ?>
