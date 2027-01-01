<?php /** Cabeçalho e abas do editor do site. */ use Source\Platform\Content; $at = Content::TABS[$tab][1] ?? '/'; ?>
<header class="page__head"><div><h1>Site de vendas</h1><p>O que as pessoas veem antes de abrir uma loja. Salvar já muda o site, e em Versões dá para voltar.</p></div>
    <?php if ($site_url): ?><a class="button" href="<?= $e($site_url . $at) ?>" target="_blank" rel="noopener noreferrer">Ver a página</a><?php endif; ?></header>
<?php if (!$site_url): ?><p class="notice error">O site está desligado. Para ligar, preencha PLATFORM_SITE_HOST no .env do servidor.</p><?php endif; ?>
<nav class="tabs" aria-label="Partes do site"><?php foreach (Content::TABS as $key => [$label]): ?><a href="/site/<?= $key ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?><a href="/site/versoes" <?= $tab === 'versoes' ? 'aria-current="page"' : '' ?>>Versões</a></nav>
