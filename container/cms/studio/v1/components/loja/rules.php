<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/regras');
$money = static fn(?string $v): string => $v ? number_format((float)$v, 2, ',', '') : '';
$input = static fn(string $name, string $label, string $value, string $hint = '', string $mode = 'numeric'): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" name="' . $name . '" inputmode="' . $mode . '" value="' . $e($value) . '" placeholder="' . $e($hint) . '"></label>';
$percent = Store::setting('cashback.percent');
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Promoções</p><h1 class="studio-page-title">Regras de venda</h1><p class="studio-page-description">Cashback para o cliente voltar e limites para cada compra. Campo vazio deixa a regra desligada.</p></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Limites de compra</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="limits">
        <div class="studio-fields-three"><?= $input('min_total', 'Pedido mínimo (R$)', $money(Store::setting('rules.min_total')), 'Sem mínimo', 'decimal') ?><?= $input('min_items', 'Mínimo de peças', (string)Store::setting('rules.min_items'), 'Sem mínimo') ?><?= $input('max_items', 'Máximo de peças', (string)Store::setting('rules.max_items'), 'Sem máximo') ?></div>
        <p class="loja-help">O pedido mínimo conta os produtos com desconto, sem o frete. O limite de um produto só fica no cadastro dele.</p>
        <fieldset class="loja-gap"><legend class="studio-label">Valor aceito em cada forma de pagamento</legend><?php if (!$payments): ?><p class="loja-help">Ligue uma forma de pagamento em Integrações.</p><?php endif; ?>
            <?php foreach ($payments as $key => $option): $rule = $limits[$key] ?? []; ?><div class="loja-limit"><span><?= $e($option['label']) ?></span><?= $input("payment[{$key}][min]", 'De (R$)', isset($rule['min']) ? $money(Money::decimal($rule['min'])) : '', 'Qualquer', 'decimal') ?><?= $input("payment[{$key}][max]", 'Até (R$)', isset($rule['max']) ? $money(Money::decimal($rule['max'])) : '', 'Qualquer', 'decimal') ?></div><?php endforeach; ?></fieldset>
        <fieldset><legend class="studio-label">Estados onde a loja não entrega</legend><div class="loja-states"><?php foreach (\Source\Controllers\Studio\Rules::STATES as $state): ?><label class="studio-check"><input type="checkbox" name="states[]" value="<?= $state ?>" <?= in_array($state, $blocked, true) ? 'checked' : '' ?>><?= $state ?></label><?php endforeach; ?></div><p class="loja-help">Quem é de um estado marcado ainda pode retirar no local, se a retirada estiver ligada.</p></fieldset>
        <div><button class="studio-btn primary">Salvar limites</button></div></form></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Cashback</h2><span class="loja-status <?= Store::enabled('cashback.enabled') ? 'active' : '' ?>"><?= Store::enabled('cashback.enabled') ? 'Ligado' : 'Desligado' ?></span></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="cashback">
        <label class="studio-check"><input type="checkbox" name="enabled" value="1" <?= Store::enabled('cashback.enabled') ? 'checked' : '' ?>>Devolver parte da compra como saldo</label>
        <?= $input('percent', 'Quanto volta (%)', $percent ? rtrim(Promotions::percentLabel($percent), '%') : '', '5', 'decimal') ?>
        <?= $input('wait_days', 'Dias até liberar, depois do pagamento', (string)Store::setting('cashback.wait_days', '7'), '7') ?>
        <?= $input('valid_days', 'Dias de validade, depois de liberar', (string)Store::setting('cashback.valid_days', '60'), '60') ?>
        <p class="loja-help">Conta o que foi pago pelos produtos, sem frete e sem o cashback usado. O cliente usa no carrinho, com a conta aberta. Pedido cancelado ou reembolsado perde o cashback dele e devolve o que tinha usado. Prazos de 7 dias ou mais cobrem o direito de arrependimento.</p>
        <div><button class="studio-btn primary">Salvar cashback</button></div></form>
        <ul class="loja-list"><li><span>Saldo com os clientes</span><strong><?= Money::format(Money::cents($totals->open)) ?></strong></li><li><span>Já usado em compras</span><strong><?= Money::format(Money::cents($totals->used)) ?></strong></li><li><span>Vencido sem uso</span><strong><?= Money::format(Money::cents($totals->expired)) ?></strong></li></ul></section>
</div>
