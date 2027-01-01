<?php
/** Bolinhas por tema, acima da fileira. Cada uma abre a tela cheia só com os vídeos dela, que ficam guardados fora da vista. */
use Source\Services\Shop\Reels;
use Source\Services\Shop\Site;

$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<div class="reels-themes"><?php foreach ($themes as $n => $theme): ?><button type="button" data-reel-open-theme="<?= $n ?>" aria-label="Ver os vídeos de <?= $e($theme['name']) ?>"><img src="<?= $e(Site::picture($theme['items'][0]['image'], 200, 200)) ?>" alt="" width="200" height="200" loading="lazy" decoding="async"><span><?= $e($theme['name']) ?></span></button><?php endforeach; ?></div>
<?php foreach ($themes as $n => $theme): ?><div data-reel-theme="<?= $n ?>" data-name="<?= $e($theme['name']) ?>" hidden><?php foreach ($theme['items'] as $video): $product = $video['product']; ?><div data-reel-item><?php $this->insert('components/partials/reel', ['video' => $video]) ?><?php if ($product): ?><a data-reel-product href="<?= url("/produto/{$product->slug}") ?>"><?php if ($product->image): ?><img src="<?= image($product->image, 160, 160) ?>" alt="" width="52" height="52" loading="lazy"><?php endif; ?><span><?= $e($product->name) ?><?php if (($price = Reels::price($product)) !== ''): ?><b><?= $price ?></b><?php endif; ?></span></a><?php endif; ?></div><?php endforeach; ?></div><?php endforeach; ?>
