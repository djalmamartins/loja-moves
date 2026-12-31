<?php /** Conta, favoritos e carrinho, com os nomes para as estruturas que os mostram. */ ?>
<nav class="site-header__actions" aria-label="Sua conta e carrinho">
        <a class="icon-button" href="<?= url('/conta') ?>"><svg aria-hidden="true"><use href="#i-user"/></svg><span><?= $customer ? $e($customer->first_name) : 'Entrar' ?></span></a>
        <a class="icon-button" href="<?= url('/favoritos') ?>"><svg aria-hidden="true"><use href="#i-heart"/></svg><b data-favorite-count hidden></b><span>Favoritos</span></a>
        <a class="icon-button site-header__cart" href="<?= url('/carrinho') ?>"><svg aria-hidden="true"><use href="#i-cart"/></svg><b data-cart-count <?= $cartCount ? '' : 'hidden' ?>><?= $cartCount ?></b><span>Carrinho</span></a>
    </nav>
