<?php
use Source\Services\Shop\BulkEdit;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Money;

$this->layout('layouts/studio');
$e = static fn(?string $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/produtos/lote');
$picked = array_filter(['q' => $filters['q'], 'categoria' => $filters['category'], 'marca' => $filters['brand'], 'situacao' => $filters['status'], 'de' => $filters['min'] ? Money::decimal($filters['min']) : '', 'ate' => $filters['max'] ? Money::decimal($filters['max']) : '']);
$options = static function (array $list, string|int $current) use ($e): string {
    $html = '';
    foreach ($list as $value => $label) {
        $html .= '<option value="' . $e((string)$value) . '"' . ((string)$value === (string)$current ? ' selected' : '') . '>' . $e($label) . '</option>';
    }
    return $html;
};
$typed = static fn(?string $value): string => $value === null ? '' : number_format((float)$value, 2, ',', '');
$categoryList = array_column($categories, 'name', 'id');
$fields = ['price' => 'Preço', 'compare_at' => 'Preço antigo', 'cost' => 'Custo', 'stock' => 'Estoque', 'status' => 'Situação'];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title">Alterar vários produtos</h1><p class="studio-page-description">Mude preço, estoque, situação ou categoria de uma vez. Dá para desfazer depois.</p></div><a class="studio-btn" href="<?= url('/painel/loja/produtos') ?>">Voltar aos produtos</a></section>
<nav class="studio-tabs" aria-label="Forma de alterar"><a class="<?= $grid ? '' : 'active' ?>" href="<?= $e($page . '?' . http_build_query($picked)) ?>"><ion-icon name="options-outline"></ion-icon>Por regra</a><a class="<?= $grid ? 'active' : '' ?>" href="<?= $e($page . '?' . http_build_query($picked + ['aba' => 'lista'])) ?>"><ion-icon name="layers-outline"></ion-icon>Direto na lista</a></nav>
<?php if ($error): ?><p class="loja-note" role="alert"><?= $e($error) ?></p><?php endif; ?>
<form class="studio-panel loja-gap ajax_off" method="get" action="<?= $page ?>">
    <?php if ($grid): ?><input type="hidden" name="aba" value="lista"><?php else: ?><input type="hidden" name="conferir" value="1"><?php endif; ?>
    <h2 class="studio-panel-title"><?= $grid ? 'Quais produtos' : '1. Quais produtos' ?></h2>
    <div class="loja-filters">
        <label>Nome, SKU ou código de barras<input class="studio-input" type="search" name="q" value="<?= $e($filters['q']) ?>"></label>
        <label>Categoria<select class="studio-select" name="categoria"><option value="">Todas</option><?= $options($categoryList, $filters['category']) ?></select></label>
        <?php if ($brands): ?><label>Marca<select class="studio-select" name="marca"><option value="">Todas</option><?= $options(array_combine($brands, $brands), $filters['brand']) ?></select></label><?php endif; ?>
        <label>Situação<select class="studio-select" name="situacao"><option value="">Todas</option><?= $options(BulkEdit::STATUS, $filters['status']) ?></select></label>
        <label>Preço a partir de<input class="studio-input" name="de" inputmode="decimal" value="<?= $filters['min'] ? $typed(Money::decimal($filters['min'])) : '' ?>"></label>
        <label>Preço até<input class="studio-input" name="ate" inputmode="decimal" value="<?= $filters['max'] ? $typed(Money::decimal($filters['max'])) : '' ?>"></label>
    </div>
    <?php if ($grid): ?><div class="loja-actions"><button class="studio-btn">Filtrar</button></div><?php else: ?>
    <h2 class="studio-panel-title">2. O que mudar</h2>
    <div class="loja-filters loja-rule">
        <label>Mudança<select class="studio-select" name="action"><?= $options(BulkEdit::ACTIONS, $rule['action'] ?: 'price') ?></select></label>
        <label class="for-price">Aumentar ou diminuir<select class="studio-select" name="direction"><?= $options(['up' => 'Aumentar', 'down' => 'Diminuir'], $rule['direction']) ?></select></label>
        <label class="for-price for-sale">Quanto<input class="studio-input" name="amount" inputmode="decimal" value="<?= $e($rule['amount']) ?>" placeholder="10"></label>
        <label class="for-price">Em<select class="studio-select" name="unit"><?= $options(['percent' => 'Por cento (%)', 'money' => 'Reais (R$)'], $rule['unit']) ?></select></label>
        <label class="for-price">A partir do<select class="studio-select" name="base"><?= $options(['price' => 'Preço de venda atual', 'cost' => 'Custo'], $rule['base']) ?></select></label>
        <label class="for-price for-sale">Centavos<select class="studio-select" name="rounding"><?= $options(BulkEdit::ROUNDING, $rule['rounding']) ?></select></label>
        <label class="for-stock">Como<select class="studio-select" name="mode"><?= $options(['set' => 'Deixar igual a', 'add' => 'Somar', 'remove' => 'Tirar'], $rule['mode']) ?></select></label>
        <label class="for-stock">Quantidade<input class="studio-input" name="quantity" inputmode="numeric" value="<?= $e($rule['quantity']) ?>"></label>
        <label class="for-status">Nova situação<select class="studio-select" name="status_to"><?= $options(array_diff_key(BulkEdit::STATUS, ['set' => 1]), $rule['status_to']) ?></select></label>
        <label class="for-category">Categoria<select class="studio-select" name="category_to"><?= $options($categoryList, $rule['category_to']) ?></select></label>
    </div>
    <p class="loja-help for-sale-help">O desconto parte do preço cheio, que fica riscado na loja. Para voltar, use Encerrar promoção.</p>
    <p class="loja-help">O preço dos anúncios do Mercado Livre não muda por aqui: ele é definido em cada anúncio.</p>
    <div class="loja-actions"><button class="studio-btn primary">Conferir antes de aplicar</button></div><?php endif; ?>
</form>
<?php if ($changes !== null && !$error): ?>
<form class="studio-panel" method="post" action="<?= $page ?>" id="conferencia"><?= csrf_input() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="rule" value="<?= $e($query) ?>"><input type="hidden" name="seen" value="<?= $seen ?>">
    <header class="studio-panel-header"><div><h2 class="studio-panel-title">3. Confira: <?= $e($label) ?></h2><p class="loja-help"><?= count($changes) ?> item(ns) vão mudar, de <?= $found ?> variação(ões) encontrada(s).<?= count($changes) > $preview ? " A lista mostra os {$preview} primeiros; a mudança vale para todos." : '' ?><?= $rule['base'] === 'cost' && $rule['action'] === 'price' ? ' Variações sem custo cadastrado ficam de fora.' : '' ?></p></div><?php if ($changes): ?><button class="studio-btn primary">Aplicar mudança</button><?php endif; ?></header>
    <?php if (!$changes): ?><div class="studio-empty"><?= $found ? 'Todos os produtos encontrados já estão assim.' : 'Nenhum produto com esses filtros.' ?></div><?php else: ?>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Item</th><th>Campo</th><th>Antes</th><th>Depois</th><th>Pular</th></tr></thead><tbody>
    <?php foreach (array_slice($changes, 0, $preview) as $change): ?><tr><td><strong><?= $e($change['name']) ?></strong><small><?= $e($change['detail']) ?></small></td>
        <?php foreach ([0, 1, 2] as $column): ?><td><?php foreach ($change['set'] as $field => $values): ?><span class="loja-line"><?= $e($column ? BulkEdit::show($field, $values[$column - 1]) : ($fields[$field] ?? 'Categoria')) ?></span><?php endforeach; ?></td><?php endforeach; ?>
        <td><input type="checkbox" name="skip[]" value="<?= "{$change['type']}:{$change['id']}" ?>" aria-label="Pular <?= $e($change['name'] . ' ' . $change['detail']) ?>"></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</form>
<?php endif; ?>
<?php if ($grid && !$error): ?>
<form class="studio-panel" method="post" action="<?= $page ?>"><?= csrf_input() ?><input type="hidden" name="action" value="grid"><input type="hidden" name="back" value="<?= $e($query) ?>">
    <header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= $found ?> variação(ões)</h2><p class="loja-help">Salve antes de mudar de página. O preço antigo aparece riscado na loja.</p></div><?php if ($rows): ?><button class="studio-btn primary">Salvar esta página</button><?php endif; ?></header>
    <?php if (!$rows): ?><div class="studio-empty">Nenhum produto com esses filtros.</div><?php else: ?>
    <div class="studio-table-wrap"><table class="studio-table loja-grid"><thead><tr><th>Produto</th><th>Preço</th><th>Preço antigo</th><th>Custo</th><th>Estoque</th></tr></thead><tbody>
    <?php foreach ($rows as $row): $name = $row->name . ' ' . Catalog::optionsLabel($row->options_json); ?><tr><td><a href="<?= url("/painel/loja/produto/{$row->product_id}") ?>"><strong><?= $e($row->name) ?></strong></a><small><?= $e(implode(' · ', array_filter([Catalog::optionsLabel($row->options_json), $row->sku]))) ?></small></td>
        <?php foreach (['price', 'compare_at', 'cost', 'stock'] as $field): $value = $field === 'stock' ? (string)(int)$row->stock : $typed($row->$field); ?><td><input class="studio-input" name="rows[<?= $row->id ?>][<?= $field ?>]" value="<?= $value ?>" inputmode="<?= $field === 'stock' ? 'numeric' : 'decimal' ?>" aria-label="<?= $e("{$fields[$field]} de {$name}") ?>"><input type="hidden" name="rows[<?= $row->id ?>][<?= $field ?>_was]" value="<?= $value ?>"><?php if ($field === 'stock' && $row->reserved): ?><small><?= (int)$row->reserved ?> reservada(s)</small><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?><?php endif; ?>
</form>
<?php endif; ?>
<section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Últimas alterações</h2><p class="loja-help">Ao desfazer, o que foi vendido no intervalo continua descontado do estoque.</p></div></header>
    <?php if (!$history): ?><div class="studio-empty">As alterações feitas aqui aparecem nesta lista.</div><?php else: ?>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Alteração</th><th>Itens</th><th>Quem fez</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php foreach ($history as $batch): ?><tr><td><strong><?= $e($batch->label) ?></strong><small><?= date_fmt($batch->created_at, 'd/m/Y H:i') ?></small></td><td><?= (int)$batch->items ?></td><td><?= $e($batch->author ?: 'Sem registro') ?></td>
        <td class="studio-table-action"><?php if ($batch->undone_at): ?><small>Desfeita em <?= date_fmt($batch->undone_at, 'd/m H:i') ?></small><?php else: ?><form method="post" action="<?= $page ?>"><?= csrf_input() ?><input type="hidden" name="action" value="undo"><input type="hidden" name="batch" value="<?= $batch->id ?>"><button class="studio-btn sm" data-confirm-submit="Voltar os valores de antes desta alteração?">Desfazer</button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?></section>
