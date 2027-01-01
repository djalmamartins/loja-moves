<?php
use Source\Services\Shop\Banners;
use Source\Services\Shop\Site;

// Fora da inicial, a capa de uma landing page usa este mesmo desenho.
?>
<?php if ($slides): $many = count($slides) > 1; ?><section class="hero" data-carousel<?= Banners::auto() . Banners::stage($slides) ?> aria-label="Destaques"><?= Banners::ruler($slides) ?>
    <?php foreach ($slides as $i => $slide): $tag = $i ? 'h2' : 'h1'; ?><article class="hero__slide hero__slide--<?= $e($slide->position) ?><?= $slide->cover_mobile ? ' hero__slide--tall' : '' ?><?= $slide->show_text ? '' : ' hero__slide--whole' ?>"<?= Banners::frame($slide) ?> <?= $i ? 'hidden' : '' ?>>
        <?php if ($slide->cover): ?><picture><?php if ($slide->cover_mobile): ?><source media="<?= Banners::media($slides) ?>" srcset="<?= image($slide->cover_mobile, 1080, Banners::crop($slides, 1350)) ?>"><?php endif; ?><img src="<?= image($slide->cover, 1920, Banners::crop($slides, 900)) ?>" alt="" width="1920" height="900" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>></picture><?php endif; ?>
        <?php if (!$slide->show_text): ?><<?= $tag ?> class="visually-hidden"><?= $e($slide->title) ?></<?= $tag ?>><?php if ($slide->link): ?><a class="hero__link" href="<?= $e(Site::href($slide->link)) ?>" aria-label="<?= $e($slide->title) ?>"></a><?php endif; ?><?php else: ?><div class="hero__text"><<?= $tag ?>><?= $lines($slide->title) ?></<?= $tag ?>><?php if ($slide->subtitle): ?><p><?= $e($slide->subtitle) ?></p><?php endif; ?><?php if ($slide->link): ?><a class="praia-outline" href="<?= $e(Site::href($slide->link)) ?>"><?= $e($slide->button ?: 'Ver produtos') ?></a><?php endif; ?></div><?php endif; ?>
    </article><?php endforeach; ?>
    <?php if ($many): ?><button class="hero__arrow hero__arrow--back" type="button" data-step="-1" aria-label="Destaque anterior"><svg aria-hidden="true"><use href="#i-left"/></svg></button><button class="hero__arrow hero__arrow--next" type="button" data-step="1" aria-label="Próximo destaque"><svg aria-hidden="true"><use href="#i-right"/></svg></button>
    <div class="hero__dots"><?php foreach ($slides as $i => $slide): ?><button type="button" aria-label="Destaque <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>></button><?php endforeach; ?></div><?php endif; ?>
</section><?php endif; ?>
