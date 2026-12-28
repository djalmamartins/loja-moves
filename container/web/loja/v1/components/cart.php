<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$missing = $freeOver ? $freeOver - $cart->total : 0;
?>
<div class="wrap page"><h1>Carrinho</h1>
<?php if ($cart->notice): ?><p class="notice"><?= $e($cart->notice) ?></p><?php endif; ?>
<?php if (!$cart->items): ?><div class="empty"><h2>Seu carrinho está vazio</h2><p>Escolha uma peça e ela aparece aqui.</p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></div>
<?php else: ?><div class="split">
    <section><ul class="lines"><?php foreach ($cart->items as $item): ?><li>
        <?php if ($item->image): ?><img src="<?= image($item->image, 200, 200) ?>" alt="" width="200" height="200"><?php else: ?><span></span><?php endif; ?>
        <div><a href="<?= url("/produto/{$item->slug}?sku=" . rawurlencode($item->sku)) ?>"><strong><?= $e($item->name) ?></strong></a><small><?= $e($item->options_label) ?></small><?php if (!$item->sellable): ?><p class="field-error"><?= $item->available ? "Só temos {$item->available} agora. Reduza a quantidade." : 'Esgotou. Remova para continuar.' ?></p><?php endif; ?>
            <form action="<?= url('/carrinho/atualizar') ?>" method="post" data-ajax data-reload-on-error><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $item->variant_id ?>"><label class="quantity"><span class="visually-hidden">Quantidade de <?= $e($item->name) ?></span><input type="number" name="quantity" min="1" max="20" value="<?= (int)$item->quantity ?>" data-autosubmit></label></form></div>
        <div class="lines__end"><strong><?= Money::format($item->total) ?></strong><form action="<?= url('/carrinho/atualizar') ?>" method="post" data-ajax><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= $item->variant_id ?>"><input type="hidden" name="quantity" value="0"><button class="icon-button" aria-label="Remover <?= $e($item->name) ?>"><svg><use href="#i-trash"/></svg></button></form></div></li><?php endforeach; ?><?php if ($cart->gift): ?><li class="lines__gift"><?php if ($cart->gift->image): ?><img src="<?= image($cart->gift->image, 200, 200) ?>" alt="" width="200" height="200"><?php else: ?><span></span><?php endif; ?><div><strong><?= $e($cart->gift->name) ?></strong><small><?= $e($cart->gift->options_label) ?></small><small>Brinde desta compra</small></div><div class="lines__end"><strong>Grátis</strong></div></li><?php endif; ?></ul></section>
    <aside class="summary"><h2>Resumo</h2>
        <?php if ($missing > 0): ?><p class="summary__free">Faltam <strong><?= Money::format($missing) ?></strong> para o frete grátis.</p><?php elseif ($freeOver): ?><p class="summary__free">Você ganhou frete grátis na entrega mais barata.</p><?php endif; ?>
        <?php if ($cart->hint): ?><p class="summary__hint"><?= $e($cart->hint) ?></p><?php endif; ?>
        <?php if ($cart->gift_hint): ?><p class="summary__hint"><?= $e($cart->gift_hint) ?></p><?php endif; ?>
        <dl><dt>Produtos</dt><dd><?= Money::format($cart->subtotal) ?></dd><?php if ($cart->promo->discount): ?><dt><?= $e($cart->promo->label) ?></dt><dd>-<?= Money::format($cart->promo->discount) ?></dd><?php endif; ?><?php if ($cart->coupon): ?><dt>Cupom <?= $e($cart->coupon->code) ?></dt><dd><?= $cart->coupon->type === 'free_shipping' ? 'Frete grátis' : '-' . Money::format($cart->coupon_discount) ?></dd><?php endif; ?><dt class="total">Total sem frete</dt><dd class="total"><?= Money::format($cart->total) ?></dd><?php if ($cart->pix_offer): ?><dt class="price__pix">No Pix</dt><dd class="price__pix"><?= Money::format($cart->total - $cart->pix_offer) ?></dd><?php endif; ?></dl><?php if ($offer = Pricing::labels($cart->total)['installments']): ?><p class="hint">Ou <?= $offer ?>.</p><?php endif; ?>
        <form class="inline" action="<?= url('/carrinho/cupom') ?>" method="post" data-ajax><?= csrf_input() ?><?php if ($cart->coupon): ?><input type="hidden" name="code" value=""><button class="link">Remover cupom <?= $e($cart->coupon->code) ?></button><?php else: ?><input name="code" aria-label="Cupom de desconto" placeholder="Cupom de desconto" maxlength="40"><button class="button button--line">Usar</button><?php endif; ?></form>
        <form class="freight" action="<?= url('/frete') ?>" method="post" data-freight <?= $zipcode ? 'data-now' : '' ?>><?= csrf_input() ?><label for="cep">Entrega</label><div><input id="cep" name="zipcode" inputmode="numeric" autocomplete="postal-code" data-mask="cep" placeholder="00000-000" value="<?= $e($zipcode) ?>" required><button class="button button--line">Calcular</button></div><ul class="freight__quotes" aria-live="polite"></ul></form>
        <?php if ($cart->sellable): ?><a class="button button--big" href="<?= url('/finalizar') ?>">Finalizar compra</a><?php else: ?><p class="field-error">Ajuste os itens marcados para continuar.</p><?php endif; ?>
        <a class="summary__back" href="<?= url('/loja') ?>">Continuar comprando</a></aside>
</div><?php endif; ?></div>
<?php if ($suggestions): ?><section class="wrap section section--last"><header class="section__head"><h2>Combina com o seu carrinho</h2></header><div class="grid"><?php foreach ($suggestions as $item) $this->insert('components/partials/card', ['item' => $item]); ?></div></section><?php endif; ?>
