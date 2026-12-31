<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
?>
<header class="site-header"><div class="wrap"><a class="site-logo" href="<?= url('/') ?>"><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"></a><a class="link" href="<?= url('/carrinho') ?>"><?= $bare === 'landing' ? 'Ver o carrinho' : 'Voltar ao carrinho' ?></a><p class="site-header__safe"><svg aria-hidden="true"><use href="#i-shield"/></svg>Compra segura</p></div></header>
