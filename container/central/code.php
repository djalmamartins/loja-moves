<?php if ($key): ?>
<h1>Ligue o seu celular</h1>
<p class="help">Este painel cuida de todas as lojas, por isso a entrada pede também um código do celular. Abra o Google Authenticator ou outro autenticador e leia a imagem.</p>
<div class="qr"><?= $image ?></div>
<p class="help">Sem câmera, digite esta chave no aplicativo:<code><?= $e(trim(chunk_split($key, 4, ' '))) ?></code></p>
<?php else: ?>
<h1>Código do celular</h1>
<p class="help">Digite os seis números que aparecem agora no aplicativo autenticador.</p>
<?php endif; ?>
<form class="stack" method="post" action="/codigo"><?= $csrf ?>
    <label>Código<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus></label>
    <button class="button primary">Entrar</button>
</form>
<form class="door__other" method="post" action="/sair"><?= $csrf ?><button class="link">Usar outra conta</button></form>
