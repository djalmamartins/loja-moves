<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

// O menu grande entra logo depois do cabeçalho; com ele, o aviso sobe para o topo da página.
$mega = $menus['style'] === 'mega';
$notice = Store::profile('texts.topbar') ? '<p class="shop-notice">' . $e(Store::profile('texts.topbar')) . '</p>' : '';
$menu = function () use ($menus, $link, $current, $e): void { ?><nav class="menu" id="menu" aria-label="Categorias"><?php $this->insert('components/partials/menu-links', ['items' => Site::links($menus['items'] ?? Site::automatic()), 'link' => $link, 'current' => $current, 'e' => $e]) ?></nav><?php };
?>
<?= $notice ?>
<header class="site-header"><div class="wrap">
    <button class="icon-button menu-button" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menu"><svg><use href="#i-menu"/></svg></button>
    <a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a>
    <?php if (!$mega) $menu(); ?>
    <form class="search" action="<?= url('/loja') ?>" role="search"><input type="search" name="q" required value="<?= $e($search) ?>" placeholder="<?= $e(Store::profile('texts.search', 'Buscar')) ?>" aria-label="Buscar na loja"><button aria-label="Buscar"><svg><use href="#i-search"/></svg></button></form>
    <nav class="site-header__actions" aria-label="Sua conta e contato">
        <a class="icon-button" href="<?= url('/conta') ?>" aria-label="<?= $customer ? 'Conta de ' . $e($customer->first_name) : 'Entrar na conta' ?>"><svg><use href="#i-user"/></svg></a>
        <?php if (Layouts::sale() === 'buy'): ?><a class="icon-button" href="<?= url('/carrinho') ?>" aria-label="Carrinho"><svg><use href="#i-cart"/></svg><b data-cart-count <?= $cartCount ? '' : 'hidden' ?>><?= $cartCount ?></b></a><?php endif; ?>
        <a class="button serv-ask" href="<?= $e(Site::contact('Olá! Quero um orçamento.')) ?>"<?= $whatsapp ? ' rel="noopener" target="_blank"' : '' ?>>Pedir orçamento</a>
    </nav>
</div></header>
