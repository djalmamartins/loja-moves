<?php
/** O cartão do vale: o mesmo na compra, no presente aberto e no pedido. Recebe $amount, $to, $from, $message e, no presente, $code e $note. */
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<article class="gift-card"><header><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"><span>Vale-presente</span></header>
    <p class="gift-card__value" data-show="value"><?= $e($amount) ?></p>
    <dl><dt>Para</dt><dd data-show="to"><?= $e($to) ?></dd><dt>De</dt><dd data-show="from"><?= $e($from) ?></dd></dl>
    <p class="gift-card__message" data-show="message" <?= (string)$message === '' ? 'hidden' : '' ?>><?= $e($message) ?></p>
    <?php if (isset($code)): ?><p class="gift-card__code"><small>Código</small><strong><?= $e($code) ?></strong></p><?php endif; ?>
    <?php if (isset($note)): ?><p class="gift-card__note"><?= $e($note) ?></p><?php endif; ?></article>
