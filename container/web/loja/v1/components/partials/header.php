<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
?>
<div class="topbar"><div class="wrap"><span><?= $e(Store::profile('texts.topbar')) ?></span><nav aria-label="Atendimento rápido"><a href="<?= url('/rastrear') ?>">Acompanhe seu pedido</a><a href="<?= url('/ajuda') ?>">Central de ajuda</a><?php if ($wholesaleMode !== 'off'): ?><a href="<?= url('/atacado') ?>">Atacado</a><?php endif; ?><?php if ($whatsapp): ?><a href="<?= $whatsapp ?>" rel="noopener" target="_blank">Fale conosco</a><?php endif; ?></nav></div></div>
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
