<?php
use Source\Services\Shop\Campaigns;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Goals;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/metas');
$action = static fn(string $name, object $row, string $label, string $confirm = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $name . '"><input type="hidden" name="id" value="' . (int)$row->id . '"><button class="studio-btn sm"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
$status = static function (object $row, string $problem = ''): string {
    $state = Campaigns::state($row);
    $problem = in_array($state, ['running', 'waiting'], true) ? $problem : '';
    return '<span class="loja-status ' . ($problem ? 'pending' : (['running' => 'active', 'waiting' => 'pending'][$state] ?? '')) . '">' . ($problem ?: ['running' => 'Ligada', 'waiting' => 'Agendada', 'ended' => 'Encerrada', 'off' => 'Desligada'][$state]) . '</span>';
};
$when = static fn(object $row): string => trim(($row->starts_at ? 'De ' . date_fmt($row->starts_at, 'd/m/Y H:i') : '') . ($row->ends_at ? ' até ' . date_fmt($row->ends_at, 'd/m/Y H:i') : ''));
$input = static fn(?string $date): string => $date ? date_fmt($date, 'Y-m-d\TH:i') : '';
$typed = static fn(int $cents): string => number_format($cents / 100, 2, ',', '');
$theme = implode('', array_map(static fn(string $name, string $value): string => "--{$name}:{$value};", array_keys($colors = Store::profile('brand.theme')), $colors));
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Promoções</p><h1 class="studio-page-title">Metas e brindes</h1><p class="studio-page-description">Frete grátis, desconto e brinde para quem compra a partir de um valor. O carrinho mostra numa barra o que falta para cada vantagem.</p></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Como o cliente vê</h2></header>
        <form class="loja-try" method="get" action="<?= $post ?>"><label class="studio-field studio-label">Compra de (R$)<input class="studio-input" name="valor" inputmode="decimal" value="<?= $typed($sample) ?>"></label><button class="studio-btn">Ver</button></form>
        <?php if (str_contains($preview, 'class="goals')): ?><div class="loja-goals" style="<?= $e($theme) ?>"><?= $preview ?></div><?php else: ?><div class="studio-empty">Nenhuma meta ligada. Ligue o frete grátis, um desconto por valor ou um brinde para a barra aparecer.</div><?php endif; ?></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Frete grátis e barra</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="freight">
        <label class="studio-field studio-label">Frete grátis a partir de (R$)<input class="studio-input" name="free_over" inputmode="decimal" value="<?= $freeOver ? $typed($freeOver) : '' ?>" placeholder="Vazio desliga"></label>
        <label class="studio-check"><input type="checkbox" name="bar" value="1" <?= Store::setting(Goals::BAR, '1') === '1' ? 'checked' : '' ?>>Mostrar a barra de progresso no carrinho</label>
        <p class="loja-help">O frete grátis vale na entrega mais barata. Sem a barra, o carrinho mostra só a frase com o que falta.</p>
        <div><button class="studio-btn primary">Salvar</button></div></form></section>
</div>
<section class="studio-panel loja-gap"><header class="studio-panel-header"><h2 class="studio-panel-title">Como a conta é feita</h2></header>
    <p class="loja-help">Frete grátis e brinde olham o valor dos produtos depois do desconto de conjunto e do cupom. Não contam o frete, o desconto do Pix nem o saldo de cashback. O desconto por valor olha os produtos antes do cupom. Ganhar uma meta nunca tira a outra: quem chega em R$ 500 leva os 10% e continua com o frete grátis de R$ 500.</p>
    <p class="loja-help">Conjunto e desconto progressivo não somam: vale o maior. Cupom e Pix entram sobre o que sobra. Se o cliente tira um item e cai abaixo do valor, a vantagem sai e o carrinho avisa.</p>
    <p class="loja-help">Para deixar uma categoria ou um produto fora de tudo, marque "Não participa de promoções" em <a href="<?= url('/painel/loja/categorias') ?>">Categorias</a> ou no cadastro do produto. <?= $excluded ? ($excluded === 1 ? 'Hoje 1 produto está fora.' : "Hoje {$excluded} produtos estão fora.") : 'Hoje nenhum produto está fora.' ?></p></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Brindes</h2></header><div class="studio-table-wrap"><table class="studio-table loja-rewards"><thead><tr><th>Brinde</th><th>Quem ganha</th><th>Situação</th><th class="studio-table-action"></th></tr></thead><tbody>
        <?php if (!$gifts): ?><tr><td colspan="4"><div class="studio-empty">Nenhum brinde criado.</div></td></tr><?php endif; ?>
        <?php foreach ($gifts as $gift): $left = $gift->max_orders === null ? null : max(0, (int)$gift->max_orders - (int)$gift->used); $stock = max(0, (int)$gift->available); ?><tr><td><div class="loja-item"><?php if ($gift->image): ?><img class="loja-thumb" src="<?= image($gift->image, 120, 120) ?>" alt=""><?php else: ?><span class="loja-thumb"></span><?php endif; ?><div><strong><?= $e($gift->name) ?></strong><?php if ($options = Catalog::optionsLabel($gift->options_json)): ?><small><?= $e($options) ?></small><?php endif; ?><small><?= $stock ?> em estoque<?= $left !== null && $stock < $left ? ', faltam ' . ($left - $stock) : '' ?></small></div></div></td>
            <td><strong><?= (float)$gift->minimum ? '<span>A partir de</span> <span>' . Money::format(Money::cents($gift->minimum)) . '</span>' : 'Qualquer compra' ?></strong><?php if ($left !== null): ?><small><?= (int)$gift->used ?> de <?= (int)$gift->max_orders ?> primeiros pedidos</small><span class="loja-used" aria-hidden="true"><i style="width:<?= min(100, intdiv(100 * (int)$gift->used, (int)$gift->max_orders)) ?>%"></i></span><?php endif; ?><?php if ($gift->together): ?><small>Vai junto com outro brinde</small><?php endif; ?><?php if ($when($gift)): ?><small><?= $when($gift) ?></small><?php endif; ?></td>
            <td><?= $status($gift, $left === 0 ? 'Vagas esgotadas' : ($stock ? '' : 'Sem estoque')) ?></td>
            <td class="studio-table-action"><div class="loja-actions"><a class="studio-btn sm" href="<?= $post ?>?brinde=<?= $gift->id ?>#brinde">Editar</a><?= $action('gift_toggle', $gift, $gift->active ? 'Desligar' : 'Ligar') ?><?= $action('gift_delete', $gift, 'Excluir', 'Excluir este brinde? Os pedidos já feitos não mudam.') ?></div></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="studio-panel" id="brinde"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $editing ? 'Editar brinde' : 'Novo brinde' ?></h2></header><form class="loja-gap loja-gift" method="post" action="<?= $post ?>" enctype="multipart/form-data"><?= csrf_input() ?><input type="hidden" name="action" value="gift"><input type="hidden" name="id" value="<?= (int)($editing->id ?? 0) ?>">
        <?php if (!$editing): ?><div class="cms-choice"><label class="studio-check"><input type="radio" name="source" value="new" checked>Cadastrar um brinde novo</label><label class="studio-check"><input type="radio" name="source" value="product">Usar um produto da loja</label></div>
        <div class="loja-gap for-new"><label class="studio-field studio-label">Nome do brinde<input class="studio-input" name="name" maxlength="180" placeholder="Necessaire"></label>
            <label class="studio-field studio-label">Foto<input class="studio-input" type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
            <div class="studio-fields-two"><label class="studio-field studio-label">Quanto vale (R$)<input class="studio-input" name="price" inputmode="decimal" placeholder="39,90"></label><label class="studio-field studio-label">Quantas você tem<input class="studio-input" name="stock" inputmode="numeric" placeholder="50"></label></div>
            <label class="studio-field studio-label">Peso em gramas (opcional)<input class="studio-input" name="weight_g" inputmode="numeric" placeholder="200"></label>
            <p class="loja-help">O brinde novo não aparece à venda. Ele fica em Produtos como rascunho, para você repor o estoque.</p></div><?php endif; ?>
        <label class="studio-field studio-label for-product">Produto que vai de brinde<select class="studio-select" name="variant_id"><option value="">Escolha</option><?php foreach ($variants as $variant): ?><option value="<?= $variant->id ?>" <?= (int)($editing->variant_id ?? 0) === (int)$variant->id ? 'selected' : '' ?>><?= $e(implode(' · ', array_filter([$variant->name, Catalog::optionsLabel($variant->options_json), $variant->sku]))) ?><?= $variant->status === 'draft' ? ' (rascunho)' : '' ?></option><?php endforeach; ?></select></label>
        <div class="studio-fields-two"><label class="studio-field studio-label">Compras a partir de (R$)<input class="studio-input" name="minimum" inputmode="decimal" value="<?= $editing && (float)$editing->minimum ? $typed(Money::cents($editing->minimum)) : '' ?>" placeholder="Qualquer compra"></label><label class="studio-field studio-label">Só para os primeiros<input class="studio-input" name="max_orders" inputmode="numeric" value="<?= $e($editing->max_orders ?? '') ?>" placeholder="Sem limite"></label></div>
        <p class="loja-help">O limite conta pedidos, não pessoas: quem compra duas vezes ocupa duas vagas. A vaga é de quem fecha o pedido e volta se ele for cancelado ou vencer sem pagamento.</p>
        <div class="loja-gap"><label class="studio-field studio-label">Começa (opcional)<input class="studio-input" type="datetime-local" name="starts_at" value="<?= $input($editing->starts_at ?? null) ?>"></label><label class="studio-field studio-label">Acaba (opcional)<input class="studio-input" type="datetime-local" name="ends_at" value="<?= $input($editing->ends_at ?? null) ?>"></label></div>
        <label class="studio-check"><input type="checkbox" name="together" value="1" <?= !empty($editing->together) ? 'checked' : '' ?>>Vai junto com outro brinde</label>
        <?php if (!$editing): ?><label class="studio-check"><input type="checkbox" name="active" value="1">Já deixar ligado na loja</label><?php endif; ?>
        <p class="loja-help">Sem a opção de ir junto, vai um brinde por pedido: o de maior valor atingido. Ele sai do estoque e, quando acaba, deixa de ser oferecido.</p>
        <div class="loja-actions"><button class="studio-btn primary"><?= $editing ? 'Salvar brinde' : 'Criar brinde' ?></button><?php if ($editing): ?><a class="studio-btn" href="<?= $post ?>">Cancelar</a><?php endif; ?></div></form></section>
</div>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Desconto progressivo</h2></header><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Regra</th><th>Situação</th><th class="studio-table-action"></th></tr></thead><tbody>
        <?php if (!$tiers): ?><tr><td colspan="3"><div class="studio-empty">Nenhuma regra criada.</div></td></tr><?php endif; ?>
        <?php foreach ($tiers as $tier): ?><tr><td><strong><?= $e(Promotions::rule($tier)) ?></strong><?php if ($when($tier)): ?><small><?= $when($tier) ?></small><?php endif; ?></td><td><?= $status($tier) ?></td><td class="studio-table-action"><div class="loja-actions"><?= $action('tier_toggle', $tier, $tier->active ? 'Desligar' : 'Ligar') ?><?= $action('tier_delete', $tier, 'Excluir', 'Excluir esta regra?') ?></div></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Nova regra</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="tier">
        <div class="studio-fields-two"><label class="studio-field studio-label">Contar por<select class="studio-select" name="kind"><option value="subtotal">Valor em reais</option><option value="quantity">Quantidade de peças</option></select></label><label class="studio-field studio-label">A partir de<input class="studio-input" name="minimum" inputmode="decimal" required placeholder="500"></label></div>
        <div class="studio-fields-two"><label class="studio-field studio-label">Desconto em<select class="studio-select" name="type"><option value="percent">Porcentagem (%)</option><option value="amount">Reais (R$)</option></select></label><label class="studio-field studio-label">Quanto<input class="studio-input" name="percent" inputmode="decimal" required placeholder="10"></label></div>
        <label class="studio-field studio-label">Onde vale<select class="studio-select" name="category_id"><option value="">Loja toda</option><?php foreach ($categories as $category): ?><option value="<?= $category->id ?>"><?= $e($category->name) ?></option><?php endforeach; ?></select></label>
        <div class="loja-gap"><label class="studio-field studio-label">Começa (opcional)<input class="studio-input" type="datetime-local" name="starts_at"></label><label class="studio-field studio-label">Acaba (opcional)<input class="studio-input" type="datetime-local" name="ends_at"></label></div>
        <label class="studio-check"><input type="checkbox" name="active" value="1">Já deixar ligada na loja</label>
        <p class="loja-help">Crie uma regra por degrau, como R$ 300 com 5% e R$ 500 com 10%. Vale a melhor para o cliente. Na barra entram as regras por valor da loja toda; as outras aparecem como frase no resumo.</p><div><button class="studio-btn primary">Criar regra</button></div></form></section>
</div>
