<?php
use Source\Services\Shop\Banners;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

$theme = Store::profile('brand.theme');
$asset = static fn(string $path): string => theme("/assets/{$path}") . '?v=' . filemtime(__DIR__ . "/../assets/{$path}");
$e = static fn($value): string => htmlspecialchars((string)$value);
$address = trim(CONF_SITE_ADDR_STREET . (CONF_SITE_ADDR_NUMBER ? ', ' . CONF_SITE_ADDR_NUMBER : '') . (CONF_SITE_ADDR_CITY ? ' - ' . CONF_SITE_ADDR_CITY . '/' . CONF_SITE_ADDR_STATE : ''));
$document = preg_replace('/\D/', '', (string)Store::setting('store.document'));
$whatsapp = CONF_SITE_WHATSAPP ? 'https://wa.me/55' . preg_replace('/\D/', '', CONF_SITE_WHATSAPP) : '';
// O painel aceita o endereço completo ou só o nome do perfil.
$profileUrl = static fn(string $site, string $value): string => $value === '' ? '' : $site . rawurlencode(ltrim(basename(rtrim($value, '/')), '@'));
$social = array_filter([
    'instagram' => $profileUrl('https://www.instagram.com/', CONF_SOCIAL_INSTAGRAM_PAGE), 'facebook' => $profileUrl('https://www.facebook.com/', CONF_SOCIAL_FACEBOOK_PAGE),
    'youtube' => $profileUrl('https://www.youtube.com/@', CONF_SOCIAL_YOUTUBE_PAGE), 'whatsapp' => $whatsapp,
]);
$symbol = Site::asset(Store::profile('brand.symbol'));
$menus = Site::menus();
$link = static fn(array $item, string $current = ''): string => '<a href="' . $e($item['link']) . '"' . ($item['external'] ? ' rel="noopener" target="_blank"' : '') . ($current !== '' && $item['path'] === $current ? ' aria-current="page"' : '') . '>' . $e($item['label']) . '</a>';
$current = substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(rtrim((string)parse_url(url(), PHP_URL_PATH), '/')));
$lines = static fn(string $text): string => implode('<br>', array_map($e, explode(' / ', $text)));
$measures = $tracking['ga4'] !== '' || $tracking['pixel'] !== '';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= $head ?>
    <?php if ($tracking['secret']): ?><meta name="referrer" content="no-referrer"><?php endif; ?>
    <meta name="theme-color" content="<?= $e($theme['primary']) ?>">
    <link rel="icon" href="<?= $symbol ?>">
    <?php foreach (array_unique(Store::profile('brand.fonts', ['archivo.woff2'])) as $font): ?><link rel="preload" as="font" type="font/woff2" crossorigin href="<?= theme("/assets/fonts/{$font}") ?>"><?php endforeach; ?>
    <style>:root{<?php foreach ($theme as $name => $value) echo "--{$name}:{$value};"; ?>}</style>
    <link rel="stylesheet" href="<?= $asset('css/loja.css') ?>">
</head>
<body data-base="<?= url() ?>"<?= !empty($bare) ? ' class="is-bare"' : '' ?>>
<?php $this->insert('components/partials/icons') ?>
<a class="skip" href="#conteudo">Ir para o conteúdo</a>
<?php if (!empty($bare)): ?><header class="site-header"><div class="wrap"><a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a><a class="link" href="<?= url('/carrinho') ?>">Voltar ao carrinho</a><p class="site-header__safe"><svg aria-hidden="true"><use href="#i-shield"/></svg>Compra segura</p></div></header>
<?php else: if ($strip = Banners::shown('strip')[0] ?? null) $this->insert('components/partials/banner', ['banner' => $strip]); ?><div class="topbar"><div class="wrap"><span><?= $e(Store::profile('texts.topbar')) ?></span><nav aria-label="Atendimento rápido"><a href="<?= url('/rastrear') ?>">Acompanhe seu pedido</a><a href="<?= url('/ajuda') ?>">Central de ajuda</a><?php if ($wholesaleMode !== 'off'): ?><a href="<?= url('/atacado') ?>">Atacado</a><?php endif; ?><?php if ($whatsapp): ?><a href="<?= $whatsapp ?>" rel="noopener" target="_blank">Fale conosco</a><?php endif; ?></nav></div></div>
<header class="site-header"><div class="wrap">
    <button class="icon-button menu-button" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menu"><svg><use href="#i-menu"/></svg></button>
    <a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a>
    <nav class="menu" id="menu" aria-label="Categorias">
        <?php foreach (Site::links($menus['items'] ?? Site::automatic()) as $n => $item):
            if (!$item['children']) { echo $link($item, $current); continue; }
            $here = $current !== '' && in_array($current, [$item['path'], ...array_column($item['children'], 'path')], true); ?>
        <div class="menu__item<?= $here ? ' is-current' : '' ?>"><?php if ($item['link'] !== ''): ?><?= $link($item, $current) ?><button type="button" aria-expanded="false" aria-controls="submenu-<?= $n ?>" aria-label="Abrir <?= $e($item['label']) ?>"><svg aria-hidden="true"><use href="#i-down"/></svg></button><?php else: ?><button class="menu__label" type="button" aria-expanded="false" aria-controls="submenu-<?= $n ?>"><?= $e($item['label']) ?><svg aria-hidden="true"><use href="#i-down"/></svg></button><?php endif; ?><div class="menu__sub" id="submenu-<?= $n ?>"><?php foreach ($item['children'] as $child) echo $link($child, $current); ?></div></div>
        <?php endforeach; ?>
    </nav>
    <form class="search" action="<?= url('/loja') ?>" role="search"><input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $e(Store::profile('texts.search', 'Buscar')) ?>" aria-label="Buscar na loja"><button aria-label="Buscar"><svg><use href="#i-search"/></svg></button></form>
    <nav class="site-header__actions" aria-label="Sua conta e carrinho">
        <a class="icon-button" href="<?= url('/conta') ?>" aria-label="<?= $customer ? 'Conta de ' . $e($customer->first_name) : 'Entrar na conta' ?>"><svg><use href="#i-user"/></svg></a>
        <a class="icon-button" href="<?= url('/favoritos') ?>" aria-label="Favoritos"><svg><use href="#i-heart"/></svg><b data-favorite-count hidden></b></a>
        <a class="icon-button" href="<?= url('/carrinho') ?>" aria-label="Carrinho"><svg><use href="#i-cart"/></svg><b data-cart-count <?= $cartCount ? '' : 'hidden' ?>><?= $cartCount ?></b></a>
    </nav>
</div></header>
<?php endif; ?>
<main id="conteudo" tabindex="-1"><?= $this->section('content') ?></main>
<?php if (empty($bare) && $newsletter = Store::profile('texts.newsletter')): $picture = Store::profile('newsletter_image'); ?><section class="newsletter" <?= $picture ? 'style="background-image:url(' . $e(Site::picture($picture, 1920, 420)) . ')"' : '' ?>><div class="wrap">
    <div><h2 class="script"><?= $lines($newsletter) ?></h2><p><?= $e(Store::profile('texts.newsletter_text')) ?></p></div>
    <form method="post" action="<?= url('/novidades') ?>" data-ajax data-reset novalidate><?= csrf_input() ?><div><input type="email" name="email" placeholder="Seu melhor e-mail" aria-label="Seu e-mail" autocomplete="email" required aria-describedby="novidades-aviso"><button class="button button--accent">Cadastrar</button></div><p id="novidades-aviso">Ao cadastrar, você aceita receber e-mails da loja. <a href="<?= url('/p/privacidade') ?>">Privacidade</a></p><p class="form-error" data-form-error role="alert"></p></form>
</div></section><?php endif; ?>
<footer class="site-footer"><div class="wrap">
    <?php if (empty($bare)): ?><div class="site-footer__brand"><img src="<?= Site::asset(Store::profile('brand.logo_dark', Store::profile('brand.logo'))) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"><p><?= $e(Store::profile('brand.tagline')) ?></p>
        <?php if ($social): ?><div class="social"><?php foreach ($social as $name => $address_): ?><a class="icon-button" href="<?= $e($address_) ?>" rel="noopener" target="_blank" aria-label="<?= ucfirst($name) ?>"><svg><use href="#i-<?= $name ?>"/></svg></a><?php endforeach; ?></div><?php endif; ?></div>
    <?php foreach ($menus['footer'] as $column): ?><nav aria-label="<?= $e($column['title']) ?>"><h2><?= $e($column['title']) ?></h2><?php foreach (Site::links($column['items']) as $item) echo $link($item); ?></nav>
    <?php endforeach; ?>
    <?php if ($signature = Store::profile('texts.signature')): ?><p class="script site-footer__signature" aria-hidden="true"><?= $lines($signature) ?></p><?php endif; ?>
    <?php endif; ?>
    <div class="site-footer__legal"><?php if ($measures): ?><button class="link" type="button" data-consent-open>Escolher cookies</button><?php endif; ?><p>© <?= date('Y') ?> <?= $e(CONF_SITE_NAME) ?>. Todos os direitos reservados.<?= $document ? ' ' . (strlen($document) > 11 ? 'CNPJ ' : 'CPF ') . $e($document) . '.' : '' ?><?= $address ? ' ' . $e($address) . '.' : '' ?></p><?php if (cms('credit') !== ''): ?><a href="<?= $e(cms('maker_url')) ?>" rel="noopener" target="_blank"><?= $e(cms('credit')) ?></a><?php endif; ?></div>
</div></footer>
<div class="toast" role="status" aria-live="polite" hidden></div>
<?php if ($measures): ?><section class="consent" aria-label="Aviso de cookies" hidden><p>Usamos cookies para medir visitas e anúncios, só se você aceitar. A loja funciona igual nos dois casos. <a href="<?= url('/p/privacidade') ?>">Saiba mais</a></p><div><button class="button button--line" type="button" data-consent="nao">Recusar</button><button class="button" type="button" data-consent="sim">Aceitar</button></div></section>
<script type="application/json" id="medicao"><?= json_encode($tracking + ['events' => array_values($events)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script src="<?= $asset('js/medicao.js') ?>" defer></script><?php endif; ?>
<script src="<?= $asset('js/loja.js') ?>" defer></script>
<?= $this->section('scripts') ?>
</body>
</html>
