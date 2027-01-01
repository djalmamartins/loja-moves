<?php
use Source\Services\Shop\Banners;
use Source\Services\Shop\Site;

// Quando todas as artes já trazem o texto, as setas ficam embaixo para não cobrir nada.
$whole = $slides && !array_filter($slides, static fn(object $slide): bool => (bool)$slide->show_text);
?>
<?php if ($slides): ?><section class="hero<?= $whole && count($slides) > 1 ? ' hero--whole' : '' ?>" style="--slides:<?= count($slides) ?>" data-carousel<?= Banners::auto() . Banners::stage($slides) ?> aria-label="Destaques"><?= Banners::ruler($slides) ?>
    <?php foreach ($slides as $i => $slide): $tag = $i ? 'h2' : 'h1'; $height = $slide->show_text ? 850 : Banners::artHeight((string)$slide->cover); ?><article class="hero__slide hero__slide--<?= $e($slide->position) ?><?= $slide->cover_mobile ? ' hero__slide--tall' : '' ?><?= $slide->show_text ? '' : ' hero__slide--whole' ?>"<?= Banners::frame($slide, $slide->show_text ? '' : "--art:1920/{$height}") ?> <?= $i ? 'hidden' : '' ?>>
        <?php if ($slide->cover): ?><picture><?php if ($slide->cover_mobile): ?><source media="<?= Banners::media($slides) ?>" srcset="<?= image($slide->cover_mobile, 1080, Banners::crop($slides, 1350)) ?>"><?php endif; ?><img src="<?= image($slide->cover, 1920, Banners::crop($slides, $height)) ?>" alt="" width="1920" height="<?= $height ?>" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>></picture><?php endif; ?>
        <?php if (!$slide->show_text): ?><<?= $tag ?> class="visually-hidden"><?= $e($slide->title) ?></<?= $tag ?>><?php if ($slide->link): ?><a class="hero__link" href="<?= $e(Site::href($slide->link)) ?>" aria-label="<?= $e($slide->title) ?>"></a><?php endif; ?><?php else: ?><div class="wrap"><div class="hero__text"><<?= $tag ?> class="script"><?= $lines($slide->title) ?></<?= $tag ?>><?php if ($slide->subtitle): ?><p><?= $e($slide->subtitle) ?></p><?php endif; ?><?php if ($slide->link): ?><a class="button button--accent" href="<?= $e(str_starts_with($slide->link, '/') ? url($slide->link) : $slide->link) ?>"><?= $e($slide->button ?: 'Ver produtos') ?><svg><use href="#i-arrow"/></svg></a><?php endif; ?></div></div><?php endif; ?>
    </article><?php endforeach; ?>
    <?php if (count($slides) > 1): ?><button class="hero__arrow" type="button" data-step="-1" aria-label="Destaque anterior"><svg><use href="#i-left"/></svg></button><button class="hero__arrow hero__arrow--next" type="button" data-step="1" aria-label="Próximo destaque"><svg><use href="#i-right"/></svg></button>
    <div class="hero__dots hero__dots--between"><?php foreach ($slides as $i => $slide): ?><button type="button" aria-label="Destaque <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>></button><?php endforeach; ?></div><?php endif; ?>
</section><?php endif; ?>
