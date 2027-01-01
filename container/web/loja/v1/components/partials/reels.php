<?php
/** Fileira de vídeos em pé. Vale para a página inicial e as landing pages, com os vídeos da tela Reels ou de endereços. Com $s['page'], é a página só de vídeos, em grade. */
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Site;
use Source\Services\Shop\Wholesale;

$e = static fn($v): string => htmlspecialchars((string)$v);
$page = !empty($s['page']);
?>
<section class="wrap <?= $page ? 'page' : 'section' ?> reels" aria-label="<?= $e($s['title'] !== '' ? $s['title'] : 'Vídeos') ?>"><header class="section__head"><?php if ($s['title'] !== ''): ?><?= $page ? '<h1>' : '<h2>' ?><?= $e($s['title']) ?><?= $page ? '</h1>' : '</h2>' ?><?php endif; ?><?php if (!$page): ?><div class="reels__arrows" data-reels-arrows hidden><button type="button" data-step="-1" aria-label="Vídeos: voltar"><svg aria-hidden="true"><use href="#i-left"/></svg></button><button type="button" data-step="1" aria-label="Vídeos: avançar"><svg aria-hidden="true"><use href="#i-right"/></svg></button></div><?php endif; ?></header>
<?php if (!empty($s['themes'])) $this->insert('components/partials/reels-themes', ['themes' => $s['themes']]) ?>
<div class="<?= $page ? 'reels__grid' : 'reels__row' ?>"<?= $page ? '' : ' data-reels-row' ?>><?php foreach ($s['items'] as $video): $product = $video['product']; ?>
    <article class="reels__item" data-reel-item><?php if ($video['clip']): $this->insert('components/partials/reel', ['video' => $video]); else: ?><div class="reel"><button class="reel__open" type="button" data-player="<?= $e($video['player']) ?>" data-title="<?= $e($video['title'] ?: 'Vídeo da loja') ?>" aria-label="Ver o vídeo<?= $video['title'] !== '' ? ': ' . $e($video['title']) : '' ?>"><img src="<?= $e(Site::picture($video['image'], 540, 960)) ?>" alt="" width="540" height="960" loading="lazy"><i><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></i></button></div><?php endif; ?>
        <?php if ($product): ?><a class="reels__product" data-reel-product href="<?= url("/produto/{$product->slug}") ?>"><?php if ($product->image): ?><img src="<?= image($product->image, 160, 160) ?>" alt="" width="52" height="52" loading="lazy"><?php endif; ?><span><?= $e($product->name) ?><?php if (!$product->available): ?><b>Esgotado</b><?php elseif (!Wholesale::hidden() && Layouts::sale() !== 'quote'): ?><b><?= $product->price_max > $product->price_min ? 'a partir de ' : '' ?><?= Money::format(Money::cents($product->price_min)) ?></b><?php endif; ?></span></a><?php elseif ($video['title'] !== ''): ?><p class="reels__title"><?= $e($video['title']) ?></p><?php endif; ?></article>
<?php endforeach; ?></div></section>
<?php $this->insert('components/partials/reels-assets') ?>
