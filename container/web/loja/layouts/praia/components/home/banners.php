<?php
use Source\Services\Shop\Site;
?>
<?php if ($s['items']): ?><section class="wrap section praia-banners" aria-label="Coleções"><?php foreach ($s['items'] as $banner): $label = (string)($banner['label'] ?? ''); ?><div class="praia-banner praia-banner--<?= $e($banner['tone']) ?>"><img src="<?= $e(Site::picture($banner['image'], 1890, 693)) ?>" alt="" loading="lazy"><div><?php if ($label !== ''): ?><small><?= $e($label) ?></small><?php endif; ?><h2 class="script"><?= $lines($banner['title']) ?></h2><?php if ($banner['text']): ?><p><?= $e($banner['text']) ?></p><?php endif; ?><a class="button" href="<?= $e(Site::href($banner['link']) ?? url('/loja')) ?>"><?= $e($banner['button'] ?: 'Ver coleção') ?></a></div></div><?php endforeach; ?></section><?php endif; ?>
