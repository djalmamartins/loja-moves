<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Site;
use Source\Services\Shop\Wholesale;

// Em pé, com arquivos da própria loja: tocam sem som ao aparecer e abrem em tela cheia.
if ($s['shape'] === 'tall' && array_filter(array_column($s['items'], 'clip'))) {
    $this->insert('components/partials/reels', ['s' => $s]);
    return;
}
[$width, $height] = $s['shape'] === 'tall' ? [540, 960] : [1120, 630];
?>
<?php if ($s['items']): ?><section class="wrap section"><?php if ($s['title'] !== ''): ?><header class="section__head"><h2><?= $e($s['title']) ?></h2></header><?php endif; ?><div class="videos videos--<?= $s['shape'] ?><?= count($s['items']) === 1 ? ' videos--one' : '' ?>"><?php foreach ($s['items'] as $video): $product = $video['product']; ?>
    <article class="video"><div class="video__frame"><button type="button" data-player="<?= $e($video['player']) ?>" data-title="<?= $e($video['title'] ?: 'Vídeo da loja') ?>" aria-label="Ver o vídeo<?= $video['title'] !== '' ? ': ' . $e($video['title']) : '' ?>"><img src="<?= $e(Site::picture($video['image'], $width, $height)) ?>" alt="" width="<?= $width ?>" height="<?= $height ?>" loading="lazy"><i><svg aria-hidden="true"><use href="#i-play"/></svg></i></button></div>
        <?php if ($product): ?><a class="video__product" href="<?= url("/produto/{$product->slug}") ?>"><?php if ($product->image): ?><img src="<?= image($product->image, 160, 160) ?>" alt="" width="64" height="64" loading="lazy"><?php endif; ?><span><strong><?= $e($product->name) ?></strong><?php if (!$product->available): ?><small>Esgotado</small><?php elseif (!Wholesale::hidden() && Layouts::sale() !== 'quote'): ?><small><?= $product->price_max > $product->price_min ? 'a partir de ' : '' ?><?= Money::format(Money::cents($product->price_min)) ?></small><?php endif; ?></span><svg aria-hidden="true"><use href="#i-arrow"/></svg></a><?php elseif ($video['title'] !== ''): ?><p class="video__title"><?= $e($video['title']) ?></p><?php endif; ?></article>
<?php endforeach; ?></div></section><?php endif; ?>
