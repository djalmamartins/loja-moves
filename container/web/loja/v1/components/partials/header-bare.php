<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
?>
<header class="site-header"><div class="wrap"><a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a><a class="link" href="<?= url($bare === 'sale' ? '/' : '/carrinho') ?>"><?= ['landing' => 'Ver o carrinho', 'sale' => 'Conhecer a loja'][$bare] ?? 'Voltar ao carrinho' ?></a><p class="site-header__safe"><svg aria-hidden="true"><use href="#i-shield"/></svg>Compra segura</p></div></header>
