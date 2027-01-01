<?php
use Source\Services\Shop\CustomerList;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\SaleLinks;

$this->layout('layouts/studio');
$e = static fn(mixed $v): string => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
$open = $link->status === 'open';
$phone = $customer['phone'];
$name = $order->customer_name ?? $customer['name'];
$products = Money::cents($link->products_total);
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vender pela conversa</p><h1 class="studio-page-title"><?= $name !== '' ? $e($name) : 'Cliente não informado' ?></h1><p class="studio-page-description"><span class="loja-status <?= $order->status ?? ($open ? 'pending' : ($link->status === 'cancelled' ? 'cancelled' : '')) ?>"><?= $order ? Orders::LABELS[$order->status] : SaleLinks::LABELS[$link->status] ?></span> · montado em <?= date_fmt($link->created_at, 'd/m/Y H:i') ?> por <?= $e($seller ?: 'alguém da equipe') ?></p></div><div class="loja-actions"><a class="studio-btn" href="<?= url('/painel/loja/vendas') ?>">Voltar</a><?php if (!$open): ?><a class="studio-btn" href="<?= url("/painel/loja/venda?copiar={$link->id}") ?>">Fazer outro igual</a><?php endif; ?></div></section>
<div class="loja-cols">
    <div>
        <?php if ($open): ?><section class="studio-panel" data-share><header class="studio-panel-header"><div><h2 class="studio-panel-title">Mande para o cliente</h2><p class="loja-help">A loja não envia nada sozinha. Você confere o texto e manda.</p></div></header><div class="loja-gap">
            <div class="sale-copy"><label class="studio-field studio-label">Link de pagamento<input class="studio-input" readonly value="<?= $e(SaleLinks::url($link)) ?>" data-copy-from="link"></label><button class="studio-btn" type="button" data-copy="link">Copiar link</button></div>
            <label class="studio-field studio-label">Mensagem<textarea class="studio-input" rows="11" data-copy-from="text"><?= $e(SaleLinks::invite($link)) ?></textarea></label>
            <div class="loja-actions"><a class="studio-btn primary" href="<?= $e(SaleLinks::whatsapp($link)) ?>" target="_blank" rel="noopener" data-whatsapp="https://wa.me/<?= $phone !== '' ? '55' . $phone : '' ?>"><ion-icon name="logo-whatsapp"></ion-icon>Abrir no WhatsApp</a><button class="studio-btn" type="button" data-copy="text">Copiar mensagem</button></div>
            <p class="loja-help"><?= $phone !== '' ? 'Abre a conversa com ' . $e(CustomerList::phone($phone)) . '.' : 'Sem o celular do cliente, o WhatsApp pergunta para quem mandar.' ?> Para o Instagram, copie a mensagem e cole na conversa.</p>
        </div></section>
        <?php elseif ($order): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Pedido <?= $e($order->number) ?></h2><strong><?= Money::format(Money::cents($order->total)) ?></strong></header><p class="loja-help" style="margin:0 0 14px"><?= $order->status === 'pending' ? 'O cliente confirmou o pedido e ainda não pagou.' : ($order->paid_at ? 'Pago em ' . date_fmt($order->paid_at, 'd/m/Y H:i') . '.' : 'Situação: ' . Orders::LABELS[$order->status] . '.') ?></p><div class="loja-actions"><?php if ($user->can('shop.orders')): ?><a class="studio-btn primary" href="<?= url("/painel/loja/pedido/{$order->id}") ?>">Abrir o pedido</a><?php endif; ?><a class="studio-btn" href="<?= url("/pedido/{$order->public_token}") ?>" target="_blank" rel="noopener">Ver como o cliente vê</a></div></section>
        <?php else: ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $link->status === 'expired' ? 'O link venceu' : 'O link foi cancelado' ?></h2></header><p class="loja-help" style="margin:0">Encerrado em <?= date_fmt($link->closed_at, 'd/m/Y H:i') ?>. Quem abrir vê um aviso para pedir outro. As peças que estavam reservadas voltaram ao estoque.</p></section><?php endif; ?>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Produtos</h2></header><div class="studio-table-wrap"><table class="studio-table loja-lines"><tbody><?php foreach ($items as $item): ?><tr><td><div class="loja-item"><?php if ($item['image']): ?><img class="loja-thumb" src="<?= image($item['image'], 120, 120) ?>" alt=""><?php endif; ?><span><strong><?= $e($item['name']) ?></strong><small><?= $e($item['options']) ?></small></span></div></td><td><?= (int)$item['quantity'] ?> un.</td><td><strong><?= Money::format($item['total']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div>
            <?php
            // Com o pedido feito, valem os números dele: o cliente pode ter escolhido a entrega ou pago no Pix.
            $sum = $order ? Money::cents($order->subtotal) : array_sum(array_column($items, 'total'));
            $manual = Money::cents($link->manual_discount);
            $discounts = $order ? Orders::discounts($order) : array_filter(['Promoções da loja' => max(0, $sum - $products - $manual), 'Desconto combinado' => $manual]);
            $delivery = $order->shipping_label ?? $quote?->label;
            $freight = $order ? Money::cents($order->shipping) : (int)$quote?->price;
            $total = $order ? Money::cents($order->total) : $products + $freight;
            ?>
            <dl class="loja-totals"><dt>Subtotal</dt><dd><?= Money::format($sum) ?></dd><?php foreach ($discounts as $label => $value): ?><dt><?= $e($label) ?></dt><dd>-<?= Money::format($value) ?></dd><?php endforeach; ?><dt>Entrega<?= $delivery ? ': ' . $e($delivery) : '' ?></dt><dd><?= $delivery ? ($freight ? Money::format($freight) : 'Grátis') : 'o cliente escolhe' ?></dd><dt class="total">Total</dt><dd class="total"><?= Money::format($total) ?><?= $delivery ? '' : ' + entrega' ?></dd></dl></section>
    </div>
    <div>
        <?php if ($open): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Prazo e reserva</h2></header><dl class="loja-facts"><dt>Vale até</dt><dd><?= date_fmt($link->expires_at, 'd/m/Y H:i') ?></dd><dt>Peças</dt><dd><?= $held ? 'Reservadas até o fim do prazo' : 'Não reservadas: podem acabar antes' ?></dd><dt>Cliente</dt><dd><?= $link->opened_at ? 'Abriu em ' . date_fmt($link->opened_at, 'd/m H:i') : 'Ainda não abriu' ?></dd></dl>
            <form class="sale-cancel" method="post" action="<?= url("/painel/loja/venda/{$link->id}") ?>"><?= csrf_input() ?><input type="hidden" name="action" value="cancel"><button class="studio-btn danger" data-confirm-submit="Cancelar este link? Quem abrir não consegue mais pagar, e as peças reservadas voltam ao estoque.">Cancelar link</button></form></section><?php endif; ?>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Cliente</h2></header><address class="loja-address"><?= implode('<br>', array_map($e, array_filter([$name, $order->customer_email ?? $customer['email'], CustomerList::phone($order->customer_phone ?? $phone)]))) ?: 'O cliente completa os dados no link.' ?></address><dl class="loja-facts sale-facts"><dt>Origem</dt><dd><?= SaleLinks::ORIGINS[$link->origin] ?? $e($link->origin) ?></dd></dl></section>
        <?php if ($link->message || $link->note): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Observações</h2></header><dl class="loja-facts"><?php if ($link->message): ?><dt>Para o cliente</dt><dd><?= nl2br($e($link->message)) ?></dd><?php endif; ?><?php if ($link->note): ?><dt>Da equipe</dt><dd><?= nl2br($e($link->note)) ?></dd><?php endif; ?></dl></section><?php endif; ?>
    </div>
</div>
<?php $this->start('scripts') ?><?php include __DIR__ . '/partials/sale-assets.php' ?><?php $this->stop() ?>
