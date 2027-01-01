<article class="card <?= $item->available ? '' : 'card--out' ?>">
    <a href="<?= url($item->href ?? "/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><img src="<?= image($item->image, 500, 500) ?>" alt="" width="500" height="500" loading="lazy"><?php if ($item->image_hover): ?><img class="card__hover" src="<?= image($item->image_hover, 500, 500) ?>" alt="" width="500" height="500" loading="lazy"><?php endif; ?><?php endif; ?></span>
        <?php $this->insert('components/partials/price', ['item' => $item]) ?>
        <strong><?= htmlspecialchars($item->name) ?></strong>
        <?php if ($item->subtitle): ?><span class="card__subtitle"><?= htmlspecialchars($item->subtitle) ?></span><?php endif; ?>
        <?php if ($item->reviews) $this->insert('components/partials/stars', ['average' => (float)$item->rating, 'count' => (int)$item->reviews]); ?>
        <?php $this->insert('components/partials/tag', ['item' => $item]) ?>
    </a>
    <?php $this->insert('components/partials/quick', ['item' => $item, 'label' => 'Adicionar']) ?>
    <?php $this->insert('components/partials/heart', ['item' => $item]) ?>
</article>
