<?php
$value = static fn(string $field): string => $e($form[$field] ?? '');
$groups = array_unique(array_column($models, 'group'));
$days = (int)$settings->trial_days;
?>
<header class="open__head"><h1>Crie sua loja</h1><p>Teste por <?= $days === 1 ? '1 dia' : "{$days} dias" ?>, sem cartão. Escolha o layout, conte como a loja se chama e ela fica pronta na hora.</p></header>
<form class="signup" method="post" action="/" data-signup>
    <section class="card" aria-labelledby="passo-layout">
        <header class="picker__head"><h2 id="passo-layout">Escolha o layout</h2><label>Ramo<select data-group><option value="">Todos</option><?php foreach ($groups as $group): ?><option><?= $e($group) ?></option><?php endforeach; ?></select></label></header>
        <div class="picker">
            <?php foreach ($models as $slug => $model): ?><label data-of="<?= $e($model['group']) ?>"><input type="radio" name="layout" value="<?= $e($slug) ?>" <?= ($form['layout'] ?? '') === $slug ? 'checked' : '' ?> required><img src="<?= $e($model['cover']) ?>" alt="" width="960" height="720" loading="lazy"><span><?= $e($model['name']) ?></span></label>
            <?php endforeach; ?>
        </div>
        <button class="button picker__more" type="button" data-more hidden>Ver todos os layouts</button>
        <p class="help">Dá para trocar de layout depois, pelo painel.</p>
    </section>
    <section class="card stack signup__form" aria-labelledby="passo-dados">
        <header class="card__head"><h2 id="passo-dados">Sua loja</h2></header>
        <?php if ($error): ?><p class="notice error" role="alert"><?= $e($error) ?></p><?php endif; ?>
        <label>Nome da loja<input name="name" value="<?= $value('name') ?>" maxlength="120" autocomplete="organization" required></label>
        <label>Endereço<span class="suffix"><input name="slug" value="<?= $value('slug') ?>" maxlength="40" pattern="[a-z][a-z0-9\-]{2,39}" autocapitalize="none" autocomplete="off" required aria-describedby="livre"><span>.<?= $e($domain) ?></span></span><small id="livre" data-free aria-live="polite">Você pode usar um domínio próprio depois.</small></label>
        <label>Seu e-mail<input type="email" name="email" value="<?= $value('email') ?>" maxlength="190" autocomplete="email" required><small>Com ele você entra no painel.</small></label>
        <label>Seu CPF<input name="cpf" value="<?= $value('cpf') ?>" inputmode="numeric" maxlength="14" autocomplete="off" required></label>
        <?php if ($plans): ?><label>Plano depois do teste<select name="plan"><option value="">Decido depois</option><?php foreach ($plans as $plan): ?><option value="<?= (int)$plan->id ?>" <?= ($form['plan'] ?? '') === (string)$plan->id ? 'selected' : '' ?>><?= $e($plan->name) ?>, <?= $money($plan->price) ?> por mês</option><?php endforeach; ?></select><small>Nada é cobrado agora.</small></label><?php endif; ?>
        <label class="trap" aria-hidden="true">Não preencha<input name="site" tabindex="-1" autocomplete="off"></label>
        <label class="check"><input type="checkbox" name="terms" value="1" <?= ($form['terms'] ?? '') === '1' ? 'checked' : '' ?> required><span>Aceito os <a href="<?= $e($settings->terms_url) ?>" target="_blank" rel="noopener">termos de uso</a> e a <a href="<?= $e($settings->privacy_url) ?>" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
        <button class="button primary">Criar minha loja</button>
    </section>
</form>
