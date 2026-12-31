<?php
use Source\Services\Shop\Site;

$profile = $s['handle'] !== '' ? '<a href="' . $e($s['profile_url']) . '" target="_blank" rel="noopener">@' . $e($s['handle']) . '</a>' : '';
$named = $s['title'] === "@{$s['handle']}";
?>
<?php if ($s['title'] !== '' && ($s['items'] || $s['photos'])): ?><section class="community"><div class="wrap"><div class="community__text"><svg aria-hidden="true"><use href="#i-instagram"/></svg><p><strong><?= $named ? $profile : $e($s['title']) ?></strong><?= $e($s['text']) ?><?= !$named && $profile ? '<span class="community__profile">' . $profile . '</span>' : '' ?></p></div><div class="community__photos"><?php foreach ($s['items'] as $photo): $image = '<img src="' . $e(Site::picture($photo['image'], 400, 400)) . '" alt="" width="400" height="400" loading="lazy">'; $to = Site::href($photo['link']); ?><?php if (!$to): ?><span><?= $image ?></span><?php else: $external = !str_starts_with($photo['link'], '/'); ?><a href="<?= $e($to) ?>" <?= $external ? 'target="_blank" rel="noopener"' : '' ?> aria-label="<?= $e($photo['label']) ?>"><?= $image ?></a><?php endif; ?><?php endforeach; ?><?php foreach ($s['photos'] as $photo): ?><a href="<?= url("/produto/{$photo->slug}") ?>"><img src="<?= image($photo->image, 300, 300) ?>" alt="<?= $e($photo->name) ?>" width="300" height="300" loading="lazy"></a><?php endforeach; ?></div></div></section><?php endif; ?>
