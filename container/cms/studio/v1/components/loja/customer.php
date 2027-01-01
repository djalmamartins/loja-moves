<?php
use Source\Services\Shop\Channels;
use Source\Services\Shop\CustomerList;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$c = $customer;
$spent = Money::cents($c->spent);
$digits = preg_replace('/\D/', '', (string)$c->phone);
$resellers = ['pending' => 'Aguardando aprovação', 'approved' => 'Aprovado', 'rejected' => 'Recusado'];
// O endereço da conta vale mais que o do último pedido, que pode ter sido um presente.
$where = $address ? [$address->street, $address->number, $address->complement, $address->district, $address->city, $address->state, $address->code] : [$c->ship_street, $c->ship_number, $c->ship_complement, $c->ship_district, $c->ship_city, $c->ship_state, $c->ship_zipcode];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Clientes</p><h1 class="studio-page-title"><?= $e($c->name) ?></h1><p class="studio-page-description"><?= $c->account ? 'Tem conta na loja desde ' : 'Compra sem conta desde ' ?><?= date_fmt($c->since, 'd/m/Y') ?>.</p></div>
    <div class="loja-actions"><?php if ($c->account): ?><a class="studio-btn" href="<?= url("/painel/user/{$c->account}") ?>"><ion-icon name="create-outline"></ion-icon>Editar cadastro</a><?php endif; ?><a class="studio-btn" href="<?= url('/painel/loja/clientes') ?>">Voltar</a></div></section>
<section class="loja-kpis">
    <div><span>Total gasto</span><strong><?= Money::format($spent) ?></strong></div>
    <div><span>Compras pagas</span><strong><?= (int)$c->paid ?></strong></div>
    <div><span>Valor médio por compra</span><strong><?= Money::format($c->paid ? intdiv($spent, (int)$c->paid) : 0) ?></strong></div>
    <div><span>Última compra</span><strong><?= $c->last_paid ? date_fmt($c->last_paid, 'd/m/Y') : 'Nenhuma' ?></strong></div>
</section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Pedidos</h2></header>
        <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Pedido</th><th>Canal</th><th>Situação</th><th>Total</th></tr></thead><tbody>
        <?php if (!$orders): ?><tr><td colspan="4"><div class="studio-empty">Este cliente ainda não fez pedidos.</div></td></tr><?php endif; ?>
        <?php foreach ($orders as $order): ?><tr><td><?php if ($user->can('shop.orders')): ?><a href="<?= url("/painel/loja/pedido/{$order->id}") ?>"><strong><?= $order->number ?></strong></a><?php else: ?><strong><?= $order->number ?></strong><?php endif; ?><small><?= date_fmt($order->created_at, 'd/m/Y H:i') ?></small></td><td><?= $e(Channels::LABELS[$order->channel] ?? $order->channel) ?></td><td><span class="loja-status <?= $order->status ?>"><?= Orders::LABELS[$order->status] ?></span></td><td><strong><?= Money::format(Money::cents($order->total)) ?></strong></td></tr><?php endforeach; ?>
        </tbody></table></div><?php if (count($orders) === 100): ?><p class="loja-help">Aparecem os 100 pedidos mais novos. Os outros estão em Pedidos.</p><?php endif; ?></section>
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Contato</h2></header><dl class="loja-facts"><dt>E-mail</dt><dd><a href="mailto:<?= $e($c->email) ?>"><?= $e($c->email) ?></a></dd><dt>Telefone</dt><dd><?php if (strlen($digits) >= 10): ?><a href="https://wa.me/<?= strlen($digits) > 11 ? $digits : "55{$digits}" ?>" target="_blank" rel="noopener noreferrer" title="Abrir no WhatsApp"><?= $e(CustomerList::phone($c->phone)) ?></a><?php else: ?>Não informado<?php endif; ?></dd><dt>CPF ou CNPJ</dt><dd><?= $e($c->document ?: 'Não informado') ?></dd></dl></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $address ? 'Endereço principal' : 'Última entrega' ?></h2></header><?php if ($where[0]): ?><address class="loja-address"><?= $e($where[0]) ?>, <?= $e($where[1]) ?> <?= $e($where[2]) ?><br><?= $e($where[3]) ?><br><?= $e($where[4]) ?>, <?= $e($where[5]) ?><br>CEP <?= $e($where[6]) ?></address><?php else: ?><p class="loja-help">Sem endereço guardado.</p><?php endif; ?></section>
        <?php if ($credit || $c->reseller): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Condições</h2></header><dl class="loja-facts"><?php if ($credit): ?><dt>Cashback disponível</dt><dd><?= Money::format($credit) ?></dd><?php endif; ?><?php if ($c->reseller): ?><dt>Atacado</dt><dd><?php if ($user->can('shop.marketing')): ?><a href="<?= url('/painel/loja/atacado') ?>"><?= $resellers[$c->reseller] ?></a><?php else: ?><?= $resellers[$c->reseller] ?><?php endif; ?></dd><?php endif; ?></dl></section><?php endif; ?>
        <?php if ($c->account): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Dados pessoais</h2></header><div class="loja-gap"><p class="loja-help">Use quando o cliente pedir para sair. Apaga a conta, os endereços, o cadastro de ofertas e o cashback. Os pedidos ficam guardados pelo prazo fiscal.</p><form method="post" action="<?= url("/painel/loja/cliente/{$c->account}") ?>"><?= csrf_input() ?><input type="hidden" name="action" value="erase"><button class="studio-btn danger" data-confirm-submit="Apagar a conta deste cliente? Não dá para desfazer.">Apagar conta</button></form></div></section><?php endif; ?>
    </div>
</div>
