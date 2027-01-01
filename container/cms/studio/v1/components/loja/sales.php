<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\SaleLinks;

$this->layout('layouts/studio');
$e = static fn(mixed $v): string => htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
$page = url('/painel/loja/vendas');
$limit = rtrim(Promotions::percentLabel(SaleLinks::maxDiscount()), '%');
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vendas</p><h1 class="studio-page-title">Vender pela conversa</h1><p class="studio-page-description">Monte o pedido que você fechou no WhatsApp, no Instagram ou no balcão. O cliente paga por um link, ou você registra o que já recebeu.</p></div><a class="studio-btn primary" href="<?= url('/painel/loja/venda') ?>"><ion-icon name="add-outline"></ion-icon>Novo pedido</a></section>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $all ? 'Vendas montadas pela equipe' : 'Suas vendas' ?></h2>
    <form class="sale-filter ajax_off" method="get" action="<?= $page ?>"><label>Situação<select class="studio-select" name="situacao" onchange="this.form.submit()"><option value="">Todas</option><?php foreach (SaleLinks::LABELS as $key => $label): ?><option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label><noscript><button class="studio-btn">Filtrar</button></noscript></form></header>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Cliente</th><th>Peças</th><th>Situação</th><th>Quem montou</th><th class="sale-money">Produtos</th></tr></thead><tbody>
    <?php if (!$links): ?><tr><td colspan="5"><div class="studio-empty"><?= $status !== '' ? 'Nenhuma venda nesta situação.' : 'As vendas que você montar aparecem aqui.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($links as $link): $items = SaleLinks::itemsOf($link); $pieces = array_sum(array_column($items, 'quantity')); $name = $link->customer_name ?: SaleLinks::customerOf($link)['name']; ?><tr>
        <td><a href="<?= url("/painel/loja/venda/{$link->id}") ?>"><strong><?= $name !== '' ? $e($name) : 'Cliente não informado' ?></strong></a><small><?= date_fmt($link->created_at, 'd/m/Y H:i') ?> · <?= SaleLinks::ORIGINS[$link->origin] ?? $e($link->origin) ?></small></td>
        <td><?= $e($items[0]['name'] ?? '') ?><small><?= $pieces ?> peça<?= $pieces === 1 ? '' : 's' ?></small></td>
        <td><?php if ($link->order_status): ?><span class="loja-status <?= $link->order_status ?>"><?= Orders::LABELS[$link->order_status] ?></span><small>Pedido <?= $e($link->number) ?></small><?php else: ?><span class="loja-status <?= $link->status === 'open' ? 'pending' : ($link->status === 'cancelled' ? 'cancelled' : '') ?>"><?= SaleLinks::LABELS[$link->status] ?></span><small><?= $link->status === 'open' ? 'Vale até ' . date_fmt($link->expires_at, 'd/m H:i') . ($link->opened_at ? ' · já aberto' : '') : '' ?></small><?php endif; ?></td>
        <td><?= $e($link->seller ?: 'Sem registro') ?></td><td class="sale-money"><strong><?= Money::format(Money::cents($link->products_total)) ?></strong><?php if ((float)$link->manual_discount): ?><small><?= Money::format(Money::cents($link->manual_discount)) ?> de desconto</small><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?></section>
<?php if ($user->can('shop.sales.free')): ?><section class="studio-panel sale-limit"><header class="studio-panel-header"><h2 class="studio-panel-title">Limite de desconto</h2></header><form class="loja-actions" method="post" action="<?= $page ?>"><?= csrf_input() ?><input type="hidden" name="action" value="limit"><label class="studio-field studio-label">Desconto máximo por venda (%)<input class="studio-input" name="percent" inputmode="decimal" value="<?= $e($limit) ?>" required></label><button class="studio-btn">Salvar limite</button></form>
    <p class="loja-help">Vale para quem tem a permissão Vender pela conversa. Quem tem Vender sem limite de desconto, como você, não é barrado. As permissões ficam em Configurações, Usuários. No perfil Vendas, a pessoa monta pedidos e vê só as próprias vendas.</p></section><?php endif; ?>
<?php $this->start('scripts') ?><?php include __DIR__ . '/partials/sale-assets.php' ?><?php $this->stop() ?>
