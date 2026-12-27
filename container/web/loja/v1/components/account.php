<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<div class="wrap page"><h1>Olá, <?= $e($customer->first_name) ?></h1><div class="split"><section><h2>Seus pedidos</h2>
    <?php if (!$orders): ?><div class="empty"><p>Você ainda não tem pedidos nesta conta.</p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></div><?php endif; ?>
    <ul class="orders"><?php foreach ($orders as $order): ?><li><a href="<?= url("/pedido/{$order->public_token}") ?>"><strong><?= $order->number ?></strong><span><?= date_fmt($order->created_at, 'd/m/Y') ?></span><span><?= Orders::LABELS[$order->status] ?></span><span><?= Money::format(Money::cents($order->total)) ?></span></a></li><?php endforeach; ?></ul></section>
    <aside class="summary"><h2>Seus dados</h2><form class="stack" action="<?= url('/conta') ?>" method="post" data-ajax><?= csrf_input() ?><label class="field">Nome e sobrenome<input name="name" value="<?= $e($customer->fullName()) ?>" autocomplete="name" required></label><label class="field">Celular com DDD<input name="phone" value="<?= $e($customer->phone_cell) ?>" data-mask="phone" type="tel"></label><p class="hint"><?= $e($customer->email) ?></p><button class="button button--line">Salvar</button></form>
        <form action="<?= url('/conta/sair') ?>" method="post" data-ajax><?= csrf_input() ?><button class="link">Sair da conta</button></form></aside></div></div>
