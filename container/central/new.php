<?php $value = static fn(string $field): string => $e($form[$field] ?? ''); ?>
<header class="page__head"><div><h1>Nova loja</h1><p>A loja nasce com o layout escolhido. No fim, você recebe um link para o lojista criar a senha dele.</p></div></header>
<form class="card stack narrow" method="post" action="/nova" data-new data-domain="<?= $e($domain) ?>"><?= $csrf ?>
    <div class="pair">
        <label>Nome da loja<input name="name" value="<?= $value('name') ?>" maxlength="120" required autofocus></label>
        <label>Nome curto<input name="slug" value="<?= $value('slug') ?>" maxlength="40" pattern="[a-z][a-z0-9\-]{2,39}" required aria-describedby="curto"><small id="curto">Letras minúsculas, números e hífens. Não muda depois.</small></label>
    </div>
    <label>Endereço<input name="host" value="<?= $value('host') ?>" maxlength="190" placeholder="minhaloja.com.br" autocapitalize="none" required aria-describedby="endereco"><small id="endereco">Sem http. O domínio precisa apontar para o servidor.</small></label>
    <div class="pair">
        <label>E-mail do lojista<input type="email" name="email" value="<?= $value('email') ?>" maxlength="190" required></label>
        <label>CPF do lojista<input name="cpf" value="<?= $value('cpf') ?>" inputmode="numeric" maxlength="14" required></label>
    </div>
    <div class="pair">
        <label>Layout<select name="model"><option value="">Padrão, sem ramo</option><?php $group = null; foreach ($models as $slug => $model): if ($model['group'] !== $group): echo $group === null ? '' : '</optgroup>', '<optgroup label="' . $e($group = $model['group']) . '">'; endif; ?><option value="<?= $e($slug) ?>" <?= ($form['model'] ?? '') === $slug ? 'selected' : '' ?>><?= $e($model['name']) ?></option><?php endforeach; echo $group === null ? '' : '</optgroup>'; ?></select></label>
        <label>Plano<select name="plan"><option value="">Sem plano</option><?php foreach ($plans as $plan): ?><option value="<?= (int)$plan->id ?>" <?= ($form['plan'] ?? '') === (string)$plan->id ? 'selected' : '' ?>><?= $e($plan->name) ?>, <?= $money($plan->price) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="actions"><button class="button primary">Criar loja</button><a class="button" href="/">Cancelar</a></div>
</form>
