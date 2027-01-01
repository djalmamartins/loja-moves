<?php
/** Carrossel de vídeos em pé, com o do centro maior. Vale para a página inicial, o produto e as landing pages, com os vídeos da tela Reels ou de endereços. Com $s['page'], é a página só de vídeos, em grade. */
use Source\Services\Shop\Reels;
use Source\Services\Shop\Site;

$e = static fn($v): string => htmlspecialchars((string)$v);
$page = !empty($s['page']);
$name = $e($s['title'] !== '' ? $s['title'] : 'Vídeos');
$real = count($s['items']);
// Com dois vídeos, cada um aparece dos dois lados do outro: o carrossel precisa de uma cópia de cada.
$items = !$page && $real === 2 ? [...$s['items'], ...$s['items']] : $s['items'];
// A página já sai com cada vídeo no lugar: reels.js parte desta mesma conta, e nada salta quando ele começa.
$spot = static function (int $n) use ($items): string {
    $total = count($items);
    $away = $n > $total / 2 ? $n - $total : $n;
    $clear = $total < 2 ? 1 : max(0, min(1, ($total / 2 - abs($away)) * 2));
    return "--away:{$away};--close:" . max(-1, min(1, $away)) . ';opacity:' . $clear . ($clear ? '' : ';visibility:hidden');
};
// O estilo vem antes dos vídeos, para a seção nunca aparecer sem ele.
$this->insert('components/partials/reels-assets');
?>
<section class="wrap <?= $page ? 'page' : 'section' ?> reels" aria-label="<?= $name ?>"><?php if ($s['title'] !== ''): ?><header class="section__head"><?= $page ? '<h1>' : '<h2>' ?><?= $e($s['title']) ?><?= $page ? '</h1>' : '</h2>' ?></header><?php endif; ?>
<?php if (!empty($s['themes'])) $this->insert('components/partials/reels-themes', ['themes' => $s['themes']]) ?>
<?php if (!$page): ?><div class="reels-show" data-reels-show data-pace="<?= Reels::pace() ?>" role="group" aria-roledescription="carrossel" aria-label="<?= $name ?>"><?php endif; ?>
<div class="<?= $page ? 'reels__grid' : 'reels-show__stage' ?>"><?php foreach ($items as $n => $video): $product = $video['product']; ?>
    <article class="reels__item<?= !$page && $n === 0 ? ' is-active' : '' ?>" data-reel-item<?= $n >= $real ? ' data-copy' : '' ?><?= $page ? '' : ' style="' . $spot($n) . '"' ?>><?php if ($video['clip']): $this->insert('components/partials/reel', ['video' => $video]); else: ?><div class="reel"><button class="reel__open" type="button" data-player="<?= $e($video['player']) ?>" data-title="<?= $e($video['title'] ?: 'Vídeo da loja') ?>" aria-label="Ver o vídeo<?= $video['title'] !== '' ? ': ' . $e($video['title']) : '' ?>"><img src="<?= $e(Site::picture($video['image'], 540, 960)) ?>" alt="" width="540" height="960" loading="lazy"><i><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></i></button></div><?php endif; ?>
        <?php if ($product): ?><a class="reels__product" data-reel-product href="<?= url("/produto/{$product->slug}") ?>"><?php if ($product->image): ?><img src="<?= image($product->image, 160, 160) ?>" alt="" width="52" height="52" loading="lazy"><?php endif; ?><span><?= $e($product->name) ?><?php if (($price = Reels::price($product)) !== ''): ?><b><?= $price ?></b><?php endif; ?></span></a><?php elseif ($video['title'] !== ''): ?><p class="reels__title"><?= $e($video['title']) ?></p><?php endif; ?></article>
<?php endforeach; ?></div>
<?php if (!$page): ?><button class="reels-show__arrow" type="button" data-step="-1" aria-label="Vídeo anterior"<?= $real > 1 ? '' : ' hidden' ?>><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m15 5-7 7 7 7"/></svg></button><button class="reels-show__arrow" type="button" data-step="1" aria-label="Próximo vídeo"<?= $real > 1 ? '' : ' hidden' ?>><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></svg></button><div class="reels-show__dots" data-dots<?= $real > 1 ? '' : ' hidden' ?>><?php for ($n = 1; $real > 1 && $n <= $real; $n++): ?><button type="button" aria-label="Ir para o vídeo <?= $n ?>"<?= $n === 1 ? ' aria-current="true"' : '' ?>></button><?php endfor; ?></div><p class="visually-hidden" aria-live="polite" data-now></p></div><?php endif; ?></section>
