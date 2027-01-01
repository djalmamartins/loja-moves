<?php
use Source\Services\Shop\CheckoutLook;
use Source\Services\Shop\Gifts;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Promotions;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$field = static function (string $name, string $label, string $value = '', string $extra = '') use ($e): string {
    return "<label class=\"field field--{$name}\">{$label}<input name=\"{$name}\" value=\"{$e($value)}\" {$extra} aria-describedby=\"erro-{$name}\"><span class=\"field-error\" id=\"erro-{$name}\"></span></label>";
};
$page = url("/comprar/{$link->token}");
$pickup = (bool)$quote?->pickup;
$first = explode(' ', $known['name'])[0];
?>
<?php if ($css = CheckoutLook::css($look)): ?><style><?= $css ?></style><?php endif; ?>
<div class="wrap page checkout"><h1><?= $first !== '' ? $e($first) . ', seu pedido está pronto' : 'Seu pedido está pronto' ?></h1>
<p class="notice">Confira os produtos, complete seus dados e escolha como pagar. Este link vale até <strong><?= date_fmt($link->expires_at, 'd/m \à\s H:i') ?></strong>.<?= $cart->held ? ' Até lá, as peças estão reservadas para você.' : '' ?></p>
<?php if ($link->message): ?><p class="notice sale-message"><strong>Recado da loja:</strong> <?= nl2br($e($link->message)) ?></p><?php endif; ?>
<form class="split" action="<?= $page ?>" method="post" data-ajax data-checkout data-subtotal="<?= $cart->total ?>" data-pix="<?= $cart->pix_offer ?>" data-quotes-url="<?= $page ?>/frete" <?= $quote ? 'data-shipping="' . $quote->price . '"' : '' ?> novalidate><?= csrf_input() ?><input type="hidden" name="expected_gifts" value="<?= $e(Gifts::signature($cart->gifts)) ?>"><input type="hidden" name="expected_total" value="<?= $cart->total + (int)$quote?->price ?>">
    <div class="steps">
        <section><h2>Produtos</h2><ul class="lines sale-lines"><?php foreach ($cart->items as $item): ?><li><?php if ($item->image): ?><img src="<?= image($item->image, 200, $high = Layouts::height($item->image, 200)) ?>" alt="" width="200" height="<?= $high ?>"><?php endif; ?><span><strong><?= $e($item->name) ?></strong><small><?= $e($item->options_label) ?></small><small><?= (int)$item->quantity ?> × <?= Money::format($item->unit) ?></small></span><b><?= Money::format($item->total) ?></b></li><?php endforeach; ?><?php foreach ($cart->gifts as $gift): ?><li><?php if ($gift->image): ?><img src="<?= image($gift->image, 200, $high = Layouts::height($gift->image, 200)) ?>" alt="" width="200" height="<?= $high ?>"><?php endif; ?><span><strong><?= $e($gift->name) ?></strong><small>Brinde</small></span><b>Grátis</b></li><?php endforeach; ?></ul></section>
        <section><h2>Seus dados</h2><div class="fields">
            <?= $field('name', 'Nome e sobrenome', $known['name'], 'autocomplete="name" required') ?>
            <?= $field('email', 'E-mail', $known['email'], 'type="email" autocomplete="email" inputmode="email" required') ?>
            <?= $field('document', 'CPF ou CNPJ', '', 'autocapitalize="characters" autocomplete="off" spellcheck="false" data-mask="document" ' . ($hint !== '' ? 'placeholder="Já informado: ' . $hint . '"' : 'required')) ?>
            <?= $field('phone', 'Celular com DDD', $known['phone'], 'type="tel" autocomplete="tel-national" data-mask="phone" required') ?></div><?php $this->insert('components/partials/whatsapp', ['questions' => $whatsapp, 'cart' => false]) ?></section>
        <section><h2>Entrega</h2>
            <?php if ($quote): ?><p class="sale-delivery"><span><strong><?= $e($quote->label) ?></strong><small><?= $e($quote->label === 'Entregue na hora' ? '' : $quote->deadline()) ?></small></span><b><?= $quote->price ? Money::format($quote->price) : 'Grátis' ?></b></p><?php endif; ?>
            <?php if (!$pickup): ?><div class="fields fields--address"><?= $field('zipcode', 'CEP', $known['zipcode'], 'inputmode="numeric" autocomplete="postal-code" data-mask="cep" ' . ($link->delivery === 'quoted' ? 'readonly' : 'required')) ?></div>
            <?php if ($link->delivery === 'quoted'): ?><p class="hint sale-zip">O frete foi calculado para este CEP. Se for outro, fale com a loja.</p><?php endif; ?>
            <?php if (!$quote): ?><div class="options" data-quotes role="radiogroup" aria-label="Opções de entrega"><p class="hint">Informe o CEP para ver prazos e preços.</p></div><span class="field-error" id="erro-shipping"></span><?php endif; ?>
            <div class="fields fields--address" data-address>
            <?= $field('street', 'Rua', $known['street'], 'autocomplete="address-line1"') ?><?= $field('number', 'Número', $known['number']) ?><?= $field('complement', 'Complemento', $known['complement']) ?>
            <?= $field('district', 'Bairro', $known['district']) ?><?= $field('city', 'Cidade', $known['city'], 'autocomplete="address-level2"') ?></div><?php endif; ?></section>
        <?php if ($cart->total > 0 || $payments): ?><section><h2>Pagamento</h2><div class="options" role="radiogroup" aria-label="Forma de pagamento"><?php foreach ($payments as $key => $option): ?><label class="option"><input type="radio" name="payment" value="<?= $e($key) ?>" <?= count($payments) === 1 || ($look['preselect'] && $key === array_key_first($payments)) ? 'checked' : '' ?>><span><strong><?= $e($option['label']) ?></strong><small><?= $e($option['hint']) ?></small></span><?php if ($cart->pix_offer && Pricing::isPix($key)): ?><b class="price__pix">-<?= Promotions::percentLabel(Pricing::pixPercent()) ?></b><?php endif; ?></label><?php endforeach; ?></div><span class="field-error" id="erro-payment"></span><?php if (!$payments): ?><p class="notice">A loja ainda não tem uma forma de pagamento para este valor. Fale com ela pela conversa.</p><?php endif; ?></section><?php endif; ?>
        <section><label class="field">Observação para a loja (opcional)<textarea name="note" rows="2" maxlength="500"></textarea></label></section>
    </div>
    <aside class="summary"><h2>Total</h2>
        <dl><dt>Produtos</dt><dd><?= Money::format($cart->subtotal) ?></dd><?php if ($cart->promo->discount): ?><dt><?= $e($cart->promo->label) ?></dt><dd>-<?= Money::format($cart->promo->discount) ?></dd><?php endif; ?><?php if ($cart->manual): ?><dt>Desconto combinado</dt><dd>-<?= Money::format($cart->manual) ?></dd><?php endif; ?><?php if ($cart->pix_offer): ?><dt data-pix-row hidden>Desconto no Pix</dt><dd data-pix-row hidden>-<?= Money::format($cart->pix_offer) ?></dd><?php endif; ?><dt>Entrega</dt><dd data-shipping-price><?= $quote ? ($quote->price ? Money::format($quote->price) : 'Grátis') : 'a calcular' ?></dd><dt class="total">Total</dt><dd class="total" data-total><?= Money::format($cart->total + (int)$quote?->price) ?></dd></dl>
        <?php if ($cart->sellable): ?><button class="button button--big">Confirmar e pagar</button><?php else: ?><ul class="summary__blocks"><?php foreach ($cart->blocks as $block): ?><li><?= $e($block) ?></li><?php endforeach; ?><?php foreach ($cart->items as $item): if (!$item->sellable): ?><li><?= $e($item->name) ?> não está mais disponível nesta quantidade.</li><?php endif; endforeach; ?><li>Fale com a loja pela conversa para receber outro link.</li></ul><?php endif; ?><p class="field-error" data-form-error role="alert"></p>
        <p class="hint">Ao confirmar, você aceita os <a href="<?= url('/p/termos') ?>">termos de compra</a> e a <a href="<?= url('/p/privacidade') ?>">política de privacidade</a>.</p></aside>
</form></div>
