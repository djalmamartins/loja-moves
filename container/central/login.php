<h1>Entrar</h1>
<form class="stack" method="post" action="/entrar"><?= $csrf ?>
    <label>E-mail<input type="email" name="email" autocomplete="username" required autofocus></label>
    <label>Senha<input type="password" name="password" autocomplete="current-password" required></label>
    <button class="button primary">Continuar</button>
</form>
