<?php
use Source\Services\Shop\Channels;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;

$this->layout('layouts/studio');
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja</p><h1 class="studio-page-title">Pedidos</h1><p class="studio-page-description">Vendas da loja e dos marketplaces na mesma lista.</p></div></section>
<section class="studio-panel"><header class="studio-panel-header"><form class="studio-list-filter ajax_off" method="get"><label><ion-icon name="search-outline"></ion-icon><input class="studio-input" type="search" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Número, cliente, e-mail ou rastreio"></label>
    <select class="studio-select" name="status" aria-label="Situação" onchange="this.form.submit()"><option value="">Todas as situações</option><?php foreach (Orders::LABELS as $key => $label): ?><option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select><button class="studio-btn">Buscar</button></form></header>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Pedido</th><th>Cliente</th><th>Canal</th><th>Situação</th><th>Total</th></tr></thead><tbody>
    <?php if (!$orders): ?><tr><td colspan="5"><div class="studio-empty"><?= $search || $status ? 'Nada encontrado com esse filtro.' : 'Os pedidos aparecem aqui assim que chegarem.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($orders as $order): ?><tr><td><a href="<?= url("/painel/loja/pedido/{$order->id}") ?>"><strong><?= $order->number ?></strong></a><small><?= date_fmt($order->created_at, 'd/m/Y H:i') ?></small></td><td><?= htmlspecialchars($order->customer_name) ?><small><?= htmlspecialchars(trim("{$order->ship_city} {$order->ship_state}")) ?></small></td><td><?= Channels::LABELS[$order->channel] ?? htmlspecialchars($order->channel) ?></td><td><span class="loja-status <?= $order->status ?>"><?= Orders::LABELS[$order->status] ?></span></td><td><strong><?= Money::format(Money::cents($order->total)) ?></strong></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?></section>
