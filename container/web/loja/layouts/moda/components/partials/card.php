<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Wholesale;

$hidden = Wholesale::hidden();
$price = Money::cents($item->price_min);
$compare = Money::cents($item->compare_at);
$offer = Pricing::labels($price, (int)$item->id);
$new = strtotime((string)$item->created_at) > strtotime('-30 days');
// Foto em pé preenche o quadro; quadrada ou deitada aparece inteira, sem cortar a peça.
$photo = static fn(string $path, string $class = ''): string => '<img class="' . trim($class . (Layouts::upright($path) ? '' : ' is-whole')) . '" src="' . image($path, 900) . '" alt="" loading="lazy">';
?>
<article class="card <?= $item->available ? '' : 'card--out' ?>">
    <a href="<?= url($item->href ?? "/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><?= $photo($item->image) ?><?php if ($item->image_hover): ?><?= $photo($item->image_hover, 'card__hover') ?><?php endif; ?><?php endif; ?></span>
        <strong><?= htmlspecialchars($item->name) ?></strong>
        <?php if ($item->reviews) $this->insert('components/partials/stars', ['average' => (float)$item->rating, 'count' => (int)$item->reviews]); ?>
        <span class="price"><?php if ($hidden): ?><small>Entre para ver o preço</small><?php else: ?><?php if ($compare > $price): ?><s><?= Money::format($compare) ?></s> <?php elseif ($item->price_max > $item->price_min): ?><span class="card__from">a partir de</span> <?php endif; ?><?= Money::format($price) ?><?php if ($offer['installments']): ?><small><?= $offer['installments'] ?></small><?php elseif ($offer['pix']): ?><small class="price__pix"><?= $offer['pix'] ?></small><?php endif; ?><?php endif; ?></span>
        <?php if (!$item->available): ?><em class="tag tag--out">Esgotado</em><?php elseif ($compare > $price): ?><em class="tag"><?= max(1, (int)floor(($compare - $price) / $compare * 100)) ?>% menos</em><?php elseif ($new): ?><em class="tag tag--new">Novo</em><?php endif; ?>
    </a>
    <?php if (empty($item->set)): ?><button class="favorite" type="button" data-favorite="<?= (int)$item->id ?>" aria-pressed="false" aria-label="Favoritar <?= htmlspecialchars($item->name) ?>"><svg><use href="#i-heart"/></svg></button><?php endif; ?>
</article>
