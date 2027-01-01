<?php
/** Moldura do painel da Moves. $content vem da tela; sem $admin é a entrada. */
$images = '/container/cms/studio/v1/assets/images/';
[$before, $after] = array_pad(explode($cms['name_accent'], $cms['name'], 2), 2, '');
$wordmark = $e($before) . '<b>' . $e($cms['name_accent']) . '</b>' . $e($after);
$icons = [
    'shops' => '<path d="M4 9h16l-1.500-5h-13zM5 9v11h14V9M9 20v-6h6v6"/>', 'new' => '<path d="M12 5v14M5 12h14"/>', 'plans' => '<path d="M4 7h16v11H4zM4 11h16"/>',
    'billing' => '<path d="M12 4v16M16 7.500c-.8-1-2.200-1.500-4-1.500-2.200 0-4 1-4 3s1.800 2.600 4 3 4 1 4 3-1.800 3-4 3c-1.800 0-3.200-.5-4-1.500"/>',
    'signups' => '<path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 20c.6-3.600 3.600-5 8-5 1 0 2 .1 2.800.300M18 14v6m-3-3h6"/>',
    'leads' => '<path d="M4 5h16v11H9.500L5 20v-4H4zM8 9h8M8 12h5"/>', 'site' => '<path d="M4 5h16v14H4zM4 9h16M7 7h.010M10 7h.010M8 13h4v3H8zM15 13h2m-2 3h2"/>', 'history' => '<path d="M12 4a8 8 0 1 1-7.400 5M4 4v5h5M12 8v4.500l3 2"/>',
    'password' => '<path d="M6 11h12v9H6zM8.500 11V8a3.500 3.500 0 0 1 7 0v3"/>', 'out' => '<path d="M14 5H5v14h9M10 12h10m-3.500-3.500L20 12l-3.500 3.500"/>', 'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
];
$icon = static fn(string $name): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">' . $icons[$name] . '</svg>';
?>
<!doctype html>
<html lang="pt-BR" style="--accent:<?= $e($cms['panel_accent']) ?>;--canvas:<?= $e($cms['panel_canvas']) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> | Painel da Moves</title>
    <link rel="icon" href="<?= $images . $e($cms['symbol']) ?>">
    <link rel="stylesheet" href="<?= $file('/container/central/assets/central.css') ?>">
    <script src="<?= $file('/container/central/assets/central.js') ?>" defer></script>
</head>
<?php if (!$admin): ?>
<body class="door">
<main class="card door__card">
    <p class="brand"><img src="<?= $images . $e($cms['symbol']) ?>" alt="" width="40" height="40"><span><strong><?= $wordmark ?></strong><small>Painel da Moves</small></span></p>
    <?php if ($flash): ?><p class="notice <?= $e($flash[0]) ?>" role="alert"><?= $e($flash[1]) ?></p><?php endif; ?>
    <?= $content ?>
</main>
</body>
<?php else: ?>
<body>
<a class="skip" href="#conteudo">Ir para o conteúdo</a>
<header class="side">
    <a class="brand" href="/"><img src="<?= $images . $e($cms['symbol']) ?>" alt="" width="34" height="34"><span><strong><?= $wordmark ?></strong><small>Painel da Moves</small></span></a>
    <button class="side__toggle" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menu" data-menu><?= $icon('menu') ?></button>
    <div class="side__menu" id="menu">
        <nav aria-label="Menu do painel">
            <?php foreach (['shops' => ['/', 'Lojas'], 'new' => ['/nova', 'Nova loja'], 'leads' => ['/interessados', 'Interessados'], 'plans' => ['/planos', 'Planos'], 'billing' => ['/cobranca', 'Cobrança'], 'signups' => ['/cadastro', 'Cadastro'], 'site' => ['/site/inicio', 'Site de vendas'], 'history' => ['/historico', 'Histórico'], 'password' => ['/senha', 'Trocar senha']] as $key => [$href, $label]): ?><a href="<?= $href ?>" <?= $app === $key ? 'aria-current="page"' : '' ?>><?= $icon($key) ?><?= $label ?><?php if ($key === 'leads' && $fresh): ?><b class="count" aria-label="<?= $fresh ?> sem resposta"><?= $fresh ?></b><?php endif; ?></a>
            <?php endforeach; ?>
        </nav>
        <form method="post" action="/sair"><?= $csrf ?><p><strong><?= $e($admin->name) ?></strong><small><?= $e($admin->email) ?></small></p><button aria-label="Sair" title="Sair"><?= $icon('out') ?></button></form>
    </div>
</header>
<main class="page" id="conteudo" tabindex="-1">
    <?php if ($flash): ?><p class="notice <?= $e($flash[0]) ?>" role="status"><?= $e($flash[1]) ?></p><?php endif; ?>
    <?= $content ?>
</main>
</body>
<?php endif; ?>
</html>
