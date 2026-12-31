<?php
// Com cinco peças em destaque, a primeira aparece grande ao lado das outras quatro.
$mosaic = $s['source'] === 'featured' && count($s['items']) === 5 && empty($s['carousel']);
?>
<?php if ($s['items']): ?><div class="moda-shelf<?= $mosaic ? ' moda-shelf--mosaic' : '' ?>"><?php $this->insert('components/partials/shelf', ['eyebrow' => $s['eyebrow'], 'title' => $s['title'], 'items' => $s['items'], 'more' => $s['more'], 'carousel' => $s['carousel'] ?? false]); ?></div><?php endif; ?>
