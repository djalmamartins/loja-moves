<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Vouchers;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/vales');
$tabs = ['' => 'Todos', 'open' => 'Com saldo', 'used' => 'Usados', 'pending' => 'Esperando pagamento', 'expired' => 'Vencidos', 'closed' => 'Cancelados'];
$on = Vouchers::selling();
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vendas</p><h1 class="studio-page-title">Vales-presente</h1><p class="studio-page-description"><?= $on ? 'O cliente compra no site, e o código nasce quando o pagamento é aprovado.' : 'A venda está desligada. Os vales que já existem continuam valendo.' ?></p></div><div class="loja-actions"><?php if ($on): ?><a class="studio-btn" href="<?= url('/vale-presente') ?>" target="_blank" rel="noopener"><ion-icon name="open-outline"></ion-icon>Ver na loja</a><?php endif; ?><?php if ($user->can('shop.marketing')): ?><a class="studio-btn<?= $on ? '' : ' primary' ?>" href="<?= $page ?>/regras"><ion-icon name="options-outline"></ion-icon><?= $on ? 'Valores e validade' : 'Ligar a venda' ?></a><?php endif; ?></div></section>
<section class="loja-kpis">
    <div><span>Vendidos</span><strong><?= Money::format($totals['sold']) ?></strong></div>
    <div><span>Já usados em compras</span><strong><?= Money::format($totals['used']) ?></strong></div>
    <div><span>Ainda por usar</span><strong><?= Money::format($totals['open']) ?></strong></div>
    <div><span>Vencidos sem uso</span><strong><?= Money::format($totals['expired']) ?></strong></div>
</section>
<nav class="studio-tabs" aria-label="Situação"><?php foreach ($tabs as $key => $label): ?><a class="<?= $tab === $key ? 'active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= $e($page . '?' . http_build_query(array_filter(['aba' => $key, 'q' => $search]))) ?>"><?= $label ?><small><?= $counts[$key] ?></small></a><?php endforeach; ?></nav>
<section class="studio-panel"><form class="loja-actions loja-returns-search ajax_off" method="get" action="<?= $page ?>"><?php if ($tab): ?><input type="hidden" name="aba" value="<?= $tab ?>"><?php endif; ?><input class="studio-input" type="search" name="q" value="<?= $e($search) ?>" aria-label="Buscar" placeholder="Pedido, nome, e-mail ou fim do código"><button class="studio-btn">Buscar</button><?php if ($search !== ''): ?><a class="studio-btn" href="<?= $page . ($tab ? "?aba={$tab}" : '') ?>">Limpar</a><?php endif; ?></form>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Vale</th><th>Para</th><th>De</th><th>Situação</th><th>Valor</th><th>Saldo</th></tr></thead><tbody>
    <?php if (!$vouchers): ?><tr><td colspan="6"><div class="studio-empty"><?= $search !== '' ? 'Nada encontrado com essa busca.' : 'Nenhum vale nesta situação.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($vouchers as $voucher): $status = Vouchers::status($voucher); ?><tr>
        <td><a href="<?= url("/painel/loja/vale/{$voucher->id}") ?>"><strong><?= $voucher->code_end ? 'Final ' . $e($voucher->code_end) : 'Sem código ainda' ?></strong></a><small>Pedido <?= $e($voucher->number) ?>, <?= date_fmt($voucher->created_at, 'd/m/Y') ?></small></td>
        <td><?= $e($voucher->to_name) ?><small><?= $e($voucher->to_email ?: 'Entregue por quem comprou') ?></small></td>
        <td><?= $e($voucher->from_name) ?><small><?= $e($voucher->customer_email) ?></small></td>
        <td><span class="loja-status <?= ['open' => 'active', 'used' => 'delivered', 'closed' => 'cancelled'][$status] ?? $status ?>"><?= Vouchers::LABELS[$status] ?></span><small><?= $voucher->expires_at && in_array($status, ['open', 'expired'], true) ? Vouchers::until($voucher->expires_at) : '' ?></small></td>
        <td><?= Money::format(Money::cents($voucher->amount)) ?></td><td><strong><?= Money::format(Vouchers::left($voucher)) ?></strong></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?></section>
