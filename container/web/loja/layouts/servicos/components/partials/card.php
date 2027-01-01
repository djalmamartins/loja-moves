<?php
use Source\Services\Shop\Layouts;

$sale = Layouts::sale();
?>
<article class="card service">
    <a href="<?= url($item->href ?? "/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><img src="<?= image($item->image, 700, 700) ?>" alt="" width="700" height="700" loading="lazy"><?php endif; ?></span>
        <span class="service__text"><strong><?= htmlspecialchars($item->name) ?></strong>
            <?php if ($item->subtitle): ?><span class="card__subtitle"><?= htmlspecialchars($item->subtitle) ?></span><?php endif; ?>
            <?php if ($item->reviews) $this->insert('components/partials/stars', ['average' => (float)$item->rating, 'count' => (int)$item->reviews]); ?></span>
        <span class="service__end"><?php if ($sale !== 'quote') $this->insert('components/partials/price', ['item' => $item, 'detail' => $sale === 'buy']); ?><span class="service__more"><?= $sale === 'buy' ? 'Ver e contratar' : 'Ver detalhes' ?> <svg aria-hidden="true"><use href="#i-arrow"/></svg></span></span>
        <?php if (!$item->available && $sale === 'buy'): ?><em class="tag tag--out">Sem vagas</em><?php endif; ?>
    </a>
</article>
