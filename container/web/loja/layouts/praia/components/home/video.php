<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Site;
use Source\Services\Shop\Wholesale;

// Vídeos deitados continuam no desenho padrão da loja.
if ($s['shape'] !== 'tall') {
    require dirname(__DIR__, 4) . '/v1/components/home/video.php';
    return;
}
?>
<?php if ($s['items']): ?><section class="section praia-reels"><?php if ($s['title'] !== ''): ?><header class="section__head"><h2><?= $e($s['title']) ?></h2></header><?php endif; ?>
<?php if (!empty($s['themes'])) $this->insert('components/partials/reels-themes', ['themes' => $s['themes']]) ?>
<button class="praia-reels__arrow" type="button" data-reel="-1" aria-label="Vídeo anterior" hidden><svg><use href="#i-left"/></svg></button><button class="praia-reels__arrow" type="button" data-reel="1" aria-label="Próximo vídeo" hidden><svg><use href="#i-right"/></svg></button>
<div class="praia-reels__row" data-reels><?php foreach ($s['items'] as $video): $product = $video['product']; $name = $e($video['title'] ?: 'Vídeo da loja'); $cover = $e(Site::picture($video['image'], 540, 960)); ?>
    <article class="praia-reel" data-reel-item><div class="praia-reel__frame"><?php if ($video['clip']): $this->insert('components/partials/reel', ['video' => $video]); ?><?php else: ?><button type="button" data-player="<?= $e($video['player']) ?>" data-title="<?= $name ?>" aria-label="Ver o vídeo: <?= $name ?>"><img src="<?= $cover ?>" alt="" width="540" height="960" loading="lazy"><i><svg aria-hidden="true"><use href="#i-play"/></svg></i></button><?php endif; ?></div>
        <?php if ($product): ?><a class="praia-reel__product" data-reel-product href="<?= url("/produto/{$product->slug}") ?>"><?php if ($product->image): ?><img src="<?= image($product->image, 160, 160) ?>" alt="" width="54" height="54" loading="lazy"><?php endif; ?><span><?= $e($product->name) ?><?php if (!$product->available): ?><b>Esgotado</b><?php elseif (!Wholesale::hidden() && Layouts::sale() !== 'quote'): ?><b><?= Money::format(Money::cents($product->price_min)) ?></b><?php endif; ?></span></a><?php endif; ?></article>
<?php endforeach; ?></div></section><?php if (array_filter(array_column($s['items'], 'clip'))) $this->insert('components/partials/reels-assets'); endif; ?>
