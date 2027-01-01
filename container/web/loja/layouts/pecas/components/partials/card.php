<article class="card part <?= $item->available ? '' : 'card--out' ?>">
    <a href="<?= url($item->href ?? "/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><img src="<?= image($item->image, 500, 500) ?>" alt="" width="500" height="500" loading="lazy"><?php endif; ?></span>
        <span class="part__text"><strong><?= htmlspecialchars($item->name) ?></strong>
            <?php if ($item->subtitle): ?><span class="card__subtitle"><?= htmlspecialchars($item->subtitle) ?></span><?php endif; ?>
            <?php if ((string)$item->sku !== ''): ?><small class="part__code">Cód. <?= htmlspecialchars((string)$item->sku) ?></small><?php endif; ?>
            <?php if ($item->reviews) $this->insert('components/partials/stars', ['average' => (float)$item->rating, 'count' => (int)$item->reviews]); ?></span>
        <?php $this->insert('components/partials/price', ['item' => $item]) ?>
        <?php $this->insert('components/partials/tag', ['item' => $item]) ?>
    </a>
    <?php $this->insert('components/partials/quick', ['item' => $item, 'label' => 'Comprar', 'quantity' => true]) ?>
</article>
