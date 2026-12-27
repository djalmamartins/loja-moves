<?php
use Source\Services\Shop\Channels;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url("/painel/loja/pedido/{$order->id}");
$paidStatuses = ['approved' => 'Aprovado', 'pending' => 'Pendente', 'rejected' => 'Recusado', 'cancelled' => 'Cancelado', 'refunded' => 'Devolvido', 'expired' => 'Vencido'];
$button = static function (string $action, string $label, string $confirm = '', array $fields = [], string $class = '') use ($post, $e): string {
    $hidden = '';
    foreach (['action' => $action] + $fields as $name => $value) $hidden .= '<input type="hidden" name="' . $name . '" value="' . $e($value) . '">';
    return '<form method="post" action="' . $post . '">' . csrf_input() . $hidden . '<button class="studio-btn ' . $class . '"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
};
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Pedidos · <?= Channels::LABELS[$order->channel] ?? $e($order->channel) ?></p><h1 class="studio-page-title"><?= $order->number ?></h1><p class="studio-page-description"><span class="loja-status <?= $order->status ?>"><?= Orders::LABELS[$order->status] ?></span> · feito em <?= date_fmt($order->created_at, 'd/m/Y H:i') ?></p></div><a class="studio-btn" href="<?= url('/painel/loja/pedidos') ?>">Voltar</a></section>
<div class="loja-cols">
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Itens</h2></header>
            <div class="studio-table-wrap"><table class="studio-table"><tbody><?php foreach ($items as $item): ?><tr><td><div class="loja-item"><?php if ($item->image): ?><img class="loja-thumb" src="<?= image($item->image, 120, 120) ?>" alt=""><?php endif; ?><span><strong><?= $e($item->name) ?></strong><small><?= $e(trim("{$item->options_label} · {$item->sku}", ' ·')) ?></small></span></div></td><td><?= (int)$item->quantity ?> × <?= Money::format(Money::cents($item->unit_price)) ?></td><td><strong><?= Money::format(Money::cents($item->total)) ?></strong></td></tr><?php endforeach; ?></tbody></table></div>
            <dl class="loja-totals"><dt>Subtotal</dt><dd><?= Money::format(Money::cents($order->subtotal)) ?></dd>
                <?php if ((float)$order->discount): ?><dt>Desconto <?= $e($order->coupon_code) ?></dt><dd>-<?= Money::format(Money::cents($order->discount)) ?></dd><?php endif; ?>
                <dt>Entrega<?= $order->shipping_label ? ': ' . $e($order->shipping_label) : '' ?></dt><dd><?= Money::format(Money::cents($order->shipping)) ?></dd><dt class="total">Total</dt><dd class="total"><?= Money::format(Money::cents($order->total)) ?></dd></dl></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Próximo passo</h2></header><div class="loja-gap">
            <?php if ($order->status === 'pending'): ?>
                <p class="loja-help">Pagamentos pelo Mercado Pago confirmam sozinhos. Use a confirmação manual para Pix na chave, depois de ver o valor no extrato.</p>
                <div class="loja-actions"><?= $button('confirm_payment', 'Confirmar pagamento', 'Você conferiu que o valor caiu na conta?', [], 'primary') ?><?= $button('refresh', 'Consultar provedor') ?><?= $button('status', 'Cancelar pedido', 'Cancelar o pedido e liberar o estoque?', ['to' => 'cancelled'], 'danger') ?></div>
            <?php elseif (in_array($order->status, ['paid', 'processing'], true)): ?>
                <p class="loja-note" style="margin:0">Emita a nota fiscal antes de postar. A loja ainda não emite NF-e: use o seu emissor e coloque a chave no pacote.</p>
                <div class="loja-actions"><?php if ($order->status === 'paid') echo $button('status', 'Começar separação', '', ['to' => 'processing']); ?><?php if ($order->shipping_provider === 'melhorenvio') echo $button('label', 'Colocar no carrinho do Melhor Envio'); ?></div>
                <form class="loja-actions" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="shipped"><label class="studio-field studio-label">Código de rastreio<input class="studio-input" name="tracking_code"></label><label class="studio-field studio-label">Link de rastreio<input class="studio-input" name="tracking_url" type="url" placeholder="https://"></label><button class="studio-btn primary"><?= $order->shipping_provider === 'retirada' ? 'Pronto para retirar' : 'Marcar como enviado' ?></button></form>
            <?php elseif ($order->status === 'shipped'): ?>
                <p class="loja-help">Rastreio: <?= $e($order->tracking_code ?: 'não informado') ?></p><div class="loja-actions"><?= $button('status', 'Marcar como entregue', '', ['to' => 'delivered'], 'primary') ?></div>
            <?php else: ?><p class="loja-help">Nenhuma ação pendente neste pedido.</p><?php endif; ?>
            <?php if (in_array('refunded', $next, true)): ?><details class="loja-details"><summary>Reembolsar</summary><p class="loja-help">Devolve o valor total. No Mercado Pago o dinheiro volta sozinho; nos outros meios você transfere e a loja só registra. Se o pedido ainda não saiu, as peças voltam ao estoque.</p><?= $button('refund', 'Reembolsar ' . Money::format(Money::cents($order->total)), 'Reembolsar o valor total deste pedido? Não dá para desfazer.', [], 'danger') ?></details><?php endif; ?>
        </div></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Histórico</h2></header><ul class="loja-list"><?php foreach ($events as $event): ?><li><span><?= $e($event->message) ?><small><?= date_fmt($event->created_at, 'd/m/Y H:i') ?><?= $event->is_public ? '' : ' · só a equipe vê' ?></small></span></li><?php endforeach; ?></ul>
            <form class="loja-actions" method="post" action="<?= $post ?>" style="margin-top:12px"><?= csrf_input() ?><input type="hidden" name="action" value="note"><label class="studio-field studio-label" style="flex:1">Anotação da equipe<input class="studio-input" name="note" maxlength="500"></label><button class="studio-btn">Anotar</button></form></section>
    </div>
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Cliente</h2></header><address class="loja-address"><strong><?= $e($order->customer_name) ?></strong><br><?= $e($order->customer_email) ?><br><?= $e($order->customer_phone) ?><br>CPF/CNPJ <?= $e($order->customer_document) ?></address><?php if ($order->customer_note): ?><p class="loja-note" style="margin:12px 0 0"><?= $e($order->customer_note) ?></p><?php endif; ?></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Entrega</h2></header><address class="loja-address"><?php if ($order->ship_street): ?><?= $e("{$order->ship_street}, {$order->ship_number}") ?> <?= $e($order->ship_complement) ?><br><?= $e($order->ship_district) ?><br><?= $e("{$order->ship_city} - {$order->ship_state}") ?><br>CEP <?= $e(substr((string)$order->ship_zipcode, 0, 5) . '-' . substr((string)$order->ship_zipcode, 5)) ?><?php else: ?><?= $e($order->shipping_label ?: 'Pelo marketplace') ?><?php endif; ?></address></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Pagamentos</h2></header><?php if (!$payments): ?><p class="loja-help">Nenhuma cobrança registrada aqui.</p><?php endif; ?><ul class="loja-list"><?php foreach ($payments as $payment): ?><li><span><?= $e(['mercadopago' => 'Mercado Pago', 'pix' => 'Pix na chave', 'manual' => 'Confirmação manual', 'demo' => 'Demonstração'][$payment->provider] ?? $payment->provider) ?><small><?= $e($payment->external_id ?: $payment->detail) ?></small></span><span class="loja-status <?= $payment->status ?>"><?= $paidStatuses[$payment->status] ?></span></li><?php endforeach; ?></ul></section>
    </div>
</div>
