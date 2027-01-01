<?php
use Source\Services\Shop\Site;
?>
<?php if ($s['items']): ?><?php $this->insert('components/partials/quick-assets') ?><section class="wrap section collections"><?php if ($s['title'] !== '' || $s['text'] !== ''): ?><header class="section__head looks__head"><?php if ($s['title'] !== ''): ?><h2><?= $e($s['title']) ?></h2><?php endif; ?><?php if ($s['text'] !== ''): ?><p><?= $e($s['text']) ?></p><?php endif; ?></header><?php endif; ?>
    <div class="collections__grid" style="--many:<?= min(3, count($s['items'])) ?>"><?php foreach ($s['items'] as $item): ?><a class="collection" href="<?= $e(url($item->href)) ?>"><img src="<?= $e(Site::picture($item->image, 1000)) ?>" alt="" loading="lazy"><span><strong><?= $e(str_replace(' / ', ' ', $item->name)) ?></strong><em>Ver a coleção</em></span></a><?php endforeach; ?></div></section><?php endif; ?>
