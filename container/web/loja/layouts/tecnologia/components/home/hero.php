<?php
use Source\Services\Shop\Banners;
use Source\Services\Shop\Campaigns;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Site;
use Source\Services\Shop\Wholesale;

// Oferta ao lado do destaque: a primeira em oferta com estoque. Sem nenhuma, e na capa de uma landing page, o destaque ocupa a linha toda.
$deal = !empty($cover) || Wholesale::hidden() ? null : (Catalog::listing(['offers' => true, 'in_stock' => true], 'novidades', 1)['items'][0] ?? null);
$price = $deal ? Money::cents($deal->price_min) : 0;
$labels = $deal ? Pricing::labels($price, (int)$deal->id) : [];
$ends = $deal ? Campaigns::endsAt((int)$deal->id) : null;
?>
<?php if ($slides || $deal): ?><div class="wrap tech-hero<?= $deal && $slides ? '' : ' tech-hero--one' ?>">
<?php if ($slides): ?><section class="hero" data-carousel<?= Banners::auto() . Banners::stage($slides) ?> aria-label="Destaques"><?= Banners::ruler($slides) ?>
    <?php foreach ($slides as $i => $slide): $tag = $i ? 'h2' : 'h1'; ?><article class="hero__slide hero__slide--<?= $e($slide->position) ?><?= $slide->cover_mobile ? ' hero__slide--tall' : '' ?><?= $slide->show_text ? '' : ' hero__slide--whole' ?>"<?= Banners::frame($slide) ?> <?= $i ? 'hidden' : '' ?>>
        <?php if ($slide->show_text): ?><div class="hero__text"><<?= $tag ?>><?= $lines($slide->title) ?></<?= $tag ?>><?php if ($slide->subtitle): ?><p><?= $e($slide->subtitle) ?></p><?php endif; ?><?php if ($slide->link): ?><a class="button button--accent" href="<?= $e(Site::href($slide->link)) ?>"><?= $e($slide->button ?: 'Ver produtos') ?></a><?php endif; ?></div>
        <?php else: ?><<?= $tag ?> class="visually-hidden"><?= $e($slide->title) ?></<?= $tag ?>><?php if ($slide->link): ?><a class="hero__link" href="<?= $e(Site::href($slide->link)) ?>" aria-label="<?= $e($slide->title) ?>"></a><?php endif; ?><?php endif; ?>
        <?php if ($slide->cover): ?><picture class="hero__picture"><?php if ($slide->cover_mobile): ?><source media="<?= Banners::media($slides) ?>" srcset="<?= image($slide->cover_mobile, 1080, Banners::crop($slides, 1350)) ?>"><?php endif; ?><img src="<?= image($slide->cover, 1920, Banners::crop($slides, 850)) ?>" alt="" width="1920" height="850" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>></picture><?php endif; ?>
    </article><?php endforeach; ?>
    <?php if (count($slides) > 1): ?><div class="hero__dots"><?php foreach ($slides as $i => $slide): ?><button type="button" aria-label="Destaque <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>></button><?php endforeach; ?></div><?php endif; ?>
</section><?php endif; ?>
<?php if ($deal): ?><a class="tech-deal" href="<?= url("/produto/{$deal->slug}") ?>">
    <span class="tech-deal__head"><strong>Oferta</strong><?php if ($ends): ?><small>até <?= date_fmt($ends, 'd/m \à\s H:i') ?></small><?php endif; ?></span>
    <?php if ($deal->image): ?><img src="<?= image($deal->image, 600, 600) ?>" alt="" width="600" height="600"><?php endif; ?>
    <span class="tech-deal__name"><?= $e($deal->name) ?></span>
    <span class="price"><?php if (Money::cents($deal->compare_at) > $price): ?><s><?= Money::format(Money::cents($deal->compare_at)) ?></s><?php endif; ?><?= Money::format($price) ?><?php if ($labels['pix']): ?><small class="price__pix"><?= $labels['pix'] ?></small><?php elseif ($labels['installments']): ?><small><?= $labels['installments'] ?></small><?php endif; ?></span>
</a><?php endif; ?>
</div><?php endif; ?>
