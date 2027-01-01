<?php
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Returns;

$this->layout('layouts/studio');
$max = max(1, ...array_values($series));
$peak = array_search($max, $series, true);
$cents = Money::cents($month->total);
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vendas</p><h1 class="studio-page-title">Visão da loja</h1><p class="studio-page-description">Vendas, pedidos para enviar e peças acabando.</p></div>
    <?php if ($user->can('shop.catalog')): ?><a class="studio-btn primary" href="<?= url('/painel/loja/produto') ?>"><ion-icon name="add-outline"></ion-icon>Novo produto</a><?php endif; ?></section>
<?php if ($failedJobs): ?><p class="loja-note"><strong><?= $failedJobs ?> sincronização(ões) com falha.</strong> Veja o motivo em Log e confira as credenciais em Pagamentos, Entregas ou Integrações.</p><?php endif; ?>
<section class="loja-kpis">
    <a href="<?= url('/painel/loja/pedidos') ?>"><span>Vendas em 30 dias</span><strong><?= Money::format($cents) ?></strong></a>
    <a href="<?= url('/painel/loja/pedidos') ?>"><span>Pedidos pagos em 30 dias</span><strong><?= (int)$month->orders ?></strong></a>
    <div><span>Valor médio por pedido</span><strong><?= Money::format($month->orders ? intdiv($cents, (int)$month->orders) : 0) ?></strong></div>
    <a href="<?= url('/painel/loja/pedidos?status=paid') ?>"><span>Para enviar</span><strong><?= $toShip ?></strong></a>
    <a href="<?= url('/painel/loja/pedidos?status=pending') ?>"><span>Aguardando pagamento</span><strong><?= $waiting ?></strong></a>
    <?php if ($returns = Returns::waiting()): ?><a href="<?= url('/painel/loja/trocas') ?>"><span>Trocas para responder</span><strong><?= $returns ?></strong></a><?php endif; ?>
</section>
<div class="loja-cols">
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Vendas pagas nos últimos 14 dias</h2></header>
            <?php if (array_sum($series)): ?>
                <div class="loja-chart"><?php $at = 0; foreach ($series as $day => $value): ?><button type="button" class="<?= $day === $peak ? 'peak' : '' ?>" style="--v:<?= round($value / $max * 100, 1) ?>%;--x:<?= round(($at++ + .5) / count($series), 4) ?>" aria-label="<?= date_fmt($day, 'd/m') ?>: <?= Money::format($value) ?>"><i></i><b><?= date_fmt($day, 'd/m') ?> · <?= Money::format($value) ?></b></button><?php endforeach; ?></div>
                <div class="loja-axis"><span><?= date_fmt(array_key_first($series), 'd/m') ?></span><span>hoje</span></div>
            <?php else: ?><div class="studio-empty">Nenhuma venda paga neste período.</div><?php endif; ?>
        </section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Pedidos recentes</h2><a class="studio-btn ghost" href="<?= url('/painel/loja/pedidos') ?>">Ver todos</a></header>
            <?php if (!$recent): ?><div class="studio-empty">Os pedidos aparecem aqui assim que chegarem.</div><?php else: ?>
            <div class="studio-table-wrap"><table class="studio-table"><tbody><?php foreach ($recent as $order): ?><tr>
                <td><a href="<?= url("/painel/loja/pedido/{$order->id}") ?>"><strong><?= $order->number ?></strong></a><small><?= date_fmt($order->created_at, 'd/m H:i') ?></small></td>
                <td><?= htmlspecialchars((string)$order->customer_name) ?></td><td><span class="loja-status <?= $order->status ?>"><?= Orders::LABELS[$order->status] ?></span></td><td><strong><?= Money::format(Money::cents($order->total)) ?></strong></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
    </div>
    <div>
        <?php if ($attention): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Precisa da sua atenção</h2></header><ul class="loja-list"><?php foreach ($attention as $event): ?><li><span><a href="<?= url("/painel/loja/pedido/{$event->order_id}") ?>"><?= $event->number ?></a><small><?= htmlspecialchars((string)$event->message) ?></small></span></li><?php endforeach; ?></ul></section><?php endif; ?>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Estoque acabando</h2></header>
            <?php if (!$low): ?><div class="studio-empty">Nenhuma peça com 3 unidades ou menos.</div><?php endif; ?>
            <ul class="loja-list"><?php foreach ($low as $item): ?><li><span><a href="<?= url("/painel/loja/produto/{$item->product_id}") ?>"><?= htmlspecialchars((string)$item->name) ?></a><small><?= htmlspecialchars(Catalog::optionsLabel($item->options_json) ?: $item->sku) ?></small></span><strong><?= max(0, (int)$item->available) ?></strong></li><?php endforeach; ?></ul>
        </section>
    </div>
</div>
