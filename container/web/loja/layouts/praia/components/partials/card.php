<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Wholesale;

$hidden = Wholesale::hidden();
$price = Money::cents($item->price_min);
$compare = Money::cents($item->compare_at);
$offer = Pricing::labels($price, (int)$item->id);
// O preço grande é o do Pix, quando há desconto; o cheio vai na linha de baixo, com as parcelas.
$plan = Pricing::installments($price);
$e = static fn($v): string => htmlspecialchars((string)$v);
// Foto em pé preenche o quadro; quadrada ou deitada aparece inteira, sem cortar a peça.
$photo = static fn(string $path, string $class = ''): string => '<img class="' . trim($class . (Layouts::upright($path) ? '' : ' is-whole')) . '" src="' . image($path, 900) . '" alt="" loading="lazy">';
?>
<article class="card <?= $item->available ? '' : 'card--out' ?>">
    <a href="<?= url($item->href ?? "/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><?= $photo($item->image) ?><?php if ($item->image_hover): ?><?= $photo($item->image_hover, 'card__hover') ?><?php endif; ?><?php endif; ?><?php if ($item->available): ?><span class="card__go" aria-hidden="true"><svg><use href="#i-bag"/></svg></span><?php endif; ?></span>
        <strong><?= $e($item->name) ?></strong>
        <?php if ($hidden): ?><span class="card__terms">Entre para ver o preço</span><?php else: ?><span class="price"><?php if ($compare > $price): ?><s><?= Money::format($compare) ?></s><?php elseif ($item->price_max > $item->price_min): ?><small>a partir de</small> <?php endif; ?><?php if ($offer['pix']): ?><b><?= Money::format($price - Pricing::pixDiscount($price)) ?></b> <small>no Pix</small><?php else: ?><b><?= Money::format($price) ?></b><?php endif; ?></span>
        <span class="card__terms"><?php if ($offer['pix']): ?>ou <?= Money::format($price) ?><?= $plan ? ' em ' : '' ?><?php endif; ?><?php if ($plan): ?>até <b><?= $plan['count'] ?>x</b><?= $offer['pix'] ? '' : ' de ' . Money::format($plan['value']) ?> sem juros<?php endif; ?></span><?php endif; ?>
        <?php if (!$item->available): ?><em class="tag tag--out">Esgotado</em><?php elseif ($compare > $price): ?><em class="tag"><?= max(1, (int)floor(($compare - $price) / $compare * 100)) ?>% menos</em><?php endif; ?>
    </a>
    <?php if (empty($item->set)): ?><button class="favorite" type="button" data-favorite="<?= (int)$item->id ?>" aria-pressed="false" aria-label="Favoritar <?= $e($item->name) ?>"><svg><use href="#i-heart"/></svg></button><?php endif; ?>
</article>
