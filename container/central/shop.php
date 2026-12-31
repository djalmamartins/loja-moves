<?php
use Source\Platform\Console;
use Source\Platform\Models;

[$label, $tone] = Console::STATUS[$shop->status];
$here = '/loja/' . $e($shop->slug);
$words = ['created' => 'Loja criada', 'bringing' => 'Vinda de outra instalação', 'brought' => 'Loja trazida e conferida', 'active' => 'Loja no ar', 'suspended' => 'Loja suspensa', 'domain_added' => 'Endereço acrescentado', 'domain_primary' => 'Endereço principal trocado', 'plan' => 'Plano trocado', 'trial' => 'Prazo do teste mudado', 'hired' => 'Loja sem cobrança', 'trial_ended' => 'Teste encerrado, loja suspensa', 'subscribed' => 'Assinatura confirmada', 'unsubscribed' => 'Assinatura cancelada', 'invoice_paid' => 'Mensalidade paga', 'invoice_refused' => 'Mensalidade recusada', 'invoice_refunded' => 'Mensalidade devolvida', 'late' => 'Mensalidade em atraso', 'late_closed' => 'Suspensa por atraso'];
$button = static fn(string $action, string $text, string $class = '', string $ask = ''): string => "<form method=\"post\" action=\"{$here}\">{$csrf}<button class=\"button {$class}\" name=\"action\" value=\"{$action}\"" . ($ask !== '' ? ' data-ask="' . $e($ask) . '"' : '') . ">{$text}</button></form>";
$busy = (bool)$requests;
?>
<header class="page__head"><div><p class="crumb"><a href="/">Lojas</a></p><h1><?= $e($shop->name) ?></h1><p><span class="status <?= $tone ?>"><?= $label ?></span></p></div>
    <?php if ($shop->status === 'active'): ?><div class="actions"><a class="button" href="<?= $e($url) ?>" target="_blank" rel="noopener noreferrer">Ver a loja</a><a class="button" href="<?= $e($url) ?>/painel" target="_blank" rel="noopener noreferrer">Painel da loja</a></div><?php endif; ?></header>
<?php require __DIR__ . '/waiting.php'; ?>
<?php if ($link): ?>
<section class="card stack"><header class="card__head"><h2>Link de acesso do lojista</h2></header><p class="help">Copie agora: ele não aparece de novo. Vale por sete dias, uma única vez. Com ele, <?= $e($shop->owner_email) ?> cria a senha; depois entra em <?= $e($url) ?>/painel.</p>
    <div class="copy"><input value="<?= $e($link) ?>" readonly aria-label="Link de acesso"><button class="button primary" type="button" data-copy>Copiar</button></div></section>
<?php elseif ($ready): ?>
<section class="card card--row"><div><h2>O link de acesso está pronto</h2><p class="help">Com ele, o lojista cria a senha do painel. Aparece uma vez só.</p></div><?= $button('reveal', 'Mostrar o link', 'primary') ?></section>
<?php endif; ?>
<div class="columns">
    <div class="columns__side">
        <section class="card"><header class="card__head"><h2>Cadastro</h2></header>
            <dl class="facts"><div><dt>Lojista</dt><dd><?= $e($shop->owner_email) ?></dd></div><div><dt>Nome curto</dt><dd><?= $e($shop->slug) ?></dd></div><div><dt>Layout de origem</dt><dd><?= $e(Models::name($shop->model)) ?></dd></div><div><dt>Desde</dt><dd><?= $date($shop->created_at) ?></dd></div></dl>
        </section>
        <section class="card"><header class="card__head"><h2>Endereços</h2></header>
            <ul class="list"><?php foreach ($domains as $domain): ?><li><span><?= $e($domain->host) ?></span><?php if ($domain->is_primary): ?><small>Principal</small><?php elseif (!$busy): ?><form method="post" action="<?= $here ?>"><?= $csrf ?><input type="hidden" name="host" value="<?= $e($domain->host) ?>"><button class="button" name="action" value="primary" data-ask="Os clientes passam a ver <?= $e($domain->host) ?>. Trocar?">Tornar principal</button></form><?php endif; ?></li><?php endforeach; ?></ul>
            <form class="inline" method="post" action="<?= $here ?>"><?= $csrf ?><label>Novo endereço<input name="host" maxlength="190" placeholder="www.minhaloja.com.br" autocapitalize="none" required></label><button class="button" name="action" value="domain" <?= $busy ? 'disabled' : '' ?>>Acrescentar</button></form>
        </section>
    </div>
    <div class="columns__side">
        <section class="card"><header class="card__head"><h2>Plano</h2></header>
            <form class="inline" method="post" action="<?= $here ?>"><?= $csrf ?><label>Plano contratado<select name="plan"><option value="">Sem plano</option><?php foreach ($plans as $plan): ?><option value="<?= (int)$plan->id ?>" <?= (int)$shop->plan_id === (int)$plan->id ? 'selected' : '' ?>><?= $e($plan->name) ?>, <?= $money($plan->price) ?></option><?php endforeach; ?></select></label><button class="button" name="action" value="plan">Salvar</button></form>
        </section>
        <section class="card stack"><header class="card__head"><h2>Mensalidade</h2></header>
            <p class="help"><?php $today = date('Y-m-d');
                if ($shop->trial_ends_on): echo $shop->trial_ends_on < $today ? 'O teste acabou em ' : 'A loja está em teste até ', $date($shop->trial_ends_on), '.';
                elseif ($shop->paid_until): echo $shop->paid_until < $today ? 'Em atraso. O período pago terminou em ' : 'Em dia até ', $date($shop->paid_until), '.';
                else: echo 'Sem prazo e sem cobrança.'; endif;
                if ($live && !in_array($live->status, ['cancelled', 'failed'], true)): echo ' ', ['new' => 'Assinatura sendo criada', 'pending' => 'Falta o lojista confirmar no Mercado Pago', 'active' => 'Assinatura no Mercado Pago', 'changing' => 'Trocando de plano', 'cancelling' => 'Assinatura sendo cancelada'][$live->status], ': ', $e($live->plan), ', ', $money($live->price), ' por mês.'; endif;
                echo $billing ? '' : ' A cobrança está desligada.'; ?></p>
            <?php if ($live?->message): ?><p class="notice error"><?= $e($live->message) ?></p><?php endif; ?>
            <?php if ($shop->trial_ends_on): ?><form class="inline" method="post" action="<?= $here ?>"><?= $csrf ?><label>Último dia do teste<input type="date" name="date" value="<?= $e($shop->trial_ends_on) ?>" min="<?= $today ?>" required></label><button class="button" name="action" value="trial">Salvar</button></form><?php endif; ?>
            <form class="inline inline--two" method="post" action="<?= $here ?>"><?= $csrf ?><label>Valor recebido (R$)<input name="amount" inputmode="decimal" placeholder="0,00" required></label><label>Vale até<input type="date" name="until" min="<?= $today ?>" value="<?= date('Y-m-d', strtotime('+1 month')) ?>" required></label><button class="button" name="action" value="paid">Anotar</button></form>
            <?php if ($pay): ?><label>Página da mensalidade, para mandar ao lojista<span class="copy"><input value="<?= $e($pay) ?>" readonly><button class="button" type="button" data-copy>Copiar</button></span></label><?php endif; ?>
            <div class="actions"><?= $shop->trial_ends_on || $shop->paid_until ? $button('hired', 'Deixar sem cobrança', '', 'A loja fica no ar sem prazo e sem mensalidade. Continuar?') : '' ?><?= $live && in_array($live->status, ['new', 'pending', 'active', 'changing'], true) ? $button('unsubscribe', 'Cancelar assinatura', 'danger', 'O Mercado Pago para de cobrar este lojista. Cancelar?') : '' ?></div>
        </section>
        <section class="card stack"><header class="card__head"><h2>Situação</h2></header>
            <?php if ($shop->status === 'active'): ?><p class="help">Suspender fecha a vitrine e o painel. Nada é apagado, e pagamentos já feitos continuam sendo confirmados.<?= $live?->status === 'active' ? ' A assinatura segue cobrando até ser cancelada.' : '' ?></p><div class="actions"><?= $busy ? '' : $button('access', 'Novo link de acesso') . $button('suspend', 'Suspender loja', 'danger', "Suspender {$shop->name}? A loja sai do ar na hora.") ?></div>
            <?php elseif ($shop->status === 'suspended'): ?><p class="help">A loja está fechada para clientes e para o lojista.</p><div class="actions"><?= $busy ? '' : $button('resume', 'Reativar loja', 'primary') ?></div>
            <?php else: ?><p class="help">A criação não terminou e a loja está fechada. Use “Tentar de novo” no pedido acima ou preencha Nova loja com o mesmo nome curto e endereço.</p><?php endif; ?>
        </section>
    </div>
</div>
<?php $bills = ['paid' => ['Paga', 'active'], 'pending' => ['A cobrar', 'pending'], 'refused' => ['Recusada', 'error'], 'refunded' => ['Devolvida', '']]; if ($invoices): ?>
<section class="card"><header class="card__head"><h2>Mensalidades</h2></header>
    <table class="table"><thead><tr><th>Cobrança</th><th>Valor</th><th>Por onde</th><th>Situação</th></tr></thead><tbody>
    <?php foreach ($invoices as $bill): ?><tr><td><strong><?= $date($bill->due_on) ?></strong></td><td data-label="Valor"><?= $money($bill->amount) ?></td><td data-label="Por onde"><?= $e($bill->actor) ?></td><td data-label="Situação"><span class="status <?= $bills[$bill->status][1] ?>"><?= $bills[$bill->status][0] ?></span></td></tr><?php endforeach; ?>
    </tbody></table>
</section>
<?php endif; ?>
<section class="card"><header class="card__head"><h2>Histórico</h2></header>
    <table class="table"><thead><tr><th>O que mudou</th><th>Detalhe</th><th>Quem</th><th>Quando</th></tr></thead><tbody>
    <?php foreach ($events as $event): ?><tr><td><strong><?= $e($words[$event->event] ?? $event->event) ?></strong></td><td data-label="Detalhe"><?= $e($event->detail ?: 'Sem detalhe') ?></td><td data-label="Quem"><?= $e($event->actor ?: 'Não registrado') ?></td><td data-label="Quando"><?= $date($event->created_at, 'd/m/Y H:i') ?></td></tr><?php endforeach; ?>
    </tbody></table>
</section>
