<?php
/**
 * Menu grande, abaixo do cabeçalho de qualquer layout. No computador, uma barra que abre um painel; no celular, uma
 * sanfona aberta pelo botão .menu-button. É a mesma marcação nos dois: cada categoria é um botão seguido do conteúdo dela.
 */
use Source\Services\Shop\MegaMenu;
use Source\Services\Shop\Site;

$tabs = MegaMenu::tabs();
// No automático, as subcategorias já estão no painel: os links ao lado ficam sem submenu.
$quick = Site::links($menus['items'] ?? array_map(static fn(array $item): array => array_slice($item, 0, 2), Site::automatic()));
// No celular, os que repetem uma categoria da sanfona ficam escondidos. Itens escolhidos pela loja aparecem sempre.
$twins = $menus['items'] === null ? array_filter($quick, static fn(array $item): bool => in_array($item['path'], array_column($tabs, 'path'), true)) : [];
$quick = array_diff_key($quick, $twins);
$round = static fn(array $tab): string => '<span class="mega__photo">' . ($tab['image'] ? '<img src="' . image($tab['image'], 160, 160) . '" alt="" width="80" height="80" loading="lazy">' : '<b aria-hidden="true">' . $e(mb_strtoupper(mb_substr($tab['label'], 0, 1))) . '</b>') . '</span>';
$down = '<svg aria-hidden="true"><use href="#i-down"/></svg>';
?>
<nav class="mega" id="menu" aria-label="Categorias"><div class="wrap">
    <?php if ($tabs): ?><button class="mega__toggle" type="button" aria-expanded="false" aria-controls="mega-painel"><svg aria-hidden="true"><use href="#i-menu"/></svg>Todas as categorias</button>
    <div class="mega__panel" id="mega-painel"><div class="mega__tabs" style="--tabs:<?= count($tabs) ?>">
        <?php foreach ($tabs as $n => $tab): $here = $current !== '' && in_array($current, $tab['paths'], true); $name = $round($tab) . '<span>' . $e($tab['label']) . '</span>'; if (!$tab['columns']): ?><a class="mega__tab" href="<?= $e(url($tab['path'])) ?>"<?= $here ? ' aria-current="page"' : '' ?>><?= $name ?></a>
        <?php continue; endif; ?><button class="mega__tab" type="button" aria-expanded="false" aria-controls="mega-<?= $n ?>"<?= $here ? ' data-current' : '' ?>><?= $name . $down ?></button>
        <div class="mega__body" id="mega-<?= $n ?>"><div class="mega__columns">
            <?php foreach ($tab['columns'] as $c => $column): $list = "mega-{$n}-{$c}"; ?><div class="mega__column<?= $column['title'] === '' ? ' mega__column--more' : '' ?>"><h3><span><?= $column['title'] === '' ? '&nbsp;' : $e($column['title']) ?></span><button type="button" aria-expanded="false" aria-controls="<?= $list ?>"><?= $e($column['title'] === '' ? 'Mais ' . mb_strtolower($tab['label']) : $column['title']) . $down ?></button></h3><ul id="<?= $list ?>"><?php foreach ($column['items'] as [$label, $path]): ?><li><a href="<?= $e(url($path)) ?>"<?= $path === $current ? ' aria-current="page"' : '' ?>><?= $e($label) ?></a></li><?php endforeach; ?><?php if ($column['all']): ?><li><a class="mega__all" href="<?= $e(url($column['all'][1])) ?>"><?= $e($column['all'][0]) ?></a></li><?php endif; ?></ul></div><?php endforeach; ?>
        </div><?php if ($tab['banner']) $this->insert('components/partials/banner', ['banner' => $tab['banner']]); ?></div>
        <?php endforeach; ?>
    </div></div><?php endif; ?>
    <div class="menu"><?php if ($twins): ?><div class="mega__twins"><?php foreach ($twins as $item) echo $link($item, $current); ?></div><?php endif; ?><?php $this->insert('components/partials/menu-links', ['items' => $quick, 'link' => $link, 'current' => $current, 'e' => $e]) ?></div>
</div></nav>
