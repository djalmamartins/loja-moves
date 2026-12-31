<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

$logo = Site::asset(Store::profile('brand.logo_dark', Store::profile('brand.logo')));
// O menu grande entra logo depois do cabeçalho; com ele, o aviso sobe para o topo da página.
$mega = $menus['style'] === 'mega';
$notice = Store::profile('texts.topbar') ? '<p class="tech-notice">' . $e(Store::profile('texts.topbar')) . '</p>' : '';
?>
<?php if ($mega) echo $notice; ?>
<header class="site-header"><div class="tech-top"><div class="wrap">
    <button class="icon-button menu-button" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menu"><svg><use href="#i-menu"/></svg></button>
    <a class="site-logo" href="<?= url('/') ?>"><img src="<?= $logo ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a>
    <form class="search" action="<?= url('/loja') ?>" role="search"><input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $e(Store::profile('texts.search', 'Buscar')) ?>" aria-label="Buscar na loja"><button aria-label="Buscar"><svg><use href="#i-search"/></svg></button></form>
    <nav class="site-header__actions" aria-label="Sua conta e carrinho">
        <a class="icon-button" href="<?= url('/conta') ?>"><svg aria-hidden="true"><use href="#i-user"/></svg><span><?= $customer ? $e($customer->first_name) : 'Entrar' ?></span></a>
        <a class="icon-button" href="<?= url('/favoritos') ?>"><svg aria-hidden="true"><use href="#i-heart"/></svg><b data-favorite-count hidden></b><span>Favoritos</span></a>
        <a class="icon-button" href="<?= url('/carrinho') ?>"><svg aria-hidden="true"><use href="#i-cart"/></svg><b data-cart-count <?= $cartCount ? '' : 'hidden' ?>><?= $cartCount ?></b><span>Carrinho</span></a>
    </nav></div></div>
    <?php if (!$mega): ?><div class="tech-nav"><div class="wrap">
    <nav class="menu" id="menu" aria-label="Categorias">
<?php $this->insert('components/partials/menu-links', ['items' => Site::links($menus['items'] ?? Site::automatic()), 'link' => $link, 'current' => $current, 'e' => $e]) ?>
        <div class="tech-nav__help"><a href="<?= url('/rastrear') ?>">Acompanhe seu pedido</a><?php if ($wholesaleMode !== 'off'): ?><a href="<?= url('/atacado') ?>">Atacado</a><?php endif; ?><a href="<?= $whatsapp ?: url('/ajuda') ?>" <?= $whatsapp ? 'rel="noopener" target="_blank"' : '' ?>><?= $whatsapp ? 'Fale conosco' : 'Ajuda' ?></a></div>
    </nav></div></div><?php endif; ?>
</header>
<?php if (!$mega) echo $notice; ?>
