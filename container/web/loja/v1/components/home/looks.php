<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Picks;
use Source\Services\Shop\Site;
use Source\Services\Shop\Wholesale;

$sells = Picks::sells();
$priced = !Wholesale::hidden();
$count = array_sum(array_map(count(...), $s['rows'] ?? []));
// No celular são duas colunas: com um número ímpar de fotos em pé, a primeira ocupa a largura toda.
$odd = count(array_filter(array_merge(...($s['rows'] ?: [[]])), static fn(array $item): bool => !$item['wide'])) % 2 === 1;
?>
<?php if ($count): ?><?php $this->insert('components/partials/quick-assets') ?><section class="wrap section looks"><?php if ($s['title'] !== '' || $s['text'] !== ''): ?><header class="section__head looks__head"><?php if ($s['title'] !== ''): ?><h2><?= $e($s['title']) ?></h2><?php endif; ?><?php if ($s['text'] !== ''): ?><p><?= $e($s['text']) ?></p><?php endif; ?></header><?php endif; ?>
    <div class="looks__grid"><?php foreach ($s['rows'] as $row): ?><div class="looks__row"><?php foreach ($row as $item): $card = $item['card']; $full = $odd && !$item['wide']; $odd = $odd && !$full; $alt = $item['alt'] !== '' ? $item['alt'] : ($card->name ?? ''); ?>
        <figure class="look<?= $item['wide'] ? ' look--wide' : '' ?><?= $full ? ' look--full' : '' ?>"><?php if ($card): ?><a href="<?= $e(url($card->href)) ?>"><?php endif; ?><img src="<?= $e(Site::picture($item['image'], $item['wide'] ? 1400 : 1000)) ?>" alt="<?= $e($alt) ?>" loading="lazy"><?php if ($card): ?></a><figcaption><span><strong><?= $e($card->name) ?></strong><?php if (!$card->available): ?><small>Esgotado</small><?php elseif ($priced): ?><small><?= $card->price_max > $card->price_min ? 'a partir de ' : '' ?><?= Money::format(Money::cents($card->price_min)) ?></small><?php endif; ?></span><?php if ($card->available && $sells): ?><a class="look__buy" href="<?= $e(url($card->href)) ?>" data-quick="<?= $e($card->href) ?>" aria-label="Comprar <?= $e($card->name) ?>">Comprar</a><?php endif; ?></figcaption><?php elseif ($item['soon']): ?><figcaption class="look__soon"><span>Em breve</span></figcaption><?php endif; ?></figure>
    <?php endforeach; ?></div><?php endforeach; ?></div></section><?php endif; ?>
