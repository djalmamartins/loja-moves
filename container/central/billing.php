<?php $bills = ['paid' => ['Paga', 'active'], 'pending' => ['A cobrar', 'pending'], 'refused' => ['Recusada', 'error'], 'refunded' => ['Devolvida', '']]; $has = static fn(string $key): string => in_array($key, $keys, true) ? 'Guardada. Preencha só para trocar.' : 'Ainda não cadastrada.'; ?>
<header class="page__head"><div><h1>Cobrança</h1><p>Mensalidades das lojas, pelo Mercado Pago da Moves.</p></div></header>
<div class="columns columns--form">
    <form class="card stack" method="post" action="/cobranca" autocomplete="off"><?= $csrf ?>
        <header class="card__head"><h2>Regras</h2></header>
        <label class="check"><input type="checkbox" name="billing_on" value="1" <?= $settings->billing_on ? 'checked' : '' ?>>Cobrar as mensalidades</label>
        <p class="help">Desligada, ninguém contrata pela página nem é suspenso por atraso. Assinaturas já feitas continuam sendo cobradas pelo Mercado Pago.</p>
        <label>Dias de tolerância<input name="grace_days" value="<?= (int)$settings->grace_days ?>" inputmode="numeric" maxlength="2" required aria-describedby="tolerancia"><small id="tolerancia">Contados do aviso de atraso até a loja sair do ar.</small></label>
        <label>Chave de acesso (Access Token)<input type="password" name="mp_token" maxlength="300" autocomplete="new-password" aria-describedby="chave"><small id="chave"><?= $has('mp_token') ?></small></label>
        <label>Assinatura secreta dos avisos<input type="password" name="mp_secret" maxlength="300" autocomplete="new-password" aria-describedby="segredo"><small id="segredo"><?= $has('mp_secret') ?></small></label>
        <?php if ($hook): ?><label>Endereço para os avisos<span class="copy"><input value="<?= $e($hook) ?>" readonly><button class="button" type="button" data-copy>Copiar</button></span><small>No Mercado Pago, em Suas integrações, Webhooks, com o evento Planos e assinaturas.</small></label><?php endif; ?>
        <div class="actions"><button class="button primary">Salvar</button></div>
    </form>
    <div class="columns__side">
        <?php if ($missing): ?><section class="card"><header class="card__head"><h2>Falta para ligar</h2></header><ul class="bullets"><?php foreach ($missing as $item): ?><li><?= $e($item) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
        <?php if ($troubles): ?><section class="card"><header class="card__head"><h2>Precisam de atenção</h2></header><ul class="requests"><?php foreach ($troubles as $item): ?><li class="requests__plain"><p><strong><a href="/loja/<?= $e($item->slug) ?>"><?= $e($item->name) ?></a></strong><small><?= $e($item->message) ?></small></p></li><?php endforeach; ?></ul></section><?php endif; ?>
        <section class="card"><header class="card__head"><h2>Em atraso</h2></header>
            <?php if (!$late): ?><p class="empty">Nenhuma loja em atraso.</p><?php else: ?>
            <table class="table table--slim"><thead><tr><th>Loja</th><th>Pago até</th><th>Situação</th></tr></thead><tbody>
            <?php foreach ($late as $item): ?><tr><td><a href="/loja/<?= $e($item->slug) ?>"><strong><?= $e($item->name) ?></strong></a></td><td class="nowrap" data-label="Pago até"><?= $date($item->paid_until) ?></td><td data-label="Situação"><span class="status <?= $item->status === 'active' ? 'pending' : 'error' ?>"><?= $item->status === 'active' ? 'Na tolerância' : 'Suspensa' ?></span></td></tr><?php endforeach; ?>
            </tbody></table><?php endif; ?>
        </section>
    </div>
</div>
<section class="card"><header class="card__head"><h2>Últimas mensalidades</h2></header>
    <?php if (!$invoices): ?><p class="empty">Nenhuma cobrança ainda.</p><?php else: ?>
    <table class="table"><thead><tr><th>Loja</th><th>Cobrança</th><th>Valor</th><th>Por onde</th><th>Situação</th></tr></thead><tbody>
    <?php foreach ($invoices as $bill): ?><tr><td><a href="/loja/<?= $e($bill->slug) ?>"><strong><?= $e($bill->name) ?></strong></a></td><td class="nowrap" data-label="Cobrança"><?= $date($bill->due_on) ?></td><td class="nowrap" data-label="Valor"><?= $money($bill->amount) ?></td><td data-label="Por onde"><?= $soft($bill->actor) ?></td><td data-label="Situação"><span class="status <?= $bills[$bill->status][1] ?>"><?= $bills[$bill->status][0] ?></span></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
</section>
