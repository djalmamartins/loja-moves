<?php $this->layout('layouts/loja'); $e = static fn($v): string => htmlspecialchars((string)$v); ?>
<nav class="wrap trail" aria-label="Você está em"><a href="<?= url('/') ?>">Início</a><a href="<?= url('/kits') ?>">Kits</a></nav>
<div class="wrap page"><?php if ($kit->image): ?><img class="kit__cover" src="<?= image($kit->image, 1600, 700) ?>" alt="" width="1600" height="700"><?php endif; ?>
    <?php $this->insert('components/partials/kit', ['kit' => $kit, 'heading' => 'h1']) ?>
    <?php if ($kit->description): ?><p class="kit__text"><?= nl2br($e($kit->description)) ?></p><?php endif; ?></div>
