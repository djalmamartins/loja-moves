<?php
use Source\Services\Shop\Site;
?>
<?php if ($s['items']): ?><section class="banners" aria-label="Coleções"><?php foreach ($s['items'] as $banner): ?><div class="banner banner--<?= $e($banner['tone']) ?>"><img src="<?= $e(Site::picture($banner['image'], 1200, 650)) ?>" alt="" width="1200" height="650" loading="lazy"><div><h2 <?= empty($banner['script']) ? '' : 'class="script"' ?>><?= $lines($banner['title']) ?></h2><?php if ($banner['text']): ?><p class="script"><?= $e($banner['text']) ?></p><?php endif; ?><a class="button" href="<?= $e(Site::href($banner['link']) ?? url('/loja')) ?>"><?= $e($banner['button'] ?: 'Ver coleção') ?><svg><use href="#i-arrow"/></svg></a></div></div><?php endforeach; ?></section><?php endif; ?>
