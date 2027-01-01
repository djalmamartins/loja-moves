<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

// O menu grande entra logo depois do cabeçalho e ocupa o lugar do menu daqui.
$mega = $menus['style'] === 'mega';
// Sobre a foto, o topo começa transparente e praia.js o transforma na barra ao rolar. Nas outras páginas já nasce barra.
$state = $mega ? '' : ($over ? ' is-over' : ' is-slim is-solid');
$logo = Store::profile('brand.logo');
$light = Store::profile('brand.logo_dark');
$notice = (string)Store::profile('texts.topbar');
// O aviso se repete até passar da largura de uma tela grande; o leitor de tela ouve uma vez só.
$copies = (int)ceil(4000 / (mb_strlen($notice) * 7 + 200));
?>
<?php if ($notice !== ''): ?><div class="praia-notice"><p class="visually-hidden"><?= $e($notice) ?></p><div class="praia-notice__track" aria-hidden="true"><?= str_repeat('<span>' . str_repeat('<b>' . $e($notice) . '</b>', $copies) . '</span>', 2) ?></div></div><?php endif; ?>
<header class="site-header<?= $state ?>"><div class="praia-bar"><div class="wrap">
    <button class="icon-button menu-button" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menu"><svg><use href="#i-menu"/></svg></button>
    <a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset($logo) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"><img class="site-logo__light<?= $light ? '' : ' is-forced' ?>" src="<?= Site::asset($light ?: $logo) ?>" alt="" aria-hidden="true"></a>
    <nav class="site-header__actions" aria-label="Busca, conta e carrinho">
        <a class="icon-button" href="<?= url('/loja') ?>" data-search aria-label="Buscar na loja"><svg><use href="#i-search"/></svg></a>
        <a class="icon-button" href="<?= url('/favoritos') ?>" aria-label="Favoritos"><svg><use href="#i-heart"/></svg><b data-favorite-count hidden></b></a>
        <a class="icon-button" href="<?= url('/conta') ?>" aria-label="<?= $customer ? 'Conta de ' . $e($customer->first_name) : 'Entrar na conta' ?>"><svg><use href="#i-user"/></svg></a>
        <a class="icon-button" href="<?= url('/carrinho') ?>" aria-label="Carrinho"><svg><use href="#i-bag"/></svg><b data-cart-count><?= $cartCount ?></b></a>
    </nav>
    <?php if (!$mega): ?><nav class="menu" id="menu" aria-label="Categorias">
<?php $this->insert('components/partials/menu-links', ['items' => Site::links($menus['items'] ?? Site::automatic()), 'link' => $link, 'current' => $current, 'e' => $e]) ?>
        <a class="praia-menu__more" href="<?= url('/favoritos') ?>">Favoritos</a>
    </nav><?php endif; ?>
    <form class="search" id="busca" action="<?= url('/loja') ?>" role="search" hidden><input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $e(Store::profile('texts.search', 'Buscar')) ?>" aria-label="Buscar na loja"><button aria-label="Buscar"><svg><use href="#i-search"/></svg></button></form>
</div></div></header>
