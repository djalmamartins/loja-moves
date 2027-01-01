<?php
/** Chegada pelo link de um amigo. O desconto fica guardado neste navegador e entra sozinho no carrinho. */
use Source\Services\Shop\Money;
use Source\Services\Shop\Referrals;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<div class="wrap page page--text"><p class="eyebrow"><?= $e($owner->first_name) ?> indicou você</p><h1><?= Referrals::label($rules->friend_type, $rules->friend) ?> de desconto na sua primeira compra</h1>
<p>Escolha o que quiser: o desconto entra sozinho no carrinho<?= $rules->minimum ? ' quando os produtos somarem ' . Money::format($rules->minimum) : '' ?>.</p>
<p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></p>
<p class="hint">Vale para quem ainda não comprou aqui, uma vez por pessoa, e não soma com outro cupom. Alguns produtos podem ficar fora da promoção. O link fica guardado neste navegador por 30 dias. Em outro aparelho, use o cupom <?= $e($owner->code) ?>.</p></div>
