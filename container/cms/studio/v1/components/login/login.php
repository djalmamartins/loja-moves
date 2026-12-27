<?php $this->layout('layouts/login'); ?>
<main class="connect-login" style="--login-cover:linear-gradient(140deg,#2d0a52,#5a189a)">
    <section class="connect-login__visual">
        <div class="connect-login__shade"></div>
        <div class="connect-login__visual-content">
            <div class="connect-login__pitch">
                <span class="connect-login__line"></span>
                <h1><?= htmlspecialchars(CONF_SITE_NAME) ?><br><strong>Studio</strong></h1>
                <p>Produtos, estoque, pedidos e canais de venda no mesmo lugar.</p>
            </div>
        </div>
    </section>
    <section class="connect-login__access">
        <div class="connect-login__card">
            <header>
                <span>STUDIO</span>
                <h2>Entrar no painel</h2>
                <p>Acesse sua conta para continuar</p>
            </header>
            <div class="ajax_response"><?= flash() ?></div>
            <form action="<?= url('/studio/login') ?>" method="post">
                <?= csrf_input() ?>
                <label><span>E-mail</span><span class="connect-login__field"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6.5h18v12H3zM3.5 7l8.5 7 8.5-7"/></svg><input name="email" type="email" value="<?= htmlspecialchars($cookie ?? '') ?>" placeholder="seu@email.com" autocomplete="username" required></span></label>
                <label><span>Senha</span><span class="connect-login__field"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 10h12v10H6zM8.5 10V7.5a3.5 3.5 0 0 1 7 0V10"/></svg><input id="studioPassword" name="password" type="password" placeholder="Sua senha" autocomplete="current-password" required><button class="connect-login__eye" type="button" aria-label="Mostrar senha" aria-controls="studioPassword"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-5 9.5-5 9.5 5 9.5 5-3.5 5-9.5 5-9.5-5-9.5-5z"/><circle cx="12" cy="12" r="2.5"/></svg></button></span></label>
                <div class="connect-login__options"><label class="connect-login__remember"><input type="checkbox" name="save" value="1"><span>Lembrar meu e-mail</span></label><span>Área restrita</span></div>
                <button class="connect-login__submit" type="submit"><span>Entrar</span><strong>→</strong></button>
            </form>
            <footer><span class="connect-login__lock" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path></svg></span> Acesso registrado</footer>
        </div>
        <a class="connect-login__back" href="<?= url('/') ?>">← Voltar à loja</a>
    </section>
</main>
<?php $this->start('scripts') ?><script>(function(){const b=document.querySelector('.connect-login__eye'),p=document.getElementById('studioPassword');if(!b||!p)return;b.addEventListener('click',function(){const v=p.type==='text';p.type=v?'password':'text';b.setAttribute('aria-label',v?'Mostrar senha':'Ocultar senha');b.classList.toggle('is-visible',!v);});})();</script><?php $this->stop() ?>
