<?php
use Source\Services\Shop\ReturnRules;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$days = static fn(string $name, string $label, int $value, string $help): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" type="number" name="' . $name . '" min="' . ReturnRules::LIMITS["returns.{$name}"][0] . '" max="' . ReturnRules::LIMITS["returns.{$name}"][1] . '" value="' . $value . '" required><span class="loja-help">' . $help . '</span></label>';
$freight = ReturnRules::sizeFreight();
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Trocas e devoluções</p><h1 class="studio-page-title">Prazos e regras</h1><p class="studio-page-description">O site e a política de trocas usam estes mesmos números. A loja pode dar mais que a lei, nunca menos.</p></div><a class="studio-btn" href="<?= url('/painel/loja/trocas') ?>">Voltar</a></section>
<form class="loja-cols loja-hints" method="post" action="<?= url('/painel/loja/trocas/regras') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
    <div><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Prazos, em dias depois de receber</h2></header><div class="loja-gap">
        <div class="studio-fields-two"><?= $days('regret_days', 'Arrependimento', ReturnRules::regretDays(), 'A lei dá 7 dias, com dinheiro de volta e frete.') ?><?= $days('defect_days', 'Defeito ou peça errada', ReturnRules::defectDays(), 'A lei dá 90 dias para roupa e calçado.') ?><?= $days('size_days', 'Troca por tamanho ou cor', ReturnRules::sizeDays(), 'É uma escolha da loja. Zero desliga.') ?><?= $days('credit_days', 'Validade do vale', ReturnRules::creditDays(), 'Conta do dia em que o vale é criado.') ?></div>
        <fieldset class="loja-choices"><legend class="studio-label">Quem paga a volta na troca por tamanho ou cor</legend><label class="studio-check"><input type="radio" name="size_freight" value="store" <?= $freight === 'store' ? 'checked' : '' ?>>A loja</label><label class="studio-check"><input type="radio" name="size_freight" value="customer" <?= $freight === 'customer' ? 'checked' : '' ?>>O cliente</label></fieldset>
        <p class="loja-help" style="margin:0">Em arrependimento, defeito e peça errada, a volta é sempre por conta da loja.</p>
        <label class="studio-field studio-label">Instruções para o cliente mandar a peça<textarea class="studio-input" name="instructions" rows="5" maxlength="1000" placeholder="Endereço da loja, como embalar, ponto de entrega"><?= $e(ReturnRules::instructions()) ?></textarea><span class="loja-help">Já vem preenchido em cada aprovação, e você pode mudar na hora.</span></label>
        <div><button class="studio-btn primary">Salvar regras</button></div></div></section></div>
    <div><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Como a conta é feita</h2></header><ul class="loja-list">
        <li><span><strong>Conjunto</strong><small>O desconto é dividido entre as peças. Quem devolve uma recebe o que pagou por ela e fica com a outra pelo mesmo preço.</small></span></li>
        <li><span><strong>Cupom e Pix</strong><small>Divididos entre as peças, na proporção do preço.</small></span></li>
        <li><span><strong>Cashback e vale usados</strong><small>Voltam para o saldo do cliente. O cashback que a peça devolvida geraria deixa de valer.</small></span></li>
        <li><span><strong>Brinde</strong><small>Volta junto quando o que ficou não chega ao valor mínimo dele. Em defeito ou erro da loja, só quando tudo volta.</small></span></li>
        <li><span><strong>Frete da ida</strong><small>Volta quando o pedido inteiro é devolvido.</small></span></li></ul></section></div>
</form>
