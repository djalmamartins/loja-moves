<header class="page__head"><div><h1>Trocar senha</h1><p>Vale para o painel da Moves. As outras sessões abertas são encerradas.</p></div></header>
<form class="card stack narrow" method="post" action="/senha"><?= $csrf ?>
    <label>Senha atual<input type="password" name="current" autocomplete="current-password" required></label>
    <label>Senha nova<input type="password" name="new" autocomplete="new-password" minlength="10" maxlength="72" required aria-describedby="nova"><small id="nova">De 10 a 72 caracteres.</small></label>
    <div class="actions"><button class="button primary">Trocar senha</button></div>
</form>
