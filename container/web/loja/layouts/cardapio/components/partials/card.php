<article class="card dish <?= $item->available ? '' : 'card--out' ?>">
    <a href="<?= url($item->href ?? "/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><img src="<?= image($item->image, 700, 700) ?>" alt="" width="700" height="700" loading="lazy"><?php endif; ?></span>
        <span class="dish__text"><strong><?= htmlspecialchars($item->name) ?></strong>
            <?php if ($item->subtitle): ?><span class="card__subtitle"><?= htmlspecialchars($item->subtitle) ?></span><?php endif; ?>
            <?php if ($item->reviews) $this->insert('components/partials/stars', ['average' => (float)$item->rating, 'count' => (int)$item->reviews]); ?>
            <?php $this->insert('components/partials/price', ['item' => $item, 'detail' => false]) ?></span>
        <?php $this->insert('components/partials/tag', ['item' => $item]) ?>
    </a>
    <?php $this->insert('components/partials/quick', ['item' => $item, 'label' => 'Pedir']) ?>
</article>
