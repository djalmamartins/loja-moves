<?php
/** Carrossel de vídeos em pé, com o do centro maior. Vale para a página inicial, o produto e as landing pages, com os vídeos da tela Reels ou de endereços. Com $s['page'], é a página só de vídeos, em grade. */
use Source\Services\Shop\Reels;
use Source\Services\Shop\Site;

$e = static fn($v): string => htmlspecialchars((string)$v);
$page = !empty($s['page']);
$name = $e($s['title'] !== '' ? $s['title'] : 'Vídeos');
?>
<section class="wrap <?= $page ? 'page' : 'section' ?> reels" aria-label="<?= $name ?>"><?php if ($s['title'] !== ''): ?><header class="section__head"><?= $page ? '<h1>' : '<h2>' ?><?= $e($s['title']) ?><?= $page ? '</h1>' : '</h2>' ?></header><?php endif; ?>
<?php if (!empty($s['themes'])) $this->insert('components/partials/reels-themes', ['themes' => $s['themes']]) ?>
<?php if (!$page): ?><div class="reels-show" data-reels-show data-pace="<?= Reels::pace() ?>" role="group" aria-roledescription="carrossel" aria-label="<?= $name ?>"><?php endif; ?>
<div class="<?= $page ? 'reels__grid' : 'reels-show__stage' ?>"><?php foreach ($s['items'] as $video): $product = $video['product']; ?>
    <article class="reels__item" data-reel-item><?php if ($video['clip']): $this->insert('components/partials/reel', ['video' => $video]); else: ?><div class="reel"><button class="reel__open" type="button" data-player="<?= $e($video['player']) ?>" data-title="<?= $e($video['title'] ?: 'Vídeo da loja') ?>" aria-label="Ver o vídeo<?= $video['title'] !== '' ? ': ' . $e($video['title']) : '' ?>"><img src="<?= $e(Site::picture($video['image'], 540, 960)) ?>" alt="" width="540" height="960" loading="lazy"><i><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></i></button></div><?php endif; ?>
        <?php if ($product): ?><a class="reels__product" data-reel-product href="<?= url("/produto/{$product->slug}") ?>"><?php if ($product->image): ?><img src="<?= image($product->image, 160, 160) ?>" alt="" width="52" height="52" loading="lazy"><?php endif; ?><span><?= $e($product->name) ?><?php if (($price = Reels::price($product)) !== ''): ?><b><?= $price ?></b><?php endif; ?></span></a><?php elseif ($video['title'] !== ''): ?><p class="reels__title"><?= $e($video['title']) ?></p><?php endif; ?></article>
<?php endforeach; ?></div>
<?php if (!$page): ?><button class="reels-show__arrow" type="button" data-step="-1" aria-label="Vídeo anterior" hidden><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m15 5-7 7 7 7"/></svg></button><button class="reels-show__arrow" type="button" data-step="1" aria-label="Próximo vídeo" hidden><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></svg></button><div class="reels-show__dots" data-dots hidden></div><p class="visually-hidden" aria-live="polite" data-now></p></div><?php endif; ?></section>
<?php $this->insert('components/partials/reels-assets') ?>
