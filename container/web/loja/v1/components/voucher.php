<?php
/** Compra do vale-presente. Sem carrinho e sem entrega: valor, para quem, quem paga e como. */
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Vouchers;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$field = static function (string $name, string $label, string $value = '', string $extra = '') use ($e): string {
    return "<label class=\"field field--{$name}\">{$label}<input name=\"{$name}\" value=\"{$e($value)}\" {$extra} aria-describedby=\"erro-{$name}\"><span class=\"field-error\" id=\"erro-{$name}\"></span></label>";
};
$first = $rules->values[0] ?? null;
$policies = Policies::addresses();
$policy = static fn(string $key, string $name): string => isset($policies[$key]) ? '<a href="' . $e($policies[$key]) . '" target="_blank">' . $name . '</a>' : $name;
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/vale.css') ?>">
<div class="wrap page gift-buy"><h1>Vale-presente</h1><p class="gift-buy__lead">Você escolhe o valor e escreve o recado. Quem ganhou escolhe o presente.</p>
<form class="split" action="<?= url('/vale-presente') ?>" method="post" data-ajax data-voucher-form novalidate><?= csrf_input() ?><input type="hidden" name="checkout_key" value="<?= $checkoutKey ?>">
    <div class="steps">
        <section><h2>Valor</h2><div class="gift-values" role="radiogroup" aria-label="Valor do vale"><?php foreach ($rules->values as $value): ?><label class="option"><input type="radio" name="value" value="<?= $value ?>" data-cents="<?= $value ?>" <?= $value === $first ? 'checked' : '' ?>><span><strong><?= Money::format($value) ?></strong></span></label><?php endforeach; ?><?php if ($rules->free): ?><label class="option"><input type="radio" name="value" value="outro" <?= $first === null ? 'checked' : '' ?>><span><strong>Outro valor</strong></span></label><?php endif; ?></div>
            <?php if ($rules->free): ?><label class="field gift-other" data-other <?= $first === null ? '' : 'hidden' ?>>Quanto?<input name="other" inputmode="decimal" placeholder="<?= Money::format($rules->min) ?>" autocomplete="off" aria-describedby="erro-value"><small>De <?= Money::format($rules->min) ?> a <?= Money::format($rules->max) ?>.</small></label><?php endif; ?><span class="field-error" id="erro-value"></span></section>
        <section><h2>O presente</h2><div class="fields">
            <?= $field('to_name', 'Para quem é', '', 'maxlength="80" autocomplete="off" required') ?>
            <?= $field('from_name', 'De quem é', $customer->first_name ?? '', 'maxlength="80" autocomplete="off" placeholder="Seu nome"') ?></div>
            <label class="field gift-message">Recado (opcional)<textarea name="message" rows="3" maxlength="400"></textarea></label>
            <div class="options" role="radiogroup" aria-label="Como entregar"><label class="option"><input type="radio" name="send" value="email" checked><span><strong>Mandar por e-mail para quem vai ganhar</strong><small>Sai assim que o pagamento for aprovado.</small></span></label><label class="option"><input type="radio" name="send" value="me"><span><strong>Mandar para mim</strong><small>Você recebe o vale e entrega como quiser, até impresso.</small></span></label></div>
            <div data-to-email><?= $field('to_email', 'E-mail de quem vai ganhar', '', 'type="email" inputmode="email" autocomplete="off"') ?></div></section>
        <section><h2>Seus dados</h2><div class="fields">
            <?= $field('name', 'Nome e sobrenome', $customer ? $customer->fullName() : '', 'autocomplete="name" required') ?>
            <?= $field('email', 'Seu e-mail', $customer->email ?? '', 'type="email" autocomplete="email" inputmode="email" required') ?>
            <?= $field('document', 'CPF ou CNPJ', $customer->document ?? '', 'inputmode="numeric" data-mask="document" required') ?>
            <?= $field('phone', 'Celular com DDD', $customer->phone_cell ?? '', 'type="tel" autocomplete="tel-national" data-mask="phone" required') ?></div></section>
        <section><h2>Pagamento</h2><div class="options" role="radiogroup" aria-label="Forma de pagamento"><?php foreach ($payments as $key => $option): ?><label class="option" data-min="<?= (int)($limits[$key]['min'] ?? 0) ?>" data-max="<?= (int)($limits[$key]['max'] ?? 0) ?>"><input type="radio" name="payment" value="<?= $e($key) ?>" <?= count($payments) === 1 ? 'checked' : '' ?>><span><strong><?= $e($option['label']) ?></strong><small><?= $e($option['hint']) ?></small></span></label><?php endforeach; ?></div><p class="notice" data-no-payment <?= $payments ? 'hidden' : '' ?>><?= Payments::options() ? 'Nenhuma forma de pagamento aceita este valor. Escolha outro.' : 'Nenhuma forma de pagamento está ligada. Ative em Integrações, no painel.' ?></p><span class="field-error" id="erro-payment"></span></section>
    </div>
    <aside class="summary"><h2>Como fica</h2><?php $this->insert('components/partials/voucher-card', ['amount' => $first ? Money::format($first) : Money::format(0), 'to' => 'Quem vai ganhar', 'from' => $customer->first_name ?? 'Você', 'message' => '']) ?>
        <dl><dt class="total">Total</dt><dd class="total" data-show="value"><?= Money::format($first ?? 0) ?></dd></dl>
        <button class="button button--big">Comprar vale-presente</button><p class="field-error" data-form-error role="alert"></p>
        <ul class="gift-rules"><li><strong><?= Vouchers::term($rules->months) ?></strong></li><li>Dá para usar aos poucos, e o que sobrar continua no vale.</li><li>Paga produtos e entrega no site. Não vira dinheiro.</li><li>Desistiu? Em até <?= Policies::returns()['regret'] ?> dias, se o vale não foi usado, devolvemos o valor.</li></ul>
        <p class="hint">Ao comprar, você aceita os <?= $policy('termos', 'termos de compra') ?>. Seus dados e os de quem vai ganhar são usados só para entregar o vale, como explica a <?= $policy('privacidade', 'política de privacidade') ?>.</p></aside>
</form></div>
<?php $this->start('scripts'); ?><script src="<?= Layouts::asset('js/vale.js') ?>" defer></script><?php $this->stop(); ?>
