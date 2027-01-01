<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Wholesale;

$hidden = Wholesale::hidden();
$price = Money::cents($item->price_min);
$compare = Money::cents($item->compare_at);
$offer = Pricing::labels($price, (int)$item->id);
$new = strtotime((string)$item->created_at) > strtotime('-30 days');
?>
<article class="card <?= $item->available ? '' : 'card--out' ?>">
    <a href="<?= url($item->href ?? "/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><img src="<?= image($item->image, 600, 600) ?>" alt="" width="600" height="600" loading="lazy"><?php if ($item->image_hover): ?><img class="card__hover" src="<?= image($item->image_hover, 600, 600) ?>" alt="" width="600" height="600" loading="lazy"><?php endif; ?><?php endif; ?></span>
        <strong><?= htmlspecialchars($item->name) ?></strong>
        <?php if ($item->subtitle): ?><span class="card__subtitle"><?= htmlspecialchars($item->subtitle) ?></span><?php endif; ?>
        <?php if ($item->reviews) $this->insert('components/partials/stars', ['average' => (float)$item->rating, 'count' => (int)$item->reviews]); ?>
        <span class="price"><?php if ($hidden): ?><small>Entre para ver o preço</small><?php else: ?><s><?= $compare > $price ? Money::format($compare) : ($item->price_max > $item->price_min ? '<span>a partir de</span>' : '') ?></s><?= Money::format($price) ?><?php if ($offer['pix']): ?><small class="price__pix"><?= $offer['pix'] ?></small><?php endif; ?><?php if ($offer['installments']): ?><small><?= $offer['installments'] ?></small><?php endif; ?><?php endif; ?></span>
        <span class="button" aria-hidden="true"><?= $item->available ? 'Comprar' : 'Avise-me' ?></span>
        <?php if (!$item->available): ?><em class="tag tag--out">Esgotado</em><?php elseif ($compare > $price): ?><em class="tag"><?= max(1, (int)floor(($compare - $price) / $compare * 100)) ?>% menos</em><?php elseif ($new): ?><em class="tag tag--new">Novo</em><?php endif; ?>
    </a>
    <?php if (empty($item->set)): ?><button class="favorite" type="button" data-favorite="<?= (int)$item->id ?>" aria-pressed="false" aria-label="Favoritar <?= htmlspecialchars($item->name) ?>"><svg><use href="#i-heart"/></svg></button><?php endif; ?>
</article>
