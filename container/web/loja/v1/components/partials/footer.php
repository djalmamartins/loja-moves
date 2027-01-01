<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
?>
<?php if (!$bare && $newsletter = Store::profile('texts.newsletter')): $picture = Store::profile('newsletter_image'); ?><section class="newsletter" <?= $picture ? 'style="background-image:url(' . $e(Site::picture($picture, 1920, 420)) . ')"' : '' ?>><div class="wrap">
    <div><h2 class="script"><?= $lines($newsletter) ?></h2><p><?= $e(Store::profile('texts.newsletter_text')) ?></p></div>
    <form method="post" action="<?= url('/novidades') ?>" data-ajax data-reset novalidate><?= csrf_input() ?><div><input type="email" name="email" placeholder="Seu melhor e-mail" aria-label="Seu e-mail" autocomplete="email" required aria-describedby="novidades-aviso"><button class="button button--accent">Cadastrar</button></div><p id="novidades-aviso">Ao cadastrar, você aceita receber e-mails da loja. <a href="<?= url('/p/privacidade') ?>">Privacidade</a></p><p class="form-error" data-form-error role="alert"></p></form>
</div></section><?php endif; ?>
<footer class="site-footer"><div class="wrap">
    <?php if (!$bare): ?><div class="site-footer__brand"><img src="<?= Site::asset(Store::profile('brand.logo_dark', Store::profile('brand.logo'))) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"><p><?= $e(Store::profile('brand.tagline')) ?></p><?php if ($hours !== ''): ?><p>Atendimento: <?= $e($hours) ?></p><?php endif; ?>
        <?php if ($social): ?><div class="social"><?php foreach ($social as $name => $address_): ?><a class="icon-button" href="<?= $e($address_) ?>" rel="noopener" target="_blank" aria-label="<?= \Source\Services\Shop\Networks::label($name) ?>"><svg><use href="#i-<?= $name ?>"/></svg></a><?php endforeach; ?></div><?php endif; ?></div>
    <?php foreach ($menus['footer'] as $column): ?><nav aria-label="<?= $e($column['title']) ?>"><h2><?= $e($column['title']) ?></h2><?php foreach (Site::links($column['items']) as $item) echo $link($item); ?></nav>
    <?php endforeach; ?>
    <?php $signature = Store::profile('texts.signature'); $art = Store::profile('signature_image'); if ($signature && $art && $signature === (Store::original()['texts']['signature'] ?? '')): $size = Site::size($art) ?? [640, 480]; ?><img class="site-footer__art" src="<?= Site::asset($art) ?>" alt="<?= $e(str_replace(' / ', ' ', $signature)) ?>" width="<?= $size[0] ?>" height="<?= $size[1] ?>" loading="lazy"><?php elseif ($signature): ?><p class="script site-footer__signature" aria-hidden="true"><?= $lines($signature) ?></p><?php endif; ?>
    <?php endif; ?>
    <div class="site-footer__legal"><?php if ($measures): ?><button class="link" type="button" data-consent-open>Escolher cookies</button><?php endif; ?><p>© <?= date('Y') ?> <?= $e(CONF_SITE_NAME) ?>. Todos os direitos reservados.<?= $company !== '' ? ' ' . $e(rtrim($company, '.')) . '.' : '' ?><?= $document ? ' ' . (strlen($document) > 11 ? 'CNPJ ' : 'CPF ') . $e($document) . '.' : '' ?><?= $address ? ' ' . $e($address) . '.' : '' ?></p><?php if (cms('credit') !== ''): ?><a href="<?= $e(cms('maker_url')) ?>" rel="noopener" target="_blank"><?= $e(cms('credit')) ?></a><?php endif; ?></div>
</div></footer>
