<?php
/** Moldura do site de vendas. $content vem da página. */
require __DIR__ . '/parts.php';
$images = '/container/cms/studio/v1/assets/images/';
[$before, $after] = array_pad(explode($cms['name_accent'], $cms['name'], 2), 2, '');
$brand = '<a class="brand" href="/"><img src="' . $e($cms['icon']) . '" alt="" width="36" height="36"><strong>' . $e($before) . '<b>' . $e($cms['name_accent']) . '</b>' . $e($after) . '</strong></a>';
$links = ['layouts' => ['/layouts', 'Layouts']] + ($site['portfolio']['items'] ? ['portfolio' => ['/portfolio', 'Portfólio']] : []) + ['plans' => ['/planos', 'Planos'], 'integrations' => ['/integracoes', 'Integrações']] + ($site['parceiros']['on'] ? ['partners' => ['/parceiros', 'Parceiros']] : []);
$here = $page === 'layout' ? 'layouts' : $page;
$contact = $site['contato'];
$digits = preg_replace('/\D/', '', $contact['whatsapp']);
?>
<!doctype html>
<html lang="pt-BR" style="--accent:<?= $e($cms['color']) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $title === '' ? $e("{$cms['name']}: {$site['inicio']['title']}") : $e("{$title} | {$cms['name']}") ?></title>
    <meta name="description" content="<?= $e($contact['description']) ?>">
    <link rel="icon" href="<?= $e($cms['icon']) ?>">
    <link rel="preload" href="/container/cms/studio/v1/assets/fonts/archivo.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= $file('/container/central/assets/site.css') ?>">
    <script src="<?= $file('/container/central/assets/site.js') ?>" defer></script>
</head>
<body>
<a class="skip" href="#conteudo">Ir para o conteúdo</a>
<header class="top"><div class="wrap top__in">
    <?= $brand ?>
    <a class="button primary top__short" href="/comecar"><?= $e($site['inicio']['button']) ?></a>
    <button class="top__toggle" type="button" aria-expanded="false" aria-controls="menu" data-menu><span class="hide">Menu</span><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
    <div class="top__menu" id="menu">
        <nav aria-label="Principal">
            <?php if ($groups): ?><div class="mega" data-mega><a href="/recursos" <?= $here === 'features' ? 'aria-current="page"' : '' ?>>Recursos</a><button type="button" aria-expanded="false" aria-controls="recursos-menu" aria-label="Abrir recursos"><svg viewBox="0 0 12 12" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 4 4 4 4-4"/></svg></button>
                <div class="mega__box" id="recursos-menu"><div class="wrap mega__in" style="--count:<?= min(5, count($groups)) ?>"><?php foreach ($groups as $group => $items): ?><div><h2><?= $e($group) ?></h2><ul><?php foreach ($items as $item): ?><li><a href="/recursos#<?= $anchor($item['title']) ?>"><?= $e($item['title']) ?></a></li><?php endforeach; ?></ul></div><?php endforeach; ?></div></div>
            </div><?php endif; ?>
            <?php foreach ($links as $key => [$href, $label]): ?><a href="<?= $href ?>" <?= $here === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?>
        </nav>
        <div class="top__go"><a class="button" href="/entrar">Fazer login</a><a class="button primary" href="/comecar"><?= $e($site['inicio']['button']) ?></a></div>
    </div>
</div></header>
<main id="conteudo" tabindex="-1"><?= $content ?></main>
<footer class="foot"><div class="wrap foot__in">
    <div class="foot__brand"><?= $brand ?><p><?= $e($contact['description']) ?></p></div>
    <nav aria-label="Rodapé"><h2>Moveshop</h2><ul><li><a href="/recursos">Recursos</a></li><?php foreach ($links as [$href, $label]): ?><li><a href="<?= $href ?>"><?= $label ?></a></li><?php endforeach; ?></ul></nav>
    <?php $reach = array_filter([$digits ? '<a href="https://wa.me/55' . $digits . '" rel="noopener">WhatsApp ' . $e($contact['whatsapp']) . '</a>' : '', $contact['email'] ? '<a href="mailto:' . $e($contact['email']) . '">' . $e($contact['email']) . '</a>' : '', $contact['instagram'] ? '<a href="' . $e($contact['instagram']) . '" rel="noopener">Instagram</a>' : '', $e($contact['hours'])]); ?>
    <div><h2>Contato</h2><ul><?php foreach ($reach as $line): ?><li><?= $line ?></li><?php endforeach; ?><li><a href="/comecar">Deixar meu contato</a></li></ul></div>
    <div><h2>Lojistas</h2><ul><li><a href="/entrar">Fazer login</a></li><?php if ($settings->terms_url): ?><li><a href="<?= $e($settings->terms_url) ?>">Termos de uso</a></li><?php endif; ?><?php if ($settings->privacy_url): ?><li><a href="<?= $e($settings->privacy_url) ?>">Política de privacidade</a></li><?php endif; ?></ul></div>
    <p class="foot__end"><span><?= $site['portfolio']['items'] ? 'Fora do portfólio, as lojas mostradas aqui são exemplos' : 'As lojas mostradas aqui são exemplos' ?>, com marcas e produtos fictícios.</span><a href="<?= $e($cms['maker_url']) ?>" rel="noopener">Feito pela <img src="<?= $images . $e($cms['maker_logo']) ?>" alt="<?= $e($cms['maker']) ?>" width="74" height="9"></a></p>
</div></footer>
</body>
</html>
