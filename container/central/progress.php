<?php if ($row->status === 'done'): $address = \Source\Platform\Env::get('PLATFORM_SCHEME', 'https') . "://{$row->slug}.{$domain}"; ?>
<section class="card stack"><h1>Sua loja está pronta</h1>
    <?php if ($link): ?><p class="help">Agora escolha a senha do painel. Depois, entre com <?= $e($row->email) ?>.</p>
    <div class="actions"><a class="button primary" href="<?= $e($link) ?>">Criar minha senha</a><a class="button" href="<?= $e($address) ?>">Ver a loja</a></div>
    <?php else: ?><p class="help">Entre no painel com <?= $e($row->email) ?> e a sua senha.</p><div class="actions"><a class="button primary" href="<?= $e($address) ?>/painel">Abrir o painel</a></div><?php endif; ?></section>
<?php elseif (in_array($row->status, ['failed', 'discarded'], true)): ?>
<section class="card stack"><h1>Sua loja vai demorar mais um pouco</h1><p class="help">Algo parou no meio, e a nossa equipe já vê o seu pedido. Se preferir, fale com a gente: <?= $e($settings->contact) ?></p></section>
<?php else: ?>
<section class="card stack" data-wait="<?= $e($row->status) ?>"><h1>Criando a sua loja</h1><p class="help">Leva alguns segundos. Esta página avisa quando terminar.</p><div class="bar" role="progressbar" aria-label="Criando a loja"></div></section>
<?php endif; ?>
