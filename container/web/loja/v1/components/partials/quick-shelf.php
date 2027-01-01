<?php
use Source\Services\Shop\Picks;
use Source\Services\Shop\Site;

/** O que uma vitrine ganha em volta: o botão Comprar de cada cartão, posto por compra.js, e o botão do fim. $s é a seção e $html, a vitrine como cada layout a desenha. */
$to = ($s['button'] ?? '') !== '' ? Site::href($s['link'] ?? '') : null;
$buy = !empty($s['buy']) && Picks::sells();
if ($buy || $to) $this->insert('components/partials/quick-assets');
?>
<?php if ($buy): ?><i data-quick-shelf hidden></i><?php endif; ?><?= $html ?>
<?php if ($to): ?><p class="wrap shelf-more"><a class="button button--line" href="<?= $e($to) ?>"><?= $e($s['button']) ?></a></p><?php endif; ?>
