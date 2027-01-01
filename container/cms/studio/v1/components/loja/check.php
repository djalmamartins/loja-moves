<?php
use Source\Services\Shop\Orders;
use Source\Services\Shop\Paper\AddressLabels;
use Source\Services\Shop\Returns;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$post = url("/painel/loja/pedido/{$order->id}/conferir");
$papers = url('/painel/loja/saidas');
$open = in_array($order->status, ['paid', 'processing'], true);
$pickup = $order->shipping_provider === 'retirada';
$pieces = array_sum(array_map(static fn(object $item): int => (int)$item->quantity, $items));
$counted = array_sum(array_map(static fn(object $item): int => (int)$item->checked, $items));
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Separação e saída</p><h1 class="studio-page-title">Conferir <?= $order->number ?></h1><p class="studio-page-description"><?= $e($order->customer_name) ?> · <span class="loja-status <?= $order->status ?>"><?= Orders::LABELS[$order->status] ?></span></p></div><div class="loja-actions"><a class="studio-btn" href="<?= url("/painel/loja/pedido/{$order->id}") ?>">Ver pedido</a><a class="studio-btn" href="<?= $papers ?>">Voltar à fila</a></div></section>
<?php if ($stop = Returns::stopping((int)$order->id)): ?><p class="loja-note"><strong>Não envie este pedido.</strong> O cliente desistiu da compra. Veja a <a href="<?= url("/painel/loja/troca/{$stop->id}") ?>">devolução <?= $e($stop->number) ?></a>.</p><?php endif; ?>
<?php if (!$open): ?><p class="loja-note"><?= $dispatch->left_at ? 'Este pedido saiu em ' . date_fmt($dispatch->left_at, 'd/m/Y \à\s H:i') . ($dispatch->left_name ? ', registrado por ' . $e($dispatch->left_name) : '') . '.' : 'Só dá para conferir pedido pago que ainda não saiu.' ?></p><?php endif; ?>
<div class="loja-cols" <?= $open ? 'data-check="' . $post . '"' : '' ?>><?= csrf_input() ?>
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Itens</h2><p class="loja-help"><strong data-counted><?= $counted ?></strong> de <?= $pieces ?> peça(s) conferida(s)</p></div><?php if ($open): ?><div class="loja-actions"><button class="studio-btn sm" type="button" data-check-all="all">Conferi tudo à mão</button><button class="studio-btn sm" type="button" data-check-all="none">Zerar</button></div><?php endif; ?></header>
            <?php if ($open): ?><form class="dispatch-scan ajax_off" data-scan><label class="studio-field studio-label">Leia o código de barras ou digite o SKU<input class="studio-input" name="code" autocomplete="off" autofocus></label><button class="studio-btn">Conferir</button></form><p class="dispatch-answer" data-answer role="status" aria-live="assertive">Leia uma peça de cada vez.</p><?php endif; ?>
            <ul class="dispatch-items"><?php foreach ($items as $item): $full = (int)$item->checked >= (int)$item->quantity; ?><li data-item="<?= $item->id ?>" data-quantity="<?= (int)$item->quantity ?>" class="<?= $full ? 'done' : '' ?>">
                <?php if ($item->image): ?><img class="loja-thumb" src="<?= image($item->image, 120, 120) ?>" alt=""><?php else: ?><span class="loja-thumb"></span><?php endif; ?>
                <span class="dispatch-name"><strong><?= $e($item->name) ?></strong><small><?= $e(implode(' · ', array_filter([$item->options_label, $item->sku, $item->gtin, $item->gift ? 'brinde' : '']))) ?></small></span>
                <span class="dispatch-count"><?php if ($open): ?><button type="button" class="studio-btn icon sm" data-step="-1" aria-label="Tirar uma: <?= $e($item->name) ?>">−</button><?php endif; ?><span><b data-value><?= (int)$item->checked ?></b> de <?= (int)$item->quantity ?></span><?php if ($open): ?><button type="button" class="studio-btn icon sm" data-step="1" aria-label="Somar uma: <?= $e($item->name) ?>">+</button><?php endif; ?></span></li><?php endforeach; ?></ul>
            <?php foreach (Orders::sets($order) as $set): ?><div class="loja-set"><strong><?= $e($set['name']) ?><?= $set['quantity'] > 1 ? ' · ' . (int)$set['quantity'] . ' conjuntos' : '' ?></strong><ul><?php foreach ($set['pieces'] as $piece): ?><li><?= $e($piece['name']) ?><?= $piece['options'] !== '' ? ' <small>' . $e($piece['options']) . '</small>' : '' ?></li><?php endforeach; ?></ul></div><?php endforeach; ?>
        </section>
    </div>
    <div>
        <?php if ($order->customer_note): ?><p class="loja-note"><strong>Recado do cliente:</strong> <?= $e($order->customer_note) ?></p><?php endif; ?>
        <?php if ($open): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Saída</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="leave">
            <p class="loja-help dispatch-state" data-state style="margin:0"><?= $dispatch->checked_at ? 'Conferência completa.' : 'A conferência ainda não terminou. Se registrar agora, a saída fica marcada como sem conferência.' ?></p>
            <label class="studio-field studio-label">Volumes<input class="studio-input" type="number" name="volumes" min="1" max="50" value="<?= (int)$dispatch->volumes ?>" data-volumes></label>
            <?php if (!$pickup): ?><label class="studio-field studio-label">Código de rastreio<input class="studio-input" name="tracking_code" maxlength="80" value="<?= $e($shipment->tracking_code ?? '') ?>"></label><label class="studio-field studio-label">Link de rastreio<input class="studio-input" type="url" name="tracking_url" placeholder="https://" value="<?= $e($shipment->tracking_url ?? '') ?>"></label><?php endif; ?>
            <div><button class="studio-btn primary" data-confirm-submit="<?= $pickup ? 'Avisar o cliente que o pedido está pronto para retirar?' : 'Registrar a saída? O pedido passa para enviado e o cliente recebe o aviso por e-mail.' ?>"><?= $pickup ? 'Pronto para retirar' : 'Registrar saída' ?></button></div></form></section><?php endif; ?>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Imprimir</h2></header><div class="dispatch-prints">
            <a class="studio-btn" href="<?= "{$papers}/separacao.pdf?ids={$order->id}" ?>" target="_blank" rel="noopener">Lista de separação</a>
            <a class="studio-btn" href="<?= "{$papers}/romaneio.pdf?ids={$order->id}" ?>" target="_blank" rel="noopener">Romaneio</a>
            <?php if (in_array($shipment->status ?? '', ['paid', 'generated', 'posted'], true)): ?><a class="studio-btn" href="<?= url("/painel/loja/pedido/{$order->id}/etiqueta") ?>" target="_blank" rel="noopener">Etiqueta comprada</a><?php endif; ?>
            <?php if ($order->ship_street && !$pickup): foreach (AddressLabels::FORMATS as $key => $format): ?><a class="studio-btn" href="<?= "{$papers}/enderecos.pdf?formato={$key}&amp;ids={$order->id}" ?>" target="_blank" rel="noopener">Endereço: <?= $e($format['name']) ?></a><?php endforeach; endif; ?>
        </div><?php if ($order->ship_street && !$pickup): ?><p class="loja-help dispatch-foot">A de endereço sai uma por volume. Não é frete pago nem etiqueta de transportadora.</p><?php endif; ?></section>
    </div>
</div>
<?php $this->start('scripts') ?><?php include __DIR__ . '/partials/dispatch-assets.php' ?><?php $this->stop() ?>
