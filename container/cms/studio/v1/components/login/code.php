<?php $this->layout('layouts/login'); ?>
<div class="cms-login cms-login--code">
    <main class="cms-login__access">
        <div class="cms-login__card">
            <h2>Digite o código do aplicativo</h2>
            <div class="ajax_response"></div>
            <form action="<?= url('/painel/login/codigo') ?>" method="post">
                <?= csrf_input() ?>
                <label for="code">Código de 6 números</label>
                <input id="code" name="code" inputmode="text" autocomplete="one-time-code" maxlength="20" required autofocus>
                <p class="cms-login__hint">Sem o celular? Use um dos códigos de reserva.</p>
                <button class="cms-login__submit">Entrar</button>
            </form>
        </div>
        <a class="cms-login__back" href="<?= url('/painel/sair') ?>">Entrar com outra conta</a>
    </main>
</div>
