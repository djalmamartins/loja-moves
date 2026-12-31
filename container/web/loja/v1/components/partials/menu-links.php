<?php
/** Itens do menu do topo, com os submenus. $items vem de Site::links(); $link e $current, do layout. */
foreach ($items as $n => $item):
    if (!$item['children']) { echo $link($item, $current); continue; }
    $here = $current !== '' && in_array($current, [$item['path'], ...array_column($item['children'], 'path')], true); ?>
        <div class="menu__item<?= $here ? ' is-current' : '' ?>"><?php if ($item['link'] !== ''): ?><?= $link($item, $current) ?><button type="button" aria-expanded="false" aria-controls="submenu-<?= $n ?>" aria-label="Abrir <?= $e($item['label']) ?>"><svg aria-hidden="true"><use href="#i-down"/></svg></button><?php else: ?><button class="menu__label" type="button" aria-expanded="false" aria-controls="submenu-<?= $n ?>"><?= $e($item['label']) ?><svg aria-hidden="true"><use href="#i-down"/></svg></button><?php endif; ?><div class="menu__sub" id="submenu-<?= $n ?>"><?php foreach ($item['children'] as $child) echo $link($child, $current); ?></div></div>
<?php endforeach; ?>
