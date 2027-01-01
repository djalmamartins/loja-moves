<?php
/** Mensalidade vista pelo lojista. */
use Source\Platform\Disk;
use Source\Platform\Models;

$today = date('Y-m-d');
$names = array_column($plans, 'name', 'id');
$waiting = $live && in_array($live->status, ['new', 'changing', 'cancelling'], true);
$bills = ['paid' => ['Paga', 'active'], 'pending' => ['A cobrar', 'pending'], 'refused' => ['Recusada', 'error'], 'refunded' => ['Devolvida', '']];
$chosen = (int)($live->plan_id ?? $shop->plan_id);
?>
<section class="card stack"<?= $waiting ? ' data-wait="' . $e($mark) . '"' : '' ?>>
    <h1><?= $e($shop->name) ?></h1>
    <?php if ($error): ?><p class="notice error" role="alert"><?= $e($error) ?></p><?php endif; ?>
    <?php if ($failed): ?><p class="notice error" role="alert">O Mercado Pago não aceitou o pedido. Confira o e-mail da conta e tente de novo, ou fale com a gente: <?= $e($settings->contact) ?></p><?php endif; ?>
    <dl class="facts">
        <div><dt>Situação</dt><dd><?php
            if ($shop->status !== 'active'): echo 'Fora do ar';
            elseif ($shop->trial_ends_on): echo 'Em teste até ', $date($shop->trial_ends_on);
            elseif ($shop->paid_until && $shop->paid_until < $today): echo 'Em atraso desde ', $date($shop->paid_until);
            elseif ($shop->paid_until): echo 'Em dia até ', $date($shop->paid_until);
            else: echo 'No ar'; endif; ?></dd></div>
        <?php if ($live): ?><div><dt>Assinatura</dt><dd><?= $e($names[$live->plan_id] ?? 'Plano atual') ?>, <?= $live->extra_space ? 'com mais ' . Disk::space((int)$live->extra_space) . ', ' : '' ?><?= $money($live->price) ?> por mês</dd></div><?php endif; ?>
        <?php $limit = Disk::limit($shop->max_space, $shop->extra_space, $shop->gift_space); ?><div><dt>Espaço em disco</dt><dd><?= Disk::size($used), $limit === null ? ' em uso' : ' de ' . Disk::space($limit) . ' em uso' ?></dd></div>
    </dl>
    <?php if ($live?->status === 'pending'): ?>
    <p class="help">Falta confirmar o cartão no Mercado Pago. <?= $live->starts_on > $today ? 'A primeira cobrança é só em ' . $date($live->starts_on) . '.' : 'A primeira cobrança sai na confirmação.' ?> Entre lá com a conta <?= $e($live->payer_email) ?>.</p>
    <div class="actions"><a class="button primary" href="<?= $e($live->link) ?>">Confirmar no Mercado Pago</a></div>
    <?php elseif ($waiting): ?>
    <p class="help">Falando com o Mercado Pago. Leva alguns segundos.</p><div class="bar" role="progressbar" aria-label="Aguarde"></div>
    <?php endif; ?>
</section>
<?php if (!$settings->billing_on): ?>
<section class="card stack"><h2>Contratar</h2><p class="help">Para contratar ou tirar dúvidas, fale com a gente: <?= $e($settings->contact) ?></p></section>
<?php elseif (!$waiting && $plans): ?>
<form class="card stack" method="post" data-total><h2><?= $live ? 'Mudar o plano ou o espaço' : 'Escolha o plano' ?></h2>
    <div class="plans"><?php foreach ($plans as $plan): if (!$plan->active) { continue; } $price = $live && (int)$live->plan_id === (int)$plan->id ? (float)$live->price - (float)$live->extra_price : (float)$plan->price; ?><label><input type="radio" name="plan" value="<?= (int)$plan->id ?>" data-price="<?= $price ?>" <?= $plan->max_space === null ? 'data-free' : '' ?> <?= $chosen === (int)$plan->id ? 'checked' : '' ?> required><strong><?= $e($plan->name) ?></strong><strong><?= $money($price) ?></strong><small><?= $e(Models::limits($plan)) ?><?= $plan->description ? '. ' . $e($plan->description) : '' ?></small></label><?php endforeach; ?></div>
    <label>Espaço extra<select name="extra"><?php foreach ($extras as $mb => $cost): ?><option value="<?= $mb ?>" data-price="<?= $cost ?>" <?= $mb === (int)($live->extra_space ?? 0) ? 'selected' : '' ?>><?= $mb ? 'Mais ' . Disk::space($mb) . ', ' . $money($cost) . ' por mês' : 'Só o espaço do plano' ?></option><?php endforeach; ?></select><small>Soma ao espaço do plano, e o valor entra na mensalidade.</small></label>
    <p class="total" hidden>Total por mês<strong></strong></p>
    <?php if (!$live): ?><label>E-mail da sua conta no Mercado Pago<input type="email" name="email" value="<?= $e($shop->owner_email) ?>" maxlength="190" required><small>O cartão é informado no Mercado Pago, não aqui.</small></label>
    <?php else: ?><p class="help">O valor novo vale a partir da próxima cobrança.</p><?php endif; ?>
    <div class="actions"><button class="button primary" name="action" value="choose"><?= $live ? 'Salvar mudança' : 'Assinar' ?></button></div>
</form>
<?php endif; ?>
<?php if ($invoices): ?>
<section class="card"><header class="card__head"><h2>Cobranças</h2></header>
    <ul class="list list--bills"><?php foreach ($invoices as $bill): ?><li><span><?= $date($bill->due_on) ?></span><span><?= $money($bill->amount) ?></span><span class="status <?= $bills[$bill->status][1] ?>"><?= $bills[$bill->status][0] ?></span></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>
<?php if ($live && in_array($live->status, ['pending', 'active'], true)): ?>
<form class="card card--row" method="post"><div><h2>Cancelar assinatura</h2><p class="help">As cobranças param. A loja fica no ar até o fim do período pago.</p></div><button class="button danger" name="action" value="cancel" data-sure>Cancelar</button></form>
<?php endif; ?>
