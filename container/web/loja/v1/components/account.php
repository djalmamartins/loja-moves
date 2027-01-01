<?php
use Source\Services\Shop\Credits;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Referrals;
$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<div class="wrap page"><h1>Olá, <?= $e($customer->first_name) ?></h1><div class="split"><section><h2>Seus pedidos</h2>
    <?php if (!$orders): ?><div class="empty"><p>Você ainda não tem pedidos nesta conta.</p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></div><?php endif; ?>
    <ul class="orders"><?php foreach ($orders as $order): ?><li><a href="<?= url("/pedido/{$order->public_token}") ?>"><strong><?= $order->number ?></strong><span><?= date_fmt($order->created_at, 'd/m/Y') ?></span><span><?= Orders::LABELS[$order->status] ?></span><span><?= Money::format(Money::cents($order->total)) ?></span></a></li><?php endforeach; ?></ul></section>
    <aside class="summary summary--account"><?php if ($balance || $credits): ?><h2>Seu saldo</h2><p class="price price--big"><?= Money::format($balance) ?></p><ul class="mini"><?php foreach ($credits as $credit): ?><li><span><?= $e(Credits::label($credit)) ?><small><?= $credit->waiting ? 'Libera em ' . date_fmt($credit->available_at, 'd/m/Y') : \Source\Services\Shop\Vouchers::until($credit->expires_at) ?></small></span><span><?= Money::format(Money::cents($credit->amount) - Money::cents($credit->used)) ?></span></li><?php endforeach; ?></ul><p class="hint">Use no carrinho da próxima compra.</p><?php endif; ?>
        <?php if ($refer): ?><h2>Indique e ganhe</h2><p>Seu amigo ganha <?= Referrals::label($refer->friend_type, $refer->friend) ?> de desconto na primeira compra, e você ganha <?= Referrals::label($refer->reward_type, $refer->reward) ?><?= $refer->reward_type === 'percent' ? ' do que ele pagar' : '' ?> de crédito.</p><p><a class="button button--line" href="<?= url('/indique') ?>">Indicar amigos</a></p><?php endif; ?>
        <?php if ($reseller !== null): ?><h2>Atacado</h2><p><?= ['pending' => 'Seu cadastro está com a loja para aprovação.', 'approved' => 'Você compra com preço de atacado.', 'rejected' => 'Seu cadastro não foi aprovado.'][$reseller->status ?? ''] ?? 'Compra para revender?' ?><?php if (($reseller->status ?? '') !== 'approved'): ?> <a href="<?= url('/atacado') ?>"><?= $reseller ? 'Ver cadastro' : 'Peça seu cadastro' ?></a><?php endif; ?></p><?php endif; ?>
        <h2>Seus dados</h2><form class="stack" action="<?= url('/conta') ?>" method="post" data-ajax><?= csrf_input() ?><label class="field">Nome e sobrenome<input name="name" value="<?= $e($customer->fullName()) ?>" autocomplete="name" required></label><label class="field">Celular com DDD<input name="phone" value="<?= $e($customer->phone_cell) ?>" data-mask="phone" type="tel"></label><p class="hint"><?= $e($customer->email) ?></p><button class="button button--line">Salvar</button></form>
        <form action="<?= url('/conta/sair') ?>" method="post" data-ajax><?= csrf_input() ?><button class="link">Sair da conta</button></form></aside></div></div>
