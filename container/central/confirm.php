<?php use Source\Platform\Models; ?>
<form class="card stack" method="post"><h1>Confirme a sua loja</h1>
    <?php if ($error): ?><p class="notice error" role="alert"><?= $e($error) ?></p><?php endif; ?>
    <dl class="facts"><div><dt>Loja</dt><dd><?= $e($row->name) ?></dd></div><div><dt>Seu e-mail</dt><dd><?= $e($row->email) ?></dd></div><div><dt>Layout</dt><dd><?= $e(Models::name($row->model)) ?></dd></div></dl>
    <label>Endereço<span class="suffix"><input name="slug" value="<?= $e($slug) ?>" maxlength="40" pattern="[a-z][a-z0-9\-]{2,39}" autocapitalize="none" autocomplete="off" required><span>.<?= $e($domain) ?></span></span></label>
    <button class="button primary">Criar minha loja</button>
</form>
