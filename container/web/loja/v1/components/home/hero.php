<?php
use Source\Services\Shop\Site;
?>
<?php if ($slides): ?><section class="hero" data-carousel aria-label="Destaques">
    <?php foreach ($slides as $i => $slide): $tag = $i ? 'h2' : 'h1'; ?><article class="hero__slide hero__slide--<?= $e($slide->position) ?><?= $slide->cover_mobile ? ' hero__slide--tall' : '' ?><?= $slide->show_text ? '' : ' hero__slide--whole' ?>" <?= $i ? 'hidden' : '' ?>>
        <?php if ($slide->cover): ?><picture><?php if ($slide->cover_mobile): ?><source media="(max-width:900px)" srcset="<?= image($slide->cover_mobile, 1080, 1350) ?>"><?php endif; ?><img src="<?= image($slide->cover, 1920, 850) ?>" alt="" width="1920" height="850" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>></picture><?php endif; ?>
        <?php if (!$slide->show_text): ?><<?= $tag ?> class="visually-hidden"><?= $e($slide->title) ?></<?= $tag ?>><?php if ($slide->link): ?><a class="hero__link" href="<?= $e(Site::href($slide->link)) ?>" aria-label="<?= $e($slide->title) ?>"></a><?php endif; ?><?php else: ?><div class="wrap"><div class="hero__text"><<?= $tag ?> class="script"><?= $lines($slide->title) ?></<?= $tag ?>><?php if ($slide->subtitle): ?><p><?= $e($slide->subtitle) ?></p><?php endif; ?><?php if ($slide->link): ?><a class="button button--accent" href="<?= $e(str_starts_with($slide->link, '/') ? url($slide->link) : $slide->link) ?>"><?= $e($slide->button ?: 'Ver produtos') ?><svg><use href="#i-arrow"/></svg></a><?php endif; ?></div></div><?php endif; ?>
    </article><?php endforeach; ?>
    <?php if (count($slides) > 1): ?><button class="hero__arrow" type="button" data-step="-1" aria-label="Destaque anterior"><svg><use href="#i-left"/></svg></button><button class="hero__arrow hero__arrow--next" type="button" data-step="1" aria-label="Próximo destaque"><svg><use href="#i-right"/></svg></button>
    <div class="hero__dots"><?php foreach ($slides as $i => $slide): ?><button type="button" aria-label="Destaque <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>></button><?php endforeach; ?></div><?php endif; ?>
</section><?php endif; ?>
