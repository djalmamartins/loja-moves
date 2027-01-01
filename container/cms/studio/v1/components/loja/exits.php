<?php
use Source\Services\Shop\Stock;
use Source\Services\Shop\StockExits;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/estoque/saida');
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title">Saída avulsa</h1><p class="studio-page-description">Para peças que deixam o estoque sem venda. Pedidos da loja e dos marketplaces já baixam sozinhos.</p></div></section>
<form class="loja-cols" method="post" action="<?= $page ?>" data-exit><?= csrf_input() ?><input type="hidden" name="action" value="register">
    <section class="studio-panel" data-picker="<?= url('/painel/loja/produtos/buscar.json') ?>" data-field="items">
        <header class="studio-panel-header"><div><h2 class="studio-panel-title">O que saiu</h2><p class="loja-help"><strong data-total>0</strong> peça(s)</p></div><button class="studio-btn sm" type="button" data-clear>Limpar</button></header>
        <div class="dispatch-search"><label class="studio-field studio-label">Buscar por nome, SKU ou código de barras<input class="studio-input" type="search" autocomplete="off" data-search></label><ul data-found hidden></ul></div>
        <ul class="dispatch-items" data-picked></ul><div class="studio-empty" data-none>Busque um produto para começar.</div>
    </section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Motivo</h2></header><div class="loja-gap">
        <label class="studio-field studio-label">Por que saiu<select class="studio-select" name="reason" required><option value="">Escolha</option><?php foreach (StockExits::REASONS as $reason): ?><option value="<?= $reason ?>"><?= Stock::REASONS[$reason] ?></option><?php endforeach; ?></select></label>
        <label class="studio-field studio-label">Observação<input class="studio-input" name="note" maxlength="255" placeholder="Opcional"></label>
        <p class="loja-help" style="margin:0">Na troca, registre aqui a peça nova que foi para o cliente. A que voltou entra pelo estoque do produto.</p>
        <div><button class="studio-btn primary" data-confirm-submit="Tirar estas peças do estoque?">Registrar saída</button></div>
    </div></section>
</form>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Saídas registradas</h2></header>
    <?php if (!$exits): ?><div class="studio-empty">As saídas avulsas aparecem aqui.</div><?php else: ?>
    <div class="studio-table-wrap"><table class="studio-table dispatch-table"><thead><tr><th>Data</th><th>Peças</th><th>Motivo</th><th>Quem registrou</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php foreach ($exits as $exit): ?><tr><td><?= date_fmt($exit->created_at, 'd/m/Y H:i') ?></td><td><?php foreach ($items[(int)$exit->id] ?? [] as $item): ?><span class="dispatch-piece"><?= (int)$item->quantity ?> × <?= $e($item->name) ?> <small><?= $e(implode(' · ', array_filter([$item->options_label, $item->sku]))) ?></small></span><?php endforeach; ?></td><td><?= $e(Stock::REASONS[$exit->reason] ?? $exit->reason) ?><small><?= $e($exit->note) ?></small></td><td><?= $e($exit->author ?: 'Sem registro') ?></td>
        <td class="studio-table-action"><?php if ($exit->undone_at): ?><small>Desfeita em <?= date_fmt($exit->undone_at, 'd/m H:i') ?></small><?php else: ?><form method="post" action="<?= $page ?>"><?= csrf_input() ?><input type="hidden" name="action" value="undo"><input type="hidden" name="exit_id" value="<?= $exit->id ?>"><button class="studio-btn sm" data-confirm-submit="Devolver estas peças ao estoque?">Desfazer</button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?><?php endif; ?></section>
<?php $this->start('scripts') ?><?php include __DIR__ . '/partials/dispatch-assets.php' ?><?php $this->stop() ?>
