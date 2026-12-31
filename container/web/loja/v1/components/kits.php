<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Promotions;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<div class="wrap page"><h1>Kits e conjuntos</h1>
<?php if (!$kits): ?><div class="empty"><h2>Nenhum kit agora</h2><p>Volte em breve ou veja os produtos avulsos.</p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></div>
<?php else: ?><div class="grid grid--three"><?php foreach ($kits as $kit): ?><article class="card"><a href="<?= url("/kit/{$kit->slug}") ?>">
    <?php if ($kit->image): ?><span class="card__image"><img src="<?= image($kit->image, 800, $high = Layouts::height($kit->image, 800)) ?>" alt="" width="800" height="<?= $high ?>" loading="lazy"></span>
    <?php else: $photos = array_slice(array_filter($kit->slots ? array_map(static fn(object $s): ?string => $s->products[0]->image, $kit->slots) : array_map(static fn(object $p): ?string => $p->images[0]->path ?? null, $kit->products)), 0, 4); ?><span class="card__image card__mosaic card__mosaic--<?= count($photos) ?>"><?php foreach ($photos as $photo): ?><img src="<?= image($photo, 400, $high = Layouts::height($photo, 400)) ?>" alt="" width="400" height="<?= $high ?>" loading="lazy"><?php endforeach; ?></span><?php endif; ?>
    <strong><?= $e($kit->name) ?></strong><span class="card__subtitle"><?= $e(($kit->slots ? 'Monte o seu: ' : '') . implode(' + ', $kit->slots ? array_map(static fn(object $s): string => $s->label, $kit->slots) : array_map(static fn(object $p): string => $p->name, $kit->products))) ?></span>
    <span class="card__buy"><span class="price"><?php if ($kit->slots): ?><small>a partir de </small><?php endif; ?><?php if ($kit->price < $kit->full): ?><s><?= Money::format($kit->full) ?></s><?php endif; ?><?= Money::format($kit->price) ?></span><i aria-hidden="true"><svg><use href="#i-cart"/></svg></i></span>
    <?php if ((float)$kit->percent): ?><em class="tag">-<?= Promotions::percentLabel($kit->percent) ?></em><?php endif; ?></a></article><?php endforeach; ?></div><?php endif; ?></div>
