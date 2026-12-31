<section class="wrap note"><h1>Entrar na sua loja</h1><p class="lead">Cada loja tem o seu painel. Diga o endereço da sua, e abrimos a entrada dela.</p>
    <form class="sheet" method="post" action="/entrar"><?php if ($error): ?><p class="notice" role="alert"><?= $e($error) ?></p><?php endif; ?>
        <label>Endereço da loja<input name="address" value="<?= $e($asked) ?>" maxlength="190" autocapitalize="none" autocomplete="url" placeholder="minhaloja<?= $domain ? '.' . $e($domain) : '.com.br' ?>" required autofocus></label>
        <button class="button primary big">Continuar</button><p class="small">Ainda não tem loja? <a href="/comecar">Comece por aqui</a></p></form>
    <?php if ($team): ?><p class="small">Da equipe da Moves? <a href="/painel">Entrar no painel da Moves</a></p><?php endif; ?>
</section>
