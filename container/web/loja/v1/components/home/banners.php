<?php
use Source\Services\Shop\Site;

// As artes que já trazem o texto entram inteiras, uma por fileira; as outras seguem na grade de chamadas.
$whole = array_filter($s['items'], static fn(array $item): bool => !empty($item['whole']));
$s['items'] = array_diff_key($s['items'], $whole);
?>
<?php foreach ($whole as $banner): [$width, $height] = Site::size($banner['image']) ?? [1920, 640]; $height = (int)round(1920 * $height / $width); $mobile = $banner['image_mobile'] ?? ''; ?><section class="art wrap" aria-label="<?= $e(str_replace(' / ', ' ', $banner['title'])) ?>"><a href="<?= $e(Site::href($banner['link']) ?? url('/loja')) ?>"><picture><?php if ($mobile): ?><source media="(max-width:900px)" srcset="<?= $e(Site::picture($mobile, 1080, 1350)) ?>" width="1080" height="1350"><?php endif; ?><img src="<?= $e(Site::picture($banner['image'], 1920, $height)) ?>" alt="<?= $e(str_replace(' / ', ' ', $banner['title'])) ?>" width="1920" height="<?= $height ?>" loading="lazy"></picture></a></section><?php endforeach; ?>
<?php if ($s['items']): ?><section class="banners" aria-label="Coleções"><?php foreach ($s['items'] as $banner): ?><div class="banner banner--<?= $e($banner['tone']) ?>"><img src="<?= $e(Site::picture($banner['image'], 1200, 650)) ?>" alt="" width="1200" height="650" loading="lazy"><div><h2 <?= empty($banner['script']) ? '' : 'class="script"' ?>><?= $lines($banner['title']) ?></h2><?php if ($banner['text']): ?><p class="script"><?= $e($banner['text']) ?></p><?php endif; ?><a class="button" href="<?= $e(Site::href($banner['link']) ?? url('/loja')) ?>"><?= $e($banner['button'] ?: 'Ver coleção') ?><svg><use href="#i-arrow"/></svg></a></div></div><?php endforeach; ?></section><?php endif; ?>
