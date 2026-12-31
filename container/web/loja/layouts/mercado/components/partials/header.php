<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

// O menu grande entra logo depois do cabeçalho; com ele, o aviso sobe para o topo da página.
$mega = $menus['style'] === 'mega';
$notice = Store::profile('texts.topbar') ? '<p class="shop-notice">' . $e(Store::profile('texts.topbar')) . '</p>' : '';
// A faixa do topo tem a cor principal: o logo claro ou o escuro entra conforme o que se lê nela.
$logo = Store::profile(Site::ink(Store::profile('brand.theme.primary')) === '#ffffff' ? 'brand.logo_dark' : 'brand.logo', Store::profile('brand.logo'));
$menu = function () use ($menus, $link, $current, $e): void { ?><nav class="menu" id="menu" aria-label="Categorias"><?php $this->insert('components/partials/menu-links', ['items' => Site::links($menus['items'] ?? Site::automatic()), 'link' => $link, 'current' => $current, 'e' => $e]) ?></nav><?php };
?>
<?php if ($mega) echo $notice; ?>
<header class="site-header"><div class="shop-top"><div class="wrap">
    <button class="icon-button menu-button" type="button" aria-expanded="false" aria-controls="menu" aria-label="Abrir menu"><svg><use href="#i-menu"/></svg></button>
    <a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset($logo) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a>
    <form class="search" action="<?= url('/loja') ?>" role="search"><input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $e(Store::profile('texts.search', 'Buscar')) ?>" aria-label="Buscar na loja"><button aria-label="Buscar"><svg><use href="#i-search"/></svg></button></form>
    <?php $this->insert('components/partials/actions', ['e' => $e]) ?>
</div></div>
    <?php if (!$mega): ?><div class="shop-nav"><div class="wrap"><?php $menu() ?></div></div><?php endif; ?>
</header>
<?php if (!$mega) echo $notice; ?>
