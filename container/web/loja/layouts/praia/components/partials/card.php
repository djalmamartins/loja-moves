<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Wholesale;

$hidden = Wholesale::hidden();
$price = Money::cents($item->price_min);
$compare = Money::cents($item->compare_at);
$offer = Pricing::labels($price);
$e = static fn($v): string => htmlspecialchars((string)$v);
// Os valores do parcelamento ficam mais fortes que o resto da frase.
$strong = static fn(string $text): string => preg_replace('/\d+x|R\$\s?[\d.,]+/u', '<b>$0</b>', $e($text));
// Foto em pé preenche o quadro; quadrada ou deitada aparece inteira, sem cortar a peça.
$photo = static fn(string $path, string $class = ''): string => '<img class="' . trim($class . (Layouts::upright($path) ? '' : ' is-whole')) . '" src="' . image($path, 900) . '" alt="" loading="lazy">';
?>
<article class="card <?= $item->available ? '' : 'card--out' ?>">
    <a href="<?= url("/produto/{$item->slug}") ?>">
        <span class="card__image"><?php if ($item->image): ?><?= $photo($item->image) ?><?php if ($item->image_hover): ?><?= $photo($item->image_hover, 'card__hover') ?><?php endif; ?><?php endif; ?></span>
        <strong><?= $e($item->name) ?></strong>
        <?php if ($hidden): ?><span class="card__terms">Entre para ver o preço</span><?php else: ?><span class="price"><?php if ($compare > $price): ?><s><?= Money::format($compare) ?></s> <?php elseif ($item->price_max > $item->price_min): ?><span class="card__from">a partir de</span> <?php endif; ?><?= Money::format($price) ?></span>
        <span class="card__terms"><?php if ($offer['pix']): ?><span><?= $e($offer['pix']) ?></span><?php endif; ?><?php if ($offer['installments']): ?><span><?= ($offer['pix'] ? 'ou ' : '') . $strong($offer['installments']) ?></span><?php endif; ?></span><?php endif; ?>
        <?php if (!$item->available): ?><em class="tag tag--out">Esgotado</em><?php else: ?><span class="card__go" aria-hidden="true"><svg><use href="#i-bag"/></svg>Comprar</span><?php if ($compare > $price): ?><em class="tag"><?= max(1, (int)floor(($compare - $price) / $compare * 100)) ?>% menos</em><?php endif; ?><?php endif; ?>
    </a>
    <button class="favorite" type="button" data-favorite="<?= (int)$item->id ?>" aria-pressed="false" aria-label="Favoritar <?= $e($item->name) ?>"><svg><use href="#i-heart"/></svg></button>
</article>
