<?php
use Source\Services\Shop\Channels;
use Source\Services\Shop\Dispatch;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Paper\AddressLabels;
use Source\Services\Shop\Shipments;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/saidas');
$tab = $filters['tab'];
$kept = array_filter(['envio' => $filters['envio'], 'q' => $filters['q']]);
$filtered = $kept || $filters['de'] || $filters['ate'];
$out = $tab === 'sairam';
$empty = ['separar' => 'Nenhum pedido pago esperando separação.', 'conferidos' => 'Nenhum pedido conferido esperando a saída.', 'sairam' => 'As saídas aparecem aqui quando o pedido é enviado.'];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vendas</p><h1 class="studio-page-title">Separação e saída</h1><p class="studio-page-description">Separe, confira e registre o que sai. O estoque já baixou no pagamento e não baixa de novo aqui.</p></div></section>
<nav class="studio-tabs" aria-label="Etapa"><?php foreach (Dispatch::TABS as $key => $label): ?><a class="<?= $tab === $key ? 'active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= $e($page . '?' . http_build_query(['aba' => $key] + $kept)) ?>"><?= $label ?><small><?= $counts[$key] ?></small></a><?php endforeach; ?></nav>
<form class="studio-panel loja-gap ajax_off" method="get" action="<?= $page ?>"><input type="hidden" name="aba" value="<?= $tab ?>">
    <div class="dispatch-filters">
        <label>Pedido, cliente ou rastreio<input class="studio-input" type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="Leia o código do pedido para abrir" <?= $tab === 'separar' ? 'autofocus' : '' ?>></label>
        <label>Entrega<select class="studio-select" name="envio"><option value="">Todas</option><?php foreach ($services as $service): ?><option <?= $filters['envio'] === $service ? 'selected' : '' ?>><?= $e($service) ?></option><?php endforeach; ?></select></label>
        <?php if ($out): ?><label>Saíram de<input class="studio-input" type="date" name="de" value="<?= $filters['de'] ?>"></label><label>Até<input class="studio-input" type="date" name="ate" value="<?= $filters['ate'] ?>"></label><?php endif; ?>
        <div class="loja-actions"><button class="studio-btn primary">Filtrar</button><?php if ($filtered): ?><a class="studio-btn" href="<?= $page . '?aba=' . $tab ?>">Limpar</a><?php endif; ?></div>
    </div>
</form>
<form class="studio-panel" method="post" action="<?= $page ?>" data-dispatch><?= csrf_input() ?><input type="hidden" name="action" value="leave">
    <header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= $counts[$tab] ?> pedido(s)</h2><p class="loja-help" data-chosen aria-live="polite">Marque os pedidos para imprimir<?= $out ? '' : ' ou registrar a saída' ?>.</p></div><?php if (!$out && $orders): ?><button class="studio-btn primary" data-confirm-submit="Registrar a saída dos pedidos marcados? Eles passam para enviado e os clientes recebem o aviso por e-mail.">Registrar saída</button><?php endif; ?></header>
    <?php if ($orders): ?><div class="dispatch-tools">
        <?php if (!$out): ?><button class="studio-btn" type="button" data-print="<?= $page ?>/separacao.pdf"><ion-icon name="list-outline"></ion-icon>Lista de separação</button><?php endif; ?>
        <button class="studio-btn" type="button" data-print="<?= $page ?>/romaneio.pdf"><ion-icon name="document-text-outline"></ion-icon>Romaneio</button>
        <button class="studio-btn" type="button" data-print="<?= $page ?>/etiquetas" title="Etiquetas já compradas no Melhor Envio"><ion-icon name="cube-outline"></ion-icon>Etiquetas compradas</button>
        <span class="dispatch-join"><button class="studio-btn" type="button" data-print="<?= $page ?>/enderecos.pdf" data-with="formato"><ion-icon name="location-outline"></ion-icon>Etiqueta de endereço</button><select class="studio-select" name="formato" aria-label="Tamanho da etiqueta de endereço"><?php foreach (AddressLabels::FORMATS as $key => $format): ?><option value="<?= $key ?>"><?= $e($format['name']) ?></option><?php endforeach; ?></select></span>
    </div><?php endif; ?>
    <div class="studio-table-wrap"><table class="studio-table dispatch-table"><thead><tr><th class="dispatch-mark"><?php if ($orders): ?><input type="checkbox" data-mark-all aria-label="Marcar todos desta página"><?php endif; ?></th><th>Pedido</th><th>Cliente</th><th>Entrega</th><th><?= $out ? 'Saída' : 'Conferência' ?></th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php if (!$orders): ?><tr><td colspan="6"><div class="studio-empty"><?= $filtered ? 'Nada encontrado com esse filtro.' : $empty[$tab] ?></div></td></tr><?php endif; ?>
    <?php foreach ($orders as $order): $label = $order->label ? 'Etiqueta: ' . mb_strtolower(Shipments::LABELS[$order->label]) : ''; ?><tr>
        <td class="dispatch-mark"><input type="checkbox" name="ids[]" value="<?= $order->id ?>" aria-label="Marcar <?= $order->number ?>"></td>
        <td><a href="<?= url("/painel/loja/pedido/{$order->id}") ?>"><strong><?= $order->number ?></strong></a><small><?= $order->paid_at ? 'pago em ' . date_fmt($order->paid_at, 'd/m/Y H:i') : date_fmt($order->created_at, 'd/m/Y H:i') ?></small></td>
        <td><?= $e($order->customer_name) ?><small><?= $e(trim("{$order->ship_city} {$order->ship_state}")) ?></small></td>
        <td><?= $e($order->shipping_label ?: (Channels::LABELS[$order->channel] ?? $order->channel)) ?><?php if ($label): ?><small><?= $e($label) ?></small><?php endif; ?></td>
        <td><?php if ($out): ?><?= date_fmt($order->left_at, 'd/m/Y H:i') ?><small><?= $e($order->left_name ?: 'Sem responsável registrado') ?><?= $order->checked_at ? '' : ' · sem conferência' ?></small><?php else: ?><?= (int)$order->counted ?> de <?= (int)$order->pieces ?> peça(s)<small><?= $order->checked_at ? 'conferido em ' . date_fmt($order->checked_at, 'd/m H:i') : ($order->counted ? 'em andamento' : Orders::LABELS[$order->status]) ?></small><?php endif; ?></td>
        <td class="studio-table-action"><a class="studio-btn sm" href="<?= url("/painel/loja/pedido/{$order->id}" . ($out ? '' : '/conferir')) ?>"><?= $out ? 'Ver pedido' : 'Conferir' ?></a></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?></form>
<p class="loja-help dispatch-foot">A etiqueta de endereço traz só remetente e destinatário, para quem posta por conta própria. Ela não é frete pago nem etiqueta de transportadora. Ao imprimir um PDF, escolha tamanho real ou 100%.</p>
<?php $this->start('scripts') ?><?php include __DIR__ . '/partials/dispatch-assets.php' ?><?php $this->stop() ?>
