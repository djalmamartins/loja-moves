<?php
use Source\Services\Shop\Promotions;
use Source\Services\Shop\Store;
use Source\Services\Shop\Wholesale;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/atacado');
$percent = Store::setting('wholesale.percent');
$minimum = Store::setting('wholesale.min_total');
$decide = static fn(object $row, string $status, string $label): string => $row->status === $status ? '' : '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $status . '"><input type="hidden" name="id" value="' . (int)$row->user_id . '"><button class="studio-btn sm" data-confirm-submit="' . $label . ' este cadastro? O cliente recebe um e-mail.">' . $label . '</button></form>';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Clientes</p><h1 class="studio-page-title">Atacado</h1><p class="studio-page-description">Preço próprio para revendedores que você aprovar.</p></div><?php if ($mode !== 'off'): ?><a class="studio-btn" href="<?= url('/atacado') ?>" target="_blank" rel="noopener">Ver página de cadastro</a><?php endif; ?></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Revendedores</h2></header><div class="studio-table-wrap"><table class="studio-table loja-resellers"><thead><tr><th>Empresa</th><th>Contato</th><th>Situação</th><th class="studio-table-action"></th></tr></thead><tbody>
        <?php if (!$requests): ?><tr><td colspan="4"><div class="studio-empty">Nenhum cadastro recebido.</div></td></tr><?php endif; ?>
        <?php foreach ($requests as $row): ?><tr><td><strong><?= $e($row->company) ?></strong><small>CNPJ <?= $e(format_document($row->document)) ?><?= $row->state_register ? ' · IE ' . $e($row->state_register) : '' ?></small><?php if ($row->note): ?><small><?= $e($row->note) ?></small><?php endif; ?></td><td><?= $e("{$row->first_name} {$row->last_name}") ?><small><?= $e($row->email) ?></small><small><?= $e($row->phone_cell) ?></small></td>
            <td><span class="loja-status <?= ['pending' => 'pending', 'approved' => 'approved', 'rejected' => 'rejected'][$row->status] ?>"><?= Wholesale::LABELS[$row->status] ?></span></td><td class="studio-table-action"><div class="loja-actions"><?= $decide($row, 'approved', 'Aprovar') ?><?= $decide($row, 'rejected', $row->status === 'approved' ? 'Retirar' : 'Recusar') ?></div></td></tr><?php endforeach; ?></tbody></table></div>
        <?= $pager->render('studio-pagination') ?><p class="loja-help">A loja confere só se o número do CNPJ é válido. Veja na Receita Federal se a empresa existe antes de aprovar.</p></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Como funciona</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="settings">
        <label class="studio-field studio-label">A loja vende<select class="studio-select" name="mode"><?php foreach (Wholesale::MODES as $key => $label): ?><option value="<?= $key ?>" <?= $mode === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label class="studio-field studio-label">Desconto do revendedor (%)<input class="studio-input" name="percent" inputmode="decimal" value="<?= $percent ? $e(rtrim(Promotions::percentLabel($percent), '%')) : '' ?>" placeholder="Sem desconto geral"></label>
        <p class="loja-help">Vale para produtos sem preço de atacado no cadastro. O revendedor paga sempre o menor preço entre o de atacado e o da loja.</p>
        <label class="studio-field studio-label">Pedido mínimo (R$)<input class="studio-input" name="min_total" inputmode="decimal" value="<?= $minimum ? number_format((float)$minimum, 2, ',', '') : '' ?>" placeholder="Sem mínimo"></label>
        <label class="studio-field studio-label">Mínimo de peças<input class="studio-input" name="min_items" inputmode="numeric" value="<?= $e(Store::setting('wholesale.min_items')) ?>" placeholder="Sem mínimo"></label>
        <p class="loja-help">No atacado não entram kits, desconto progressivo, cupons, brindes nem cashback. O desconto no Pix continua valendo.</p>
        <div><button class="studio-btn primary">Salvar atacado</button></div></form></section>
</div>
