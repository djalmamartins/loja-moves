<?php
use Source\Services\Shop\Ai\Attendant;
use Source\Services\Shop\Banners;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Networks;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
use Source\Services\Shop\Tracking;
use Source\Services\Shop\Wheels;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

$theme = Store::profile('brand.theme');
$asset = static fn(string $path): string => Layouts::asset($path);
$e = static fn($value): string => htmlspecialchars((string)$value);
$address = trim(CONF_SITE_ADDR_STREET . (CONF_SITE_ADDR_NUMBER ? ', ' . CONF_SITE_ADDR_NUMBER : '') . (CONF_SITE_ADDR_CITY ? ' - ' . CONF_SITE_ADDR_CITY . '/' . CONF_SITE_ADDR_STATE : ''));
// CNPJ, razão social, horário e redes são da loja. Outro site não pode mostrar os dados dela.
$main = (bool)Sites::context()->is_main;
$shop = Modules::on('produtos');
$document = $main ? format_document(Store::setting('store.document')) : '';
['store_legal_name' => $company, 'store_hours' => $hours] = $main ? Site::company() : ['store_legal_name' => '', 'store_hours' => ''];
$social = $main ? Networks::links() : array_filter(['whatsapp' => CONF_SITE_WHATSAPP ? 'https://wa.me/55' . preg_replace('/\D/', '', CONF_SITE_WHATSAPP) : '']);
$whatsapp = $social['whatsapp'] ?? '';
$symbol = Site::asset(Store::profile('brand.symbol'));
$menus = Site::menus();
$link = static fn(array $item, string $current = ''): string => '<a href="' . $e($item['link']) . '"' . ($item['external'] ? ' rel="noopener" target="_blank"' : '') . ($current !== '' && $item['path'] === $current ? ' aria-current="page"' : '') . '>' . $e($item['label']) . '</a>';
$current = substr((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(rtrim((string)parse_url(url(), PHP_URL_PATH), '/')));
$lines = static fn(string $text): string => implode('<br>', array_map($e, explode(' / ', $text)));
$measures = Tracking::active($tracking);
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
<?php foreach (Tracking::verifications() as $name => $code): ?>    <meta name="<?= $name ?>" content="<?= $e($code) ?>">
<?php endforeach; ?>    <meta name="theme-color" content="<?= $e($theme['primary']) ?>">
    <link rel="icon" href="<?= $symbol ?>">
    <?php foreach (array_unique(Store::profile('brand.fonts', ['archivo.woff2'])) as $font): ?><link rel="preload" as="font" type="font/woff2" crossorigin href="<?= strtok($asset("fonts/{$font}"), '?') ?>"><?php endforeach; ?>
    <style>:root{<?php foreach ($theme as $name => $value) echo "--{$name}:{$value};"; ?>}<?= Layouts::faces() ?></style>
    <link rel="stylesheet" href="<?= $asset('css/loja.css') ?>">
<?php foreach (Layouts::stylesheets() as $stylesheet): ?>    <link rel="stylesheet" href="<?= $stylesheet ?>">
<?php endforeach; ?>    <script><?= file_get_contents(moves_container_path('web', CONF_VIEW_THEMES) . '/assets/js/fotos.js') ?></script>
</head>
<body data-base="<?= url() ?>"<?= Layouts::sale() === 'cart' ? '' : ' data-sale="' . Layouts::sale() . '"' ?><?= $bare ? ' class="is-bare"' : '' ?>>
<?php $this->insert('components/partials/icons') ?>
<a class="skip" href="#conteudo">Ir para o conteúdo</a>
<?php if (!$bare && ($strip = Banners::shown('strip')[0] ?? null)) $this->insert('components/partials/banner', ['banner' => $strip]) ?>
<?php $this->insert($bare ? 'components/partials/header-bare' : 'components/partials/header', $shared) ?>
<?php if (!$bare && $menus['style'] === 'mega') $this->insert('components/partials/mega', $shared) ?>
<?php if (!$bare): ?><script><?= file_get_contents(moves_container_path('web', CONF_VIEW_THEMES) . '/assets/js/menu.js') ?></script>
<?php endif; ?>
<main id="conteudo" tabindex="-1"><?= $this->section('content') ?></main>
<?php $this->insert('components/partials/footer', $shared) ?>
<div class="toast" role="status" aria-live="polite" hidden></div>
<?php if ($measures) $this->insert('components/partials/consent', ['e' => $e, 'tracking' => $tracking, 'events' => $events]) ?>
<?php if ($measures): ?><script src="<?= $asset('js/medicao.js') ?>" defer></script><?php endif; ?>
<script src="<?= $asset('js/loja.js') ?>" defer></script>
<?php if ($shop && !$bare && !$tracking['private'] && ($wheel = Wheels::popup($tracking['path']))) $this->insert('components/wheel/popup', ['wheel' => $wheel, 'e' => $e]) ?>
<?php if ($shop && !$bare && !Layouts::previewing() && Attendant::visible()) $this->insert('components/partials/attendant', ['e' => $e]) ?>
<?= $this->section('scripts') ?>
</body>
</html>
