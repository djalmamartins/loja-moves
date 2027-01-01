<?php
use Source\Services\Shop\Channels;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\OrderSearch;

$this->layout('layouts/studio');
$e = static fn(?string $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/pedidos');
$select = static function (string $name, string $label, string $all, array $list) use ($e, $filters): string {
    $html = "<label>{$label}<select class=\"studio-select\" name=\"{$name}\"><option value=\"\">{$all}</option>";
    foreach ($list as $value => $text) {
        $html .= '<option value="' . $e((string)$value) . '"' . (($filters[$name] ?? '') === (string)$value ? ' selected' : '') . '>' . $e($text) . '</option>';
    }
    return $html . '</select></label>';
};
$input = static fn(string $name, string $label, string $type = 'text'): string => "<label>{$label}<input class=\"studio-input\" type=\"{$type}\" name=\"{$name}\" value=\"" . $e($filters[$name] ?? '') . '"></label>';
$more = count(array_diff_key($filters, ['q' => 1, 'status' => 1, 'de' => 1, 'ate' => 1]));
$file = $page . '/planilha.csv?' . http_build_query($filters);
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vendas</p><h1 class="studio-page-title">Pedidos</h1><p class="studio-page-description">Vendas da loja e dos marketplaces na mesma lista.</p></div><?php if ($user->can('shop.sales')): ?><a class="studio-btn primary" href="<?= url('/painel/loja/venda') ?>"><ion-icon name="add-outline"></ion-icon>Novo pedido</a><?php endif; ?></section>
<form class="studio-panel loja-gap ajax_off" method="get" action="<?= $page ?>">
    <div class="loja-filters">
        <label>Buscar<input class="studio-input" type="search" name="q" value="<?= $e($filters['q'] ?? '') ?>" placeholder="Número, cliente, e-mail ou rastreio"></label>
        <?= $select('status', 'Situação', 'Todas', Orders::LABELS) ?><?= $input('de', 'Feitos de', 'date') ?><?= $input('ate', 'Até', 'date') ?>
    </div>
    <details class="loja-details" <?= $more ? 'open' : '' ?>><summary>Mais filtros<?= $more ? " ({$more} em uso)" : '' ?></summary><div class="loja-filters">
        <?= $input('produto', 'Produto ou SKU') ?><?= $select('canal', 'Canal', 'Todos', Channels::LABELS) ?><?= $select('pagamento', 'Pagamento', 'Todos', OrderSearch::PAYMENTS) ?><?= $select('envio', 'Entrega', 'Todas', array_combine($services, $services)) ?><?= $input('cupom', 'Cupom') ?><?= $select('uf', 'Estado', 'Todos', array_combine($states, $states)) ?><?= $input('cidade', 'Cidade') ?>
    </div></details>
    <div class="loja-actions"><button class="studio-btn primary">Filtrar</button><?php if ($filters): ?><a class="studio-btn" href="<?= $page ?>">Limpar</a><?php endif; ?></div>
</form>
<section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= (int)$sum->orders ?> pedido(s)</h2><p class="loja-help">Somam <?= Money::format(Money::cents($sum->total)) ?>, em todas as situações mostradas.</p></div>
    <?php if ($sum->orders): ?><div class="loja-actions"><a class="studio-btn" href="<?= $e($file) ?>" download><ion-icon name="download-outline"></ion-icon>Planilha de pedidos</a><a class="studio-btn" href="<?= $e($file . ($filters ? '&' : '') . 'por=item') ?>" download><ion-icon name="download-outline"></ion-icon>Planilha de itens</a></div><?php endif; ?></header>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Pedido</th><th>Cliente</th><th>Canal</th><th>Pagamento</th><th>Situação</th><th>Total</th></tr></thead><tbody>
    <?php if (!$orders): ?><tr><td colspan="6"><div class="studio-empty"><?= $filters ? 'Nada encontrado com esse filtro.' : 'Os pedidos aparecem aqui assim que chegarem.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($orders as $order): ?><tr><td><a href="<?= url("/painel/loja/pedido/{$order->id}") ?>"><strong><?= $order->number ?></strong></a><small><?= date_fmt($order->created_at, 'd/m/Y H:i') ?></small></td><td><?= $e($order->customer_name) ?><small><?= $order->voucher ? 'Vale-presente' : $e(trim("{$order->ship_city} {$order->ship_state}")) ?></small></td><td><?= $e(Channels::LABELS[$order->channel] ?? $order->channel) ?></td><td><?= $e(OrderSearch::PAYMENTS[$order->payment] ?? ($order->payment ?: (in_array($order->channel, Channels::OWN, true) ? 'Sem cobrança' : 'Fora da loja'))) ?></td><td><span class="loja-status <?= $order->status ?>"><?= Orders::LABELS[$order->status] ?></span></td><td><strong><?= Money::format(Money::cents($order->total)) ?></strong></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?></section>
