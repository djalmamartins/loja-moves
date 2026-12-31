<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

// O menu grande entra logo depois do cabeçalho e ocupa o lugar do menu daqui.
$mega = $menus['style'] === 'mega';
?>
<?php if ($notice = Store::profile('texts.topbar')): ?><p class="moda-notice"><?= $e($notice) ?></p><?php endif; ?>
<header class="site-header"><div class="wrap">
    <button class="icon-button menu-button" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menu"><svg><use href="#i-menu"/></svg></button>
    <form class="search" action="<?= url('/loja') ?>" role="search"><button aria-label="Buscar"><svg><use href="#i-search"/></svg></button><input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $e(Store::profile('texts.search', 'Buscar')) ?>" aria-label="Buscar na loja"></form>
    <a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a>
    <nav class="site-header__actions" aria-label="Sua conta e carrinho">
        <a class="icon-button" href="<?= url('/conta') ?>" aria-label="<?= $customer ? 'Conta de ' . $e($customer->first_name) : 'Entrar na conta' ?>"><svg><use href="#i-user"/></svg></a>
        <a class="icon-button" href="<?= url('/favoritos') ?>" aria-label="Favoritos"><svg><use href="#i-heart"/></svg><b data-favorite-count hidden></b></a>
        <a class="icon-button" href="<?= url('/carrinho') ?>" aria-label="Carrinho"><svg><use href="#i-cart"/></svg><b data-cart-count <?= $cartCount ? '' : 'hidden' ?>><?= $cartCount ?></b></a>
    </nav>
    <?php if (!$mega): ?><nav class="menu" id="menu" aria-label="Categorias">
<?php $this->insert('components/partials/menu-links', ['items' => Site::links($menus['items'] ?? Site::automatic()), 'link' => $link, 'current' => $current, 'e' => $e]) ?>
    </nav><?php endif; ?>
</div></header>
