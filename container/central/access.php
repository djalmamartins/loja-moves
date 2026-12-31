<?php if (!$person): ?><h1>Este link não vale mais</h1>
<p>Ele serve uma vez só e tem prazo. Gere outro no computador em que a Moveshop roda, ou <a href="/entrar">entre com a sua senha</a>.</p>
<?php else: ?><h1>Crie a sua senha</h1>
<form class="stack" method="post" action="/acesso/<?= $e($code) ?>"><?= $csrf ?>
    <label>Seu usuário<input type="email" name="email" value="<?= $e($person->email) ?>" autocomplete="username" readonly></label>
    <label>Senha<input type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required autofocus aria-describedby="regra"><small id="regra">De 10 a 72 caracteres.</small></label>
    <label>Repita a senha<input type="password" name="again" autocomplete="new-password" minlength="10" maxlength="72" required></label>
    <button class="button primary">Salvar e continuar</button>
</form>
<?php endif; ?>
