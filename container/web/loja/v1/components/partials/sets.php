<?php
/** Kits e conjuntos de um carrinho ou pedido, com as peças de cada um. $swap mostra o link de troca. */
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<?php if ($sets): ?><link rel="stylesheet" href="<?= \Source\Services\Shop\Layouts::asset('css/conjunto.css') ?>"><div class="sets"><?php foreach ($sets as $set): ?><section><h3><?= $e($set['name']) ?><?= $set['quantity'] > 1 ? ' <small>' . (int)$set['quantity'] . ' conjuntos</small>' : '' ?></h3><ul><?php foreach ($set['pieces'] as $piece): ?><li><?= $e($piece['name']) ?><?php if ($piece['options'] !== ''): ?> <small><?= $e($piece['options']) ?></small><?php endif; ?></li><?php endforeach; ?></ul><?php if ($swap ?? false): ?><a href="<?= url("/kit/{$set['slug']}?trocar=" . implode(',', array_column($set['pieces'], 'variant'))) ?>">Trocar uma peça</a><?php endif; ?></section><?php endforeach; ?></div><?php endif; ?>
