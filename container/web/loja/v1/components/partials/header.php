<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
use Source\Services\Sites\Modules;

$shop = Modules::on('produtos');
// O menu grande fica numa barra própria, que o layout põe logo depois do cabeçalho.
$mega = $menus['style'] === 'mega';
?>
<?php if ($shop || Store::profile('texts.topbar')): ?><div class="topbar"><div class="wrap"><span><?= $e(Store::profile('texts.topbar')) ?></span><nav aria-label="Atendimento rápido"><?php if ($shop): ?><a href="<?= url('/rastrear') ?>">Acompanhe seu pedido</a><?php endif; ?><?php if (Modules::on('faq')): ?><a href="<?= url('/ajuda') ?>">Central de ajuda</a><?php endif; ?><?php if ($shop && $wholesaleMode !== 'off'): ?><a href="<?= url('/atacado') ?>">Atacado</a><?php endif; ?><?php if ($whatsapp): ?><a href="<?= $whatsapp ?>" rel="noopener" target="_blank">Fale conosco</a><?php endif; ?></nav></div></div><?php endif; ?>
<header class="site-header<?= $mega ? ' site-header--wide' : '' ?>"><div class="wrap">
    <button class="icon-button menu-button" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menu"><svg><use href="#i-menu"/></svg></button>
    <a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a>
    <?php if (!$mega): ?><nav class="menu" id="menu" aria-label="Categorias">
<?php $this->insert('components/partials/menu-links', ['items' => Site::links($menus['items'] ?? Site::automatic()), 'link' => $link, 'current' => $current, 'e' => $e]) ?>
    </nav><?php endif; ?>
    <?php if ($shop): ?><form class="search" action="<?= url('/loja') ?>" role="search"><input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $e(Store::profile('texts.search', 'Buscar')) ?>" aria-label="Buscar na loja"><button aria-label="Buscar"><svg><use href="#i-search"/></svg></button></form>
    <nav class="site-header__actions" aria-label="Sua conta e carrinho">
        <a class="icon-button" href="<?= url('/conta') ?>" aria-label="<?= $customer ? 'Conta de ' . $e($customer->first_name) : 'Entrar na conta' ?>"><svg><use href="#i-user"/></svg></a>
        <a class="icon-button" href="<?= url('/favoritos') ?>" aria-label="Favoritos"><svg><use href="#i-heart"/></svg><b data-favorite-count hidden></b></a>
        <a class="icon-button" href="<?= url('/carrinho') ?>" aria-label="Carrinho"><svg><use href="#i-cart"/></svg><b data-cart-count <?= $cartCount ? '' : 'hidden' ?>><?= $cartCount ?></b></a>
    </nav><?php endif; ?>
</div></header>
