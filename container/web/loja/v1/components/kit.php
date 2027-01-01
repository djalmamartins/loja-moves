<?php
use Source\Services\Shop\Layouts;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<?php if ($kit->whole): ?><?php $this->insert('components/partials/whole', ['kit' => $kit, 'chosen' => $chosen, 'swap' => $swap, 'value' => $value]) ?>
<?php else: ?><nav class="wrap trail" aria-label="Você está em"><a href="<?= url('/') ?>">Início</a><a href="<?= url('/kits') ?>">Kits</a></nav>
<div class="wrap page"><?php if ($kit->image): ?><img class="kit__cover" src="<?= image($kit->image, 1600, 700) ?>" alt="" width="1600" height="700" fetchpriority="high"><?php endif; ?>
    <?php if ($swap): ?><p class="notice">Troque a peça que quiser e confirme. As que você não mudar continuam no carrinho.</p><?php endif; ?>
    <?php if ($kit->slots): ?><?php $this->insert('components/partials/combo', ['kit' => $kit, 'chosen' => $chosen, 'swap' => $swap]) ?>
    <?php else: ?><?php $this->insert('components/partials/kit', ['kit' => $kit, 'heading' => 'h1', 'chosen' => $chosen, 'swap' => $swap]) ?>
    <?php if ($kit->description): ?><p class="kit__text"><?= nl2br($e($kit->description)) ?></p><?php endif; ?><?php endif; ?></div>
<?php endif; ?>
<?php if ($kit->slots || $kit->whole): $this->start('scripts'); ?><script src="<?= Layouts::asset($kit->whole ? 'js/modelo.js' : 'js/conjunto.js') ?>" defer></script><?php $this->stop(); endif; ?>
