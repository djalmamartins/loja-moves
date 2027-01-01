<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\ReturnRules;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$post = url('/painel/loja/indicacoes');
$on = Referrals::active();
$number = static fn(int $cents): string => preg_replace('/,00$/', '', number_format($cents / 100, 2, ',', ''));
$choice = static fn(string $side, string $type, int $value): string => '<div class="studio-fields-two"><label class="studio-field studio-label">Em<select class="studio-select" name="' . $side . '_type"><option value="percent">Porcentagem (%)</option><option value="fixed"' . ($type === 'fixed' ? ' selected' : '') . '>Reais (R$)</option></select></label><label class="studio-field studio-label">Quanto<input class="studio-input" name="' . $side . '_value" inputmode="decimal" required value="' . $number($value) . '"></label></div>';
// Uma compra de exemplo com os valores salvos, sem outras promoções.
$sample = max(20000, $rules->minimum);
$off = $rules->friend_type === 'fixed' ? min($sample, $rules->friend) : Money::percent($sample, $rules->friend / 100);
$credit = $rules->reward_type === 'fixed' ? $rules->reward : Money::percent($sample - $off, $rules->reward / 100);
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Promoções</p><h1 class="studio-page-title">Indique e ganhe</h1><p class="studio-page-description">O cliente manda o link dele. Quem chega tem desconto na primeira compra, e quem indicou ganha crédito.</p></div><?php if ($on): ?><a class="studio-btn" href="<?= url('/indique') ?>" target="_blank" rel="noopener"><ion-icon name="open-outline"></ion-icon>Ver na loja</a><?php endif; ?></section>
<section class="loja-kpis">
    <div><span>Compras por indicação</span><strong><?= (int)$totals->orders ?></strong></div>
    <div><span>Vendas por indicação</span><strong><?= Money::format(Money::cents($totals->sales)) ?></strong></div>
    <div><span>Créditos a liberar</span><strong><?= Money::format(Money::cents($totals->waiting)) ?></strong></div>
    <div><span>Créditos liberados</span><strong><?= Money::format(Money::cents($totals->granted)) ?></strong></div>
</section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Regras</h2><span class="loja-status <?= $on ? 'active' : '' ?>"><?= $on ? 'Ligado' : 'Desligado' ?></span></header><form class="loja-gap loja-referral-rules" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
        <label class="studio-check"><input type="checkbox" name="enabled" value="1" <?= $on ? 'checked' : '' ?>>Ligar o indique e ganhe na loja</label>
        <?php if (Layouts::quotes()): ?><p class="loja-help">O layout da loja trabalha só com orçamento, sem carrinho. Com ele, o indique e ganhe não aparece.</p><?php endif; ?>
        <fieldset class="loja-gap"><legend class="studio-label">Desconto de quem chega pelo link</legend><?= $choice('friend', $rules->friend_type, $rules->friend) ?></fieldset>
        <fieldset class="loja-gap"><legend class="studio-label">Crédito de quem indicou</legend><?= $choice('reward', $rules->reward_type, $rules->reward) ?></fieldset>
        <div class="studio-fields-two"><label class="studio-field studio-label">Compra mínima (R$)<input class="studio-input" name="min_total" inputmode="decimal" value="<?= $rules->minimum ? $number($rules->minimum) : '' ?>" placeholder="Sem mínimo"></label><label class="studio-field studio-label">Validade do crédito (dias)<input class="studio-input" name="valid_days" inputmode="numeric" required value="<?= $rules->days ?>"></label></div>
        <label class="studio-check"><input type="checkbox" name="buyers" value="1" <?= $rules->buyers ? 'checked' : '' ?>>Só quem já comprou pode indicar</label>
        <p class="loja-help">Recomendado: evita contas criadas só para ganhar o desconto.</p>
        <div><button class="studio-btn primary">Salvar</button></div></form></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Como fica</h2></header>
        <ul class="loja-list"><li><span>Compra de exemplo</span><strong><?= Money::format($sample) ?></strong></li><li><span>Quem chega paga</span><strong><?= Money::format($sample - $off) ?></strong></li><li><span>Quem indicou ganha</span><strong><?= Money::format($credit) ?></strong></li><li><span>Custo para a loja</span><strong><?= Money::format($off + $credit) ?></strong></li></ul>
        <div class="loja-gap loja-referral-notes"><p class="loja-help">O exemplo usa os valores salvos e não conta frete nem outras promoções.</p>
        <p class="loja-help">O crédito sai depois do prazo de <?= ReturnRules::regretDays() ?> dias para desistir, contado da entrega. Se a entrega não for marcada, o pedido conta como recebido <?= Referrals::ASSUME_DAYS ?> dias depois do pagamento.</p>
        <p class="loja-help">Não vale para quem já comprou, para o próprio cliente nem para produtos marcados com "Não participa de promoções". O desconto ocupa o lugar do cupom. Compra cancelada ou devolvida perde o crédito.</p>
        <p class="loja-help">A loja não manda mensagem nenhuma: o cliente compartilha o link, que fica em Minha conta. Para divulgar, ponha o endereço /indique num menu ou banner.</p></div></section>
</div>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Indicações</h2></header><div class="studio-table-wrap"><table class="studio-table loja-referrals"><thead><tr><th>Quem indicou</th><th>Quem comprou</th><th>Pedido</th><th>Crédito</th><th>Situação</th><th class="studio-table-action"></th></tr></thead><tbody>
    <?php if (!$referrals): ?><tr><td colspan="6"><div class="studio-empty">Nenhuma compra por indicação ainda.</div></td></tr><?php endif; ?>
    <?php foreach ($referrals as $referral): ?><tr>
        <td><?php if ($user->can('users.manage')): ?><a href="<?= url("/painel/loja/cliente/{$referral->referrer_id}") ?>"><strong><?= $e("{$referral->first_name} {$referral->last_name}") ?></strong></a><?php else: ?><strong><?= $e("{$referral->first_name} {$referral->last_name}") ?></strong><?php endif; ?></td>
        <td><strong><?= $e($referral->customer_name) ?></strong><?php if ($referral->same_address): ?><small>Mesmo endereço de quem indicou</small><?php endif; ?></td>
        <td><?php if ($user->can('shop.orders')): ?><a href="<?= url("/painel/loja/pedido/{$referral->order_id}") ?>"><strong><?= $e($referral->number) ?></strong></a><?php else: ?><strong><?= $e($referral->number) ?></strong><?php endif; ?><small><?= Money::format(Money::cents($referral->total)) ?></small></td>
        <td><strong><?= $referral->status === 'cancelled' ? 'Sem crédito' : Money::format(Money::cents($referral->reward)) ?></strong></td>
        <td><span class="loja-status <?= ['waiting' => 'pending', 'granted' => 'active', 'cancelled' => 'cancelled'][$referral->status] ?>"><?= Referrals::state($referral) ?></span></td>
        <td class="studio-table-action"><?php if ($referral->status !== 'cancelled'): ?><form method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="refuse"><input type="hidden" name="id" value="<?= (int)$referral->id ?>"><button class="studio-btn sm" data-confirm-submit="Cancelar o crédito desta indicação? Não dá para desfazer.">Cancelar crédito</button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?></section>
