<?php
use Source\Services\Shop\Layouts;
?>
<article class="card <?= $item->available ? '' : 'card--out' ?>">
    <a href="<?= url($item->href ?? "/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><img class="<?= Layouts::upright($item->image) ? '' : 'is-whole' ?>" src="<?= image($item->image, 1000) ?>" alt="" loading="lazy"><?php if ($item->image_hover): ?><img class="card__hover<?= Layouts::upright($item->image_hover) ? '' : ' is-whole' ?>" src="<?= image($item->image_hover, 1000) ?>" alt="" loading="lazy"><?php endif; ?><?php endif; ?><?php $this->insert('components/partials/tag', ['item' => $item]) ?></span>
        <span class="card__line"><strong><?= htmlspecialchars($item->name) ?></strong><?php $this->insert('components/partials/price', ['item' => $item, 'detail' => false]) ?></span>
        <?php if ($item->subtitle): ?><span class="card__subtitle"><?= htmlspecialchars($item->subtitle) ?></span><?php endif; ?>
        <?php if ($item->reviews) $this->insert('components/partials/stars', ['average' => (float)$item->rating, 'count' => (int)$item->reviews]); ?>
    </a>
    <?php $this->insert('components/partials/heart', ['item' => $item]) ?>
</article>
