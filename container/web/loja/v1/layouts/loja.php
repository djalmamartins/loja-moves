<?php
use Source\Services\Shop\Banners;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

$theme = Store::profile('brand.theme');
$asset = static fn(string $path): string => Layouts::asset($path);
$e = static fn($value): string => htmlspecialchars((string)$value);
$address = trim(CONF_SITE_ADDR_STREET . (CONF_SITE_ADDR_NUMBER ? ', ' . CONF_SITE_ADDR_NUMBER : '') . (CONF_SITE_ADDR_CITY ? ' - ' . CONF_SITE_ADDR_CITY . '/' . CONF_SITE_ADDR_STATE : ''));
$document = preg_replace('/\D/', '', (string)Store::setting('store.document'));
['store_legal_name' => $company, 'store_hours' => $hours] = Site::company();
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
$bare = !empty($bare) ? $bare : false;
$front = !empty($front);
// O que o topo e o rodapé precisam, venham do padrão ou de um layout. $bare é a página só com o logo: o checkout ou, com o valor 'landing', uma landing page sem menu.
// A página abre com o banner de ponta a ponta: um layout pode pôr o cabeçalho sobre ele.
$over = (bool)preg_match('~\A\s*(?:<\w+ data-section[^>]*>\s*)?<section class="[^"]*\bhero\b~', (string)$this->section('content'));
$shared = compact('e', 'lines', 'link', 'menus', 'current', 'whatsapp', 'social', 'address', 'document', 'company', 'hours', 'measures', 'bare', 'front', 'over');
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
    <?php foreach (array_unique(Store::profile('brand.fonts', ['archivo.woff2'])) as $font): ?><link rel="preload" as="font" type="font/woff2" crossorigin href="<?= strtok($asset("fonts/{$font}"), '?') ?>"><?php endforeach; ?>
    <style>:root{<?php foreach ($theme as $name => $value) echo "--{$name}:{$value};"; ?>}<?= Layouts::faces() ?></style>
    <link rel="stylesheet" href="<?= $asset('css/loja.css') ?>">
<?php foreach (Layouts::stylesheets() as $stylesheet): ?>    <link rel="stylesheet" href="<?= $stylesheet ?>">
<?php endforeach; ?></head>
<body data-base="<?= url() ?>"<?= Layouts::sale() === 'cart' ? '' : ' data-sale="' . Layouts::sale() . '"' ?><?= $bare ? ' class="is-bare"' : '' ?>>
<?php $this->insert('components/partials/icons') ?>
<a class="skip" href="#conteudo">Ir para o conteúdo</a>
<?php if (!$bare && ($strip = Banners::shown('strip')[0] ?? null)) $this->insert('components/partials/banner', ['banner' => $strip]) ?>
<?php $this->insert($bare ? 'components/partials/header-bare' : 'components/partials/header', $shared) ?>
<?php if (!$bare && $menus['style'] === 'mega') $this->insert('components/partials/mega', $shared) ?>
<main id="conteudo" tabindex="-1"><?= $this->section('content') ?></main>
<?php $this->insert('components/partials/footer', $shared) ?>
<div class="toast" role="status" aria-live="polite" hidden></div>
<?php if ($measures): ?><section class="consent" aria-label="Aviso de cookies" hidden><p>Usamos cookies para medir visitas e anúncios, só se você aceitar. A loja funciona igual nos dois casos. <a href="<?= url('/p/privacidade') ?>">Saiba mais</a></p><div><button class="button button--line" type="button" data-consent="nao">Recusar</button><button class="button" type="button" data-consent="sim">Aceitar</button></div></section>
<script type="application/json" id="medicao"><?= json_encode($tracking + ['events' => array_values($events)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script src="<?= $asset('js/medicao.js') ?>" defer></script><?php endif; ?>
<script src="<?= $asset('js/loja.js') ?>" defer></script>
<?= $this->section('scripts') ?>
</body>
</html>
