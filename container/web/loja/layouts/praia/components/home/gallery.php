<?php
use Source\Services\Shop\Site;

// Sem título escrito, vale o arroba da loja. As fotos só entram quando alguém escolheu ou conectou a conta.
$title = $s['title'] !== '' ? $s['title'] : ($s['handle'] !== '' ? "@{$s['handle']}" : '');
$to = $s['profile_url'];
?>
<?php if ($title !== ''): ?><section class="praia-follow"><p><?php if ($to): ?><a href="<?= $e($to) ?>" rel="noopener" target="_blank"><?php endif; ?><?php if ($s['text'] !== ''): ?><strong><?= $e($title) ?></strong> <?= $e($s['text']) ?><?php else: ?>Siga <strong><?= $e($title) ?></strong> no Instagram<?php endif; ?><?php if ($to): ?></a><?php endif; ?></p>
<?php if ($s['items']): ?><div class="wrap"><?php foreach ($s['items'] as $photo): $image = '<img src="' . $e(Site::picture($photo['image'], 400, 400)) . '" alt="" width="400" height="400" loading="lazy">'; $link = Site::href($photo['link']); ?><?php if ($link): ?><a href="<?= $e($link) ?>" aria-label="<?= $e($photo['label']) ?>"<?= str_starts_with($photo['link'], '/') ? '' : ' target="_blank" rel="noopener"' ?>><?= $image ?></a><?php else: ?><span><?= $image ?></span><?php endif; ?><?php endforeach; ?></div><?php endif; ?></section><?php endif; ?>
