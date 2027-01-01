<?php
use Source\Services\Shop\CheckoutLook;
use Source\Services\Shop\Gifts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Promotions;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$field = static function (string $name, string $label, string $value = '', string $extra = '') use ($e): string {
    return "<label class=\"field field--{$name}\">{$label}<input name=\"{$name}\" value=\"{$e($value)}\" {$extra} aria-describedby=\"erro-{$name}\"><span class=\"field-error\" id=\"erro-{$name}\"></span></label>";
};
?>
<?php if ($css = CheckoutLook::css($look)): ?><style><?= $css ?></style><?php endif; ?>
<div class="wrap page checkout"><h1>Finalizar compra</h1>
<form class="split" action="<?= url('/finalizar') ?>" method="post" data-ajax data-checkout data-subtotal="<?= $cart->total ?>" data-voucher="<?= $cart->voucher ?>" data-cover="<?= $cart->cover ?>" data-pix="<?= $cart->pix_offer ?>" <?= $reminder || isset($whatsapp['marketing']) ? 'data-remember="' . url('/carrinho/contato') . '"' : '' ?> novalidate><?= csrf_input() ?><input type="hidden" name="checkout_key" value="<?= $checkoutKey ?>"><input type="hidden" name="expected_total" value="<?= $cart->total ?>"><input type="hidden" name="expected_gifts" value="<?= $e(Gifts::signature($cart->gifts)) ?>">
    <div class="steps">
        <section><h2>Seus dados</h2><?php if (!$customer): ?><p class="hint">Já tem conta? <a href="<?= url('/conta/entrar?ir=finalizar') ?>">Entre</a>. Não precisa de conta para comprar.</p><?php endif; ?><div class="fields">
            <?= $field('name', 'Nome e sobrenome', $customer ? $customer->fullName() : '', 'autocomplete="name" required') ?>
            <?= $field('email', 'E-mail', $customer->email ?? '', 'type="email" autocomplete="email" inputmode="email" required') ?>
            <?= $field('document', 'CPF ou CNPJ', $customer->document ?? '', 'autocapitalize="characters" autocomplete="off" spellcheck="false" data-mask="document" required') ?>
            <?= $field('phone', 'Celular com DDD', $customer->phone_cell ?? '', 'type="tel" autocomplete="tel-national" data-mask="phone" required') ?></div><?php if ($reminder): ?><p class="hint">Se você parar no meio, podemos mandar um lembrete do carrinho para este e-mail.</p><?php endif; ?><?php $this->insert('components/partials/whatsapp', ['questions' => $whatsapp ?? [], 'cart' => $whatsappCart ?? false]) ?></section>
        <section><h2>Entrega</h2><div class="fields fields--address">
            <?= $field('zipcode', 'CEP', (string)$zipcode, 'inputmode="numeric" autocomplete="postal-code" data-mask="cep" required') ?></div>
            <div class="options" data-quotes role="radiogroup" aria-label="Opções de entrega"><p class="hint">Informe o CEP para ver prazos e preços.</p></div><span class="field-error" id="erro-shipping"></span>
            <div class="fields fields--address" data-address>
            <?= $field('street', 'Rua', $address->street ?? '', 'autocomplete="address-line1"') ?><?= $field('number', 'Número', $address->number ?? '') ?><?= $field('complement', 'Complemento', $address->complement ?? '') ?>
            <?= $field('district', 'Bairro', $address->district ?? '') ?><?= $field('city', 'Cidade', $address->city ?? '', 'autocomplete="address-level2"') ?></div></section>
        <?php if ($cart->total > 0 || $payments): ?><section data-payment><h2>Pagamento</h2><div class="options" role="radiogroup" aria-label="Forma de pagamento"><?php foreach ($payments as $key => $option): ?><label class="option"><input type="radio" name="payment" value="<?= $e($key) ?>" <?= count($payments) === 1 || ($look['preselect'] && $key === array_key_first($payments)) ? 'checked' : '' ?>><span><strong><?= $e($option['label']) ?></strong><small><?= $e($option['hint']) ?></small></span><?php if ($cart->pix_offer && Pricing::isPix($key)): ?><b class="price__pix">-<?= Promotions::percentLabel(Pricing::pixPercent()) ?></b><?php endif; ?></label><?php endforeach; ?></div><span class="field-error" id="erro-payment"></span><?php if (!$payments): ?><p class="notice"><?= Payments::options() ? 'Nenhuma forma de pagamento aceita este valor. Fale com a gente pelo atendimento.' : 'Nenhuma forma de pagamento está ligada. Ative em Integrações, no painel.' ?></p><?php endif; ?></section><?php endif; ?>
        <?php if ($look['note']): ?><section><label class="field">Observação para a loja (opcional)<textarea name="note" rows="2" maxlength="500"></textarea></label></section><?php endif; ?>
    </div>
    <aside class="summary"><h2>Seu pedido</h2><ul class="mini"><?php foreach ($cart->items as $item): ?><li><span><?= (int)$item->quantity ?>× <?= $e($item->name) ?><small><?= $e($item->options_label) ?></small></span><span><?= Money::format($item->total) ?></span></li><?php endforeach; ?><?php foreach ($cart->gifts as $gift): ?><li><span>1× <?= $e($gift->name) ?><small>Brinde</small></span><span>Grátis</span></li><?php endforeach; ?></ul>
        <dl><dt>Produtos</dt><dd><?= Money::format($cart->subtotal) ?></dd><?php if ($cart->promo->discount): ?><dt><?= $e($cart->promo->label) ?></dt><dd>-<?= Money::format($cart->promo->discount) ?></dd><?php endif; ?><?php if ($cart->coupon_discount): ?><dt>Cupom <?= $e($cart->coupon->code) ?></dt><dd>-<?= Money::format($cart->coupon_discount) ?></dd><?php endif; ?><?php if ($cart->credit > $cart->voucher): ?><dt>Saldo usado</dt><dd>-<?= Money::format($cart->credit - $cart->voucher) ?></dd><?php endif; ?><?php if ($cart->pix_offer): ?><dt data-pix-row hidden>Desconto no Pix</dt><dd data-pix-row hidden>-<?= Money::format($cart->pix_offer) ?></dd><?php endif; ?><dt>Entrega</dt><dd data-shipping-price>a calcular</dd><?php if ($cart->voucher + $cart->cover): ?><dt data-voucher-row>Vale usado</dt><dd data-voucher-row data-voucher-used>-<?= Money::format($cart->voucher) ?></dd><?php endif; ?><dt class="total">Total</dt><dd class="total" data-total><?= Money::format($cart->total) ?></dd></dl>
        <button class="button button--big"><?= $e($look['button_text'] ?: 'Fazer pedido') ?></button><p class="field-error" data-form-error role="alert"></p><?php if ($look['message'] !== ''): ?><p class="summary__message"><?= $e($look['message']) ?></p><?php endif; ?>
        <?php $policies = Policies::addresses(); $policy = static fn(string $key, string $name): string => isset($policies[$key]) ? '<a href="' . $e($policies[$key]) . '" target="_blank">' . $name . '</a>' : $name; ?><p class="hint">Ao fazer o pedido, você aceita os <?= $policy('termos', 'termos de compra') ?>. Você pode desistir em até <?= Policies::returns()['regret'] ?> dias depois de receber: veja <?= $policy('trocas', 'trocas e devoluções') ?>. Seus dados são usados como explica a <?= $policy('privacidade', 'política de privacidade') ?>.</p></aside>
</form></div>
