<?php
// Três no máximo, parados, para ler com calma. Nota geral e selo de compra verificada só aparecem com avaliações de verdade.
$total = $s['total'] ?? null;
$items = array_slice($s['items'], 0, 3);
?>
<?php if ($items): ?><section class="section praia-voices" style="--count:<?= count($items) ?>"><div class="wrap"><header class="praia-voices__head"><h2><?= $e($s['title'] !== '' ? $s['title'] : 'Quem comprou') ?></h2><?php if ($total && $total['count'] > 0): ?><p><b><?= number_format($total['average'], 1, ',', '') ?></b><span><?php $this->insert('components/partials/stars', ['average' => $total['average'], 'count' => 0]); ?><small><?= $total['count'] ?> <?= $total['count'] === 1 ? 'avaliação' : 'avaliações' ?> de quem comprou</small></span></p><?php endif; ?></header>
<div class="praia-voices__list"><?php foreach ($items as $item): $real = !empty($item['link']); ?><figure><?php if (!empty($item['rating'])) $this->insert('components/partials/stars', ['average' => (float)$item['rating'], 'count' => 0]); ?>
    <blockquote><?= nl2br($e($item['text'])) ?></blockquote>
    <figcaption><strong><?= $e($item['name']) ?></strong><?php if ($item['detail'] !== ''): ?><?php if ($real): ?><a href="<?= url($item['link']) ?>"><?= $e($item['detail']) ?></a><?php else: ?><span><?= $e($item['detail']) ?></span><?php endif; ?><?php endif; ?><?php if ($real): ?><small>Compra verificada<?= !empty($item['date']) ? ' em ' . date('m/Y', strtotime($item['date'])) : '' ?></small><?php endif; ?></figcaption></figure><?php endforeach; ?></div></div></section><?php endif; ?>
