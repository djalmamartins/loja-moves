<?php
use Source\Services\Shop\Catalog;

// Sem escolha no painel entram todas as categorias principais com foto; com escolha, só as escolhidas.
$tiles = empty($s['categories']) ? array_slice(array_filter(Catalog::categories(), static fn(object $c): bool => !$c->parent_id && $c->image), 0, 6) : $s['items'];
?>
<?php if ($tiles): ?><section class="wrap shortcuts" aria-label="Categorias"><?php foreach ($tiles as $tile): ?><a href="<?= url("/categoria/{$tile->slug}") ?>"><span><img src="<?= image($tile->image, 300, 300) ?>" alt="" width="300" height="300" loading="lazy"></span><strong><?= $e($tile->name) ?></strong></a><?php endforeach; ?></section><?php endif; ?>
