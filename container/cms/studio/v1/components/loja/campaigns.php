<?php
use Source\Services\Shop\Campaigns;
use Source\Services\Shop\Promotions;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/ofertas');
$action = static fn(string $name, object $row, string $label, string $confirm = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $name . '"><input type="hidden" name="id" value="' . (int)$row->id . '"><button class="studio-btn sm"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
$status = static function (object $row): string {
    $state = Campaigns::state($row);
    return '<span class="loja-status ' . (['running' => 'active', 'waiting' => 'pending'][$state] ?? '') . '">' . ['running' => 'No ar', 'waiting' => 'Agendada', 'ended' => 'Encerrada', 'off' => 'Desligada'][$state] . '</span>';
};
$when = static fn(object $row): string => trim(($row->starts_at ? 'De ' . date_fmt($row->starts_at, 'd/m/Y H:i') : '') . ($row->ends_at ? ' até ' . date_fmt($row->ends_at, 'd/m/Y H:i') : '')) ?: 'Sem data para acabar';
$input = static fn(?string $date): string => $date ? date_fmt($date, 'Y-m-d\TH:i') : '';
$scope = $editing->scope ?? 'all';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Promoções</p><h1 class="studio-page-title">Ofertas com data</h1><p class="studio-page-description">Promoções que começam e acabam na hora marcada.</p></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Promoções com data</h2></header><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Promoção</th><th>Desconto</th><th>Situação</th><th class="studio-table-action"></th></tr></thead><tbody>
        <?php if (!$campaigns): ?><tr><td colspan="4"><div class="studio-empty">Nenhuma promoção criada.</div></td></tr><?php endif; ?>
        <?php foreach ($campaigns as $campaign): ?><tr><td><strong><?= $e($campaign->name) ?></strong><small><?= $e(match ($campaign->scope) { 'all' => 'Loja toda', 'category' => "Categoria {$campaign->category}", 'products' => (int)$campaign->products . ((int)$campaign->products === 1 ? ' produto' : ' produtos') }) ?></small><small><?= $when($campaign) ?></small></td><td><?= Promotions::percentLabel($campaign->percent) ?></td><td><?= $status($campaign) ?></td>
            <td class="studio-table-action"><div class="loja-actions"><a class="studio-btn sm" href="<?= $post ?>?editar=<?= $campaign->id ?>#promocao">Editar</a><?= $action('campaign_toggle', $campaign, $campaign->active ? 'Desligar' : 'Ligar') ?><?= $action('campaign_delete', $campaign, 'Excluir', 'Excluir esta promoção? Os pedidos já feitos não mudam.') ?></div></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="studio-panel" id="promocao"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $editing ? 'Editar promoção' : 'Nova promoção' ?></h2></header><form class="loja-gap loja-scope" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="campaign"><input type="hidden" name="id" value="<?= (int)($editing->id ?? 0) ?>">
        <div class="studio-fields-two"><label class="studio-field studio-label">Nome<input class="studio-input" name="name" maxlength="160" required value="<?= $e($editing->name ?? '') ?>" placeholder="Oferta relâmpago"></label><label class="studio-field studio-label">Desconto (%)<input class="studio-input" name="percent" inputmode="decimal" required value="<?= $editing ? $e(rtrim(Promotions::percentLabel($editing->percent), '%')) : '' ?>" placeholder="20"></label></div>
        <div class="loja-gap"><label class="studio-field studio-label">Começa<input class="studio-input" type="datetime-local" name="starts_at" required value="<?= $input($editing->starts_at ?? null) ?>"></label><label class="studio-field studio-label">Acaba<input class="studio-input" type="datetime-local" name="ends_at" required value="<?= $input($editing->ends_at ?? null) ?>"></label></div>
        <label class="studio-field studio-label">Onde vale<select class="studio-select" name="scope"><?php foreach (Campaigns::SCOPES as $key => $label): ?><option value="<?= $key ?>" <?= $scope === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label class="studio-field studio-label for-category">Categoria<select class="studio-select" name="category_id"><?php foreach ($categories as $category): ?><option value="<?= $category->id ?>" <?= (int)($editing->category_id ?? 0) === (int)$category->id ? 'selected' : '' ?>><?= $e($category->name) ?></option><?php endforeach; ?></select></label>
        <fieldset class="for-products"><legend class="studio-label">Produtos</legend><div class="loja-picklist"><?php foreach ($products as $product): ?><label class="studio-check"><input type="checkbox" name="products[]" value="<?= $product->id ?>" <?= in_array((int)$product->id, $editing->products ?? [], true) ? 'checked' : '' ?>><?= $e($product->name) ?></label><?php endforeach; ?></div></fieldset>
        <p class="loja-help">O preço da loja muda sozinho no começo e volta sozinho no fim. O desconto parte do preço cheio, e o cliente sempre paga o menor preço entre o cadastrado e o da promoção. Kits, cupom e Pix entram sobre o que sobra. Anúncios do Mercado Livre não mudam.</p>
        <div class="loja-actions"><button class="studio-btn primary"><?= $editing ? 'Salvar promoção' : 'Criar promoção' ?></button><?php if ($editing): ?><a class="studio-btn" href="<?= $post ?>">Cancelar</a><?php endif; ?></div></form></section>
</div>
