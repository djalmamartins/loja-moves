<?php $states = ['new' => ['Enviando e-mail', 'busy'], 'waiting' => ['Falta confirmar', 'pending'], 'confirmed' => ['Na fila', 'busy'], 'creating' => ['Criando', 'busy'], 'failed' => ['Não deu certo', 'error'], 'discarded' => ['Descartado', '']]; ?>
<header class="page__head"><div><h1>Cadastro</h1><p>A página em que o lojista cria a própria loja e começa o teste sozinho.</p></div>
    <?php if ($settings->signup_open && !$missing): ?><a class="button" href="//<?= $e($host . strstr((string)$_SERVER['HTTP_HOST'], ':')) ?>" target="_blank" rel="noopener noreferrer">Ver a página</a><?php endif; ?></header>
<div class="columns columns--form">
    <form class="card stack" method="post" action="/cadastro"><?= $csrf ?>
        <header class="card__head"><h2>Regras</h2></header>
        <label class="check"><input type="checkbox" name="signup_open" value="1" <?= $settings->signup_open ? 'checked' : '' ?>>Aceitar lojas novas</label>
        <label>Dias de teste<input name="trial_days" value="<?= $e($settings->trial_days) ?>" inputmode="numeric" maxlength="3" aria-describedby="dias"><small id="dias">Vale para quem se cadastrar daqui em diante.</small></label>
        <label>Contato para contratar<input name="contact" value="<?= $e($settings->contact) ?>" maxlength="190" aria-describedby="contato"><small id="contato">E-mail ou telefone. Vai nos avisos de fim do teste.</small></label>
        <label>Termos de uso<input type="url" name="terms_url" value="<?= $e($settings->terms_url) ?>" maxlength="255" placeholder="https://"></label>
        <label>Política de privacidade<input type="url" name="privacy_url" value="<?= $e($settings->privacy_url) ?>" maxlength="255" placeholder="https://"></label>
        <div class="actions"><button class="button primary">Salvar</button></div>
    </form>
    <div class="columns__side">
        <?php if ($missing): ?><section class="card"><header class="card__head"><h2>Falta para abrir</h2></header><ul class="bullets"><?php foreach ($missing as $item): ?><li><?= $e(mb_strtoupper(mb_substr($item, 0, 1)) . mb_substr($item, 1)) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
        <section class="card"><header class="card__head"><h2>Ainda sem loja</h2></header>
            <?php if (!$signups): ?><p class="empty">Ninguém no meio do cadastro.</p><?php else: ?>
            <table class="table table--slim"><thead><tr><th>Loja</th><th>Situação</th><th>Quando</th></tr></thead><tbody>
            <?php foreach ($signups as $item): [$label, $tone] = $states[$item->status]; ?><tr><td><strong><?= $e($item->name) ?></strong><small><?= $soft($item->email) ?></small><?php if ($item->status === 'failed'): ?><small><?= $e($item->message) ?></small><?php endif; ?></td><td data-label="Situação"><span class="status <?= $tone ?>"><?= $label ?></span></td><td class="nowrap" data-label="Quando"><?= $date($item->created_at, 'd/m H:i') ?></td></tr><?php endforeach; ?>
            </tbody></table><?php endif; ?>
        </section>
    </div>
</div>
