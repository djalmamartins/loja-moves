<?php
use Source\Platform\Console;
use Source\Platform\Models;

[$label, $tone] = Console::STATUS[$shop->status];
$here = '/loja/' . $e($shop->slug);
$words = ['created' => 'Loja criada', 'active' => 'Loja no ar', 'suspended' => 'Loja suspensa', 'domain_added' => 'Endereço acrescentado', 'domain_primary' => 'Endereço principal trocado', 'plan' => 'Plano trocado', 'trial' => 'Prazo do teste mudado', 'hired' => 'Loja contratada', 'trial_ended' => 'Teste encerrado, loja suspensa'];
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
        <?php if ($shop->trial_ends_on): ?>
        <section class="card stack"><header class="card__head"><h2>Teste</h2></header>
            <p class="help"><?= $shop->trial_ends_on < date('Y-m-d') ? 'O teste acabou em ' : 'A loja está em teste até ' ?><?= $date($shop->trial_ends_on) ?>. Marcar como contratada tira o prazo; a cobrança ainda é por sua conta.</p>
            <form class="inline" method="post" action="<?= $here ?>"><?= $csrf ?><label>Último dia do teste<input type="date" name="date" value="<?= $e($shop->trial_ends_on) ?>" min="<?= date('Y-m-d') ?>" required></label><button class="button" name="action" value="trial">Salvar</button></form>
            <div class="actions"><?= $button('hired', 'Marcar como contratada', 'primary') ?></div>
        </section>
        <?php endif; ?>
        <section class="card stack"><header class="card__head"><h2>Situação</h2></header>
            <?php if ($shop->status === 'active'): ?><p class="help">Suspender fecha a vitrine e o painel. Nada é apagado, e pagamentos já feitos continuam sendo confirmados.</p><div class="actions"><?= $busy ? '' : $button('access', 'Novo link de acesso') . $button('suspend', 'Suspender loja', 'danger', "Suspender {$shop->name}? A loja sai do ar na hora.") ?></div>
            <?php elseif ($shop->status === 'suspended'): ?><p class="help">A loja está fechada para clientes e para o lojista.</p><div class="actions"><?= $busy ? '' : $button('resume', 'Reativar loja', 'primary') ?></div>
            <?php else: ?><p class="help">A criação não terminou e a loja está fechada. Use “Tentar de novo” no pedido acima ou preencha Nova loja com o mesmo nome curto e endereço.</p><?php endif; ?>
        </section>
    </div>
</div>
<section class="card"><header class="card__head"><h2>Histórico</h2></header>
    <table class="table"><thead><tr><th>O que mudou</th><th>Detalhe</th><th>Quem</th><th>Quando</th></tr></thead><tbody>
    <?php foreach ($events as $event): ?><tr><td><strong><?= $e($words[$event->event] ?? $event->event) ?></strong></td><td data-label="Detalhe"><?= $e($event->detail ?: 'Sem detalhe') ?></td><td data-label="Quem"><?= $e($event->actor ?: 'Não registrado') ?></td><td data-label="Quando"><?= $date($event->created_at, 'd/m/Y H:i') ?></td></tr><?php endforeach; ?>
    </tbody></table>
</section>
