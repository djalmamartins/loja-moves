<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

$this->layout('layouts/login');
$e = static fn($v): string => htmlspecialchars((string)$v);
$image = static fn(string $key): string => themeStudio('/assets/images/' . cms($key), 'default');
?>
<div class="cms-login">
    <section class="cms-login__product">
        <p class="cms-login__name"><img src="<?= $image('symbol') ?>" alt="" width="44" height="44"><span class="cms-wordmark"><?= cms_wordmark() ?></span></p>
        <h1><?= $e(cms('tagline')) ?></h1>
        <a class="cms-login__maker" href="<?= $e(cms('maker_url')) ?>" target="_blank" rel="noopener"><span>Feito pela</span><img src="<?= $image('maker_logo_dark') ?>" alt="<?= $e(cms('maker')) ?>" width="148" height="18"></a>
    </section>
    <main class="cms-login__access">
        <div class="cms-login__card">
            <img class="cms-login__store" src="<?= $e(Site::asset(Store::profile('brand.logo'))) ?>" alt="<?= $e(CONF_SITE_NAME) ?>">
            <h2>Entrar no painel da loja</h2>
            <div class="ajax_response"><?= flash() ?></div>
            <form action="<?= url('/painel/login') ?>" method="post">
                <?= csrf_input() ?>
                <label for="email">E-mail</label>
                <input id="email" name="email" type="email" value="<?= $e($cookie ?? '') ?>" autocomplete="username" required <?= empty($cookie) ? 'autofocus' : '' ?>>
                <label for="password">Senha</label>
                <span class="cms-login__password"><input id="password" name="password" type="password" autocomplete="current-password" required><button type="button" aria-controls="password" aria-pressed="false" data-show-password>Mostrar</button></span>
                <label class="cms-login__save"><input type="checkbox" name="save" value="1" <?= empty($cookie) ? '' : 'checked' ?>>Lembrar meu e-mail</label>
                <button class="cms-login__submit">Entrar</button>
            </form>
        </div>
        <a class="cms-login__back" href="<?= url('/') ?>">Voltar para a loja</a>
    </main>
</div>
