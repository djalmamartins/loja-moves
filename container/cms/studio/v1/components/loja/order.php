<?php
use Source\Services\Shop\Channels;
use Source\Services\Shop\Invoices;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Returns;
use Source\Services\Shop\Shipments;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url("/painel/loja/pedido/{$order->id}");
$returns = Returns::of((int)$order->id);
$stop = Returns::stopping((int)$order->id);
$refundBlock = Returns::refundBlock((int)$order->id);
$open = in_array($order->status, ['paid', 'processing'], true);
$paidStatuses = ['approved' => 'Aprovado', 'pending' => 'Pendente', 'rejected' => 'Recusado', 'cancelled' => 'Cancelado', 'refunded' => 'Devolvido', 'expired' => 'Vencido'];
$button = static function (string $action, string $label, string $confirm = '', array $fields = [], string $class = '') use ($post, $e): string {
    $hidden = '';
    foreach (['action' => $action] + $fields as $name => $value) $hidden .= '<input type="hidden" name="' . $name . '" value="' . $e($value) . '">';
    return '<form method="post" action="' . $post . '">' . csrf_input() . $hidden . '<button class="studio-btn ' . $class . '"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
};
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Pedidos · <?= Channels::LABELS[$order->channel] ?? $e($order->channel) ?><?= $order->wholesale ? ' · Atacado' : '' ?></p><h1 class="studio-page-title"><?= $order->number ?></h1><p class="studio-page-description"><span class="loja-status <?= $order->status ?>"><?= Orders::LABELS[$order->status] ?></span> · feito em <?= date_fmt($order->created_at, 'd/m/Y H:i') ?></p></div><a class="studio-btn" href="<?= url('/painel/loja/pedidos') ?>">Voltar</a></section>
<?php if ($stop): ?><p class="loja-note"><strong>Não envie este pedido.</strong> O cliente desistiu da compra antes da saída. Veja a <a href="<?= url("/painel/loja/troca/{$stop->id}") ?>">devolução <?= $e($stop->number) ?></a>.</p><?php endif; ?>
<div class="loja-cols">
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Itens</h2></header>
            <div class="studio-table-wrap"><table class="studio-table loja-lines"><tbody><?php foreach ($items as $item): ?><tr><td><div class="loja-item"><?php if ($item->image): ?><img class="loja-thumb" src="<?= image($item->image, 120, 120) ?>" alt=""><?php endif; ?><span><strong><?= $e($item->name) ?></strong><small><?= $e(trim("{$item->options_label} · {$item->sku}", ' ·')) ?></small></span></div></td><td><?= (int)$item->quantity ?> × <?= Money::format(Money::cents($item->unit_price)) ?></td><td><strong><?= $item->gift ? 'Brinde' : Money::format(Money::cents($item->total)) ?></strong></td></tr><?php endforeach; ?></tbody></table></div>
            <?php foreach (Orders::sets($order) as $set): ?><div class="loja-set"><strong><?= $e($set['name']) ?><?= $set['quantity'] > 1 ? ' · ' . (int)$set['quantity'] . ' conjuntos' : '' ?></strong><ul><?php foreach ($set['pieces'] as $piece): ?><li><?= $e($piece['name']) ?><?= $piece['options'] !== '' ? ' <small>' . $e($piece['options']) . '</small>' : '' ?></li><?php endforeach; ?></ul></div><?php endforeach; ?>
            <dl class="loja-totals"><dt>Subtotal</dt><dd><?= Money::format(Money::cents($order->subtotal)) ?></dd>
                <?php foreach (Orders::discounts($order) as $label => $cents): ?><dt><?= $e($label) ?></dt><dd>-<?= Money::format($cents) ?></dd><?php endforeach; ?>
                <dt>Entrega<?= $order->shipping_label ? ': ' . $e($order->shipping_label) : '' ?></dt><dd><?= Money::format(Money::cents($order->shipping)) ?></dd><dt class="total">Total</dt><dd class="total"><?= Money::format(Money::cents($order->total)) ?></dd></dl></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Próximo passo</h2></header><div class="loja-gap">
            <?php if ($order->status === 'pending'): ?>
                <p class="loja-help">Pagamentos pelo Mercado Pago e pelo Asaas confirmam sozinhos. Use a confirmação manual para Pix na chave, depois de ver o valor no extrato.<?php if ((float)$order->pix_offer): ?> No Pix, o cliente paga <strong><?= Money::format(Money::cents($order->total) - Money::cents($order->pix_offer)) ?></strong>.<?php endif; ?></p>
                <div class="loja-actions"><?= $button('confirm_payment', 'Confirmar pagamento', 'Você conferiu que o valor caiu na conta?', [], 'primary') ?><?= $button('refresh', 'Consultar provedor') ?><?= $button('status', 'Cancelar pedido', 'Cancelar o pedido e liberar o estoque?', ['to' => 'cancelled'], 'danger') ?></div>
            <?php elseif ($stop): ?><p class="loja-help" style="margin:0">A separação e o envio estão parados por causa da desistência. Reembolse abaixo para encerrar os dois.</p>
            <?php elseif (in_array($order->status, ['paid', 'processing'], true)): ?>
                <?php if (!Invoices::find((int)$order->id)): ?><p class="loja-note" style="margin:0">Emita a <a href="#nota">nota fiscal</a> antes de postar<?= Shipments::supports($order) ? ' e informe a chave na etiqueta' : '' ?>.</p><?php endif; ?>
                <div class="loja-actions"><?php if ($order->status === 'paid') echo $button('status', 'Começar separação', '', ['to' => 'processing']); ?><a class="studio-btn" href="<?= $post ?>/conferir">Conferir e registrar saída</a><a class="studio-btn" href="<?= url("/painel/loja/saidas/separacao.pdf?ids={$order->id}") ?>" target="_blank" rel="noopener">Lista de separação</a></div>
                <form class="loja-actions" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="shipped"><label class="studio-field studio-label">Código de rastreio<input class="studio-input" name="tracking_code" value="<?= $e($shipment->tracking_code ?? '') ?>"></label><label class="studio-field studio-label">Link de rastreio<input class="studio-input" name="tracking_url" type="url" placeholder="https://" value="<?= $e($shipment->tracking_url ?? '') ?>"></label><button class="studio-btn primary"><?= $order->shipping_provider === 'retirada' ? 'Pronto para retirar' : 'Marcar como enviado' ?></button></form>
            <?php elseif ($order->status === 'shipped'): ?>
                <p class="loja-help">Rastreio: <?= $e($order->tracking_code ?: 'não informado') ?></p><div class="loja-actions"><?= $button('status', 'Marcar como entregue', '', ['to' => 'delivered'], 'primary') ?></div>
            <?php else: ?><p class="loja-help">Nenhuma ação pendente neste pedido.</p><?php endif; ?>
            <?php if (in_array('refunded', $next, true) && $refundBlock): ?><p class="loja-help" style="margin:0"><?= $e($refundBlock) ?></p><?php elseif (in_array('refunded', $next, true)): ?><details class="loja-details"><summary>Reembolsar</summary><p class="loja-help">Devolve o valor total. No Mercado Pago, e no Pix e cartão do Asaas, o dinheiro volta sozinho; nos outros meios você transfere e a loja só registra. Se o pedido ainda não saiu, as peças voltam ao estoque.</p><?= $button('refund', 'Reembolsar ' . Money::format(Money::cents($order->total)), 'Reembolsar o valor total deste pedido? Não dá para desfazer.', [], 'danger') ?></details><?php endif; ?>
        </div></section>
        <?php if ($returns): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Trocas e devoluções</h2></header><ul class="loja-list"><?php foreach ($returns as $return): ?><li><span><a href="<?= url("/painel/loja/troca/{$return->id}") ?>"><?= $e($return->number) ?></a><small><?= Returns::REASONS[$return->reason] ?> · <?= mb_strtolower(Returns::RESOLUTIONS[$return->resolution]) ?></small></span><span class="loja-status <?= $return->status ?>"><?= Returns::LABELS[$return->status] ?></span></li><?php endforeach; ?></ul></section><?php endif; ?>
        <?php $this->insert('components/loja/partials/invoice', ['order' => $order]) ?>
        <?php if ($shipment || ($open && Shipments::supports($order))): ?><section class="studio-panel" id="etiqueta"><header class="studio-panel-header"><h2 class="studio-panel-title">Etiqueta de envio</h2><?php if ($shipment): ?><span class="loja-status <?= $shipment->status ?>"><?= Shipments::LABELS[$shipment->status] ?></span><?php endif; ?></header><div class="loja-gap">
            <?php if ($shipment?->sandbox): ?><p class="loja-note" style="margin:0">Ambiente de testes: nenhum valor é gasto e a etiqueta não serve para postar.</p><?php endif; ?>
            <?php if (!$shipment): ?>
                <form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="label_prepare"><label class="studio-field studio-label">Chave da nota fiscal<input class="studio-input" name="invoice_key" maxlength="60" placeholder="44 números" value="<?= $e(Invoices::find((int)$order->id)->access_key ?? '') ?>"></label><p class="loja-help">Sem a chave, o envio sai com declaração de conteúdo. Preparar mostra o preço e não gasta nada.</p><div><button class="studio-btn primary">Preparar etiqueta</button></div></form>
            <?php else: $price = Money::cents($shipment->price); ?>
                <?php if (!$open && in_array($order->status, ['refunded', 'cancelled'], true) && in_array($shipment->status, ['cart', 'paid', 'generated'], true)): ?><p class="loja-note" style="margin:0">Este pedido não vai mais ser enviado. Cancele a etiqueta para não perder o valor.</p><?php endif; ?>
                <dl class="loja-facts"><dt>Serviço</dt><dd><?= $e($shipment->label) ?></dd><dt>Preço da etiqueta</dt><dd><?= Money::format($price) ?> (o cliente pagou <?= Money::format(Money::cents($order->shipping)) ?>)</dd><dt>Documento</dt><dd><?= $shipment->invoice_key ? 'Nota fiscal ' . $e($shipment->invoice_key) : 'Declaração de conteúdo' ?></dd><?php if ($shipment->protocol): ?><dt>Protocolo</dt><dd><?= $e($shipment->protocol) ?></dd><?php endif; ?><?php if ($shipment->tracking_code): ?><dt>Rastreio</dt><dd><a href="<?= $e($shipment->tracking_url) ?>" target="_blank" rel="noopener"><?= $e($shipment->tracking_code) ?></a></dd><?php endif; ?></dl>
                <?php if ($shipment->status === 'buying'): ?><p class="loja-help">A transportadora ainda não confirmou a compra. Não compre outra etiqueta: a loja consulta sozinha a cada poucos minutos.</p><?php elseif ($shipment->status === 'paid'): ?><p class="loja-help">A etiqueta já está paga. Imprimir termina de gerar.</p><?php elseif ($shipment->status === 'generated'): ?><p class="loja-help">Para imprimir, entre na sua conta do Melhor Envio neste navegador. Depois da postagem, o pedido passa para enviado e o cliente recebe o rastreio.</p><?php endif; ?>
                <div class="loja-actions"><?php
                    if ($shipment->status === 'cart' && $open) echo $button('label_buy', 'Comprar por ' . Money::format($price), $shipment->sandbox ? 'Comprar a etiqueta no ambiente de testes?' : 'Comprar esta etiqueta? ' . Money::format($price) . ' saem do seu saldo no Melhor Envio.', ['price' => $price], 'primary');
                    if (in_array($shipment->status, ['paid', 'generated', 'posted'], true)): ?><a class="studio-btn primary" href="<?= $post ?>/etiqueta" target="_blank" rel="noopener">Imprimir etiqueta</a><?php endif;
                    if ($shipment->status !== 'cart') echo $button('label_refresh', 'Atualizar situação');
                    if ($shipment->status === 'cart') echo $button('label_cancel', 'Descartar');
                    if (in_array($shipment->status, ['paid', 'generated'], true)) echo $button('label_cancel', 'Cancelar etiqueta', 'Cancelar a etiqueta? O valor volta para o seu saldo no Melhor Envio se o pacote não foi postado.', [], 'danger');
                ?></div>
            <?php endif; ?>
        </div></section><?php endif; ?>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Histórico</h2></header><ul class="loja-list"><?php foreach ($events as $event): ?><li><span><?= $e($event->message) ?><small><?= date_fmt($event->created_at, 'd/m/Y H:i') ?><?= $event->is_public ? '' : ' · só a equipe vê' ?></small></span></li><?php endforeach; ?></ul>
            <form class="loja-actions" method="post" action="<?= $post ?>" style="margin-top:12px"><?= csrf_input() ?><input type="hidden" name="action" value="note"><label class="studio-field studio-label" style="flex:1">Anotação da equipe<input class="studio-input" name="note" maxlength="500"></label><button class="studio-btn">Anotar</button></form></section>
    </div>
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Cliente</h2></header><address class="loja-address"><strong><?= $e($order->customer_name) ?></strong><br><?= $e($order->customer_email) ?><br><?= $e($order->customer_phone) ?><br>CPF/CNPJ <?= $e($order->customer_document) ?></address><?php if ($order->customer_email && $user->can('users.manage')): ?><p class="loja-help"><a href="<?= url("/painel/loja/cliente/v{$order->id}") ?>">Ver todas as compras deste cliente</a></p><?php endif; ?><?php if ($order->customer_note): ?><p class="loja-note" style="margin:12px 0 0"><?= $e($order->customer_note) ?></p><?php endif; ?></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Entrega</h2></header><address class="loja-address"><?php if ($order->ship_street): ?><?= $e("{$order->ship_street}, {$order->ship_number}") ?> <?= $e($order->ship_complement) ?><br><?= $e($order->ship_district) ?><br><?= $e("{$order->ship_city} - {$order->ship_state}") ?><br>CEP <?= $e(substr((string)$order->ship_zipcode, 0, 5) . '-' . substr((string)$order->ship_zipcode, 5)) ?><?php else: ?><?= $e($order->shipping_label ?: 'Pelo marketplace') ?><?php endif; ?></address></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Pagamentos</h2></header><?php if (!$payments): ?><p class="loja-help">Nenhuma cobrança registrada aqui.</p><?php endif; ?><ul class="loja-list"><?php foreach ($payments as $payment): ?><li><span><?= $e(['mercadopago' => 'Mercado Pago', 'asaas' => 'Asaas', 'pix' => 'Pix na chave', 'manual' => 'Confirmação manual', 'demo' => 'Demonstração'][$payment->provider] ?? $payment->provider) ?><small><?= $e($payment->external_id ?: $payment->detail) ?></small></span><span class="loja-status <?= $payment->status ?>"><?= $paidStatuses[$payment->status] ?></span></li><?php endforeach; ?></ul></section>
    </div>
</div>
