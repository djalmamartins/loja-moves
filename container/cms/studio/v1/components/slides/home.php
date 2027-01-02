<?php
use Source\Services\Shop\Banners;

$this->layout('layouts/studio');
$many = \Source\Services\Sites\Sites::many();
$e = static fn($v): string => htmlspecialchars((string)$v);
$when = static fn(object $b): string => implode('<br>', array_filter([$b->starts_at ? 'Entra em ' . date_fmt($b->starts_at, 'd/m/Y H:i') : '', $b->ends_at ? 'Sai em ' . date_fmt($b->ends_at, 'd/m/Y H:i') : ''])) ?: 'Sem data';
$measure = static fn(string $place, bool $mobile): string => implode(' × ', Banners::measure($place, $mobile));
$cuts = static function (object $b): string {
    $where = array_keys(array_filter(['no computador' => Banners::cut($b), 'no celular' => $b->place === 'menu' ? 0 : Banners::cut($b, true)]));
    return $where ? '<em>A loja corta parte da imagem ' . implode(' e ', $where) . '</em>' : '';
};
$states = ['running' => ['No ar', 'active'], 'waiting' => ['Agendado', 'pending'], 'ended' => ['Encerrado', ''], 'draft' => ['Rascunho', '']];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow"><?= \Source\Services\Sites\Modules::say('Loja virtual') ?></p><h1 class="studio-page-title">Banners</h1><p class="studio-page-description">Imagens de divulgação, <?= \Source\Services\Sites\Modules::say('com data para entrar e sair da loja.') ?></p></div><a class="studio-btn primary" href="<?= url('/painel/slide') ?>"><ion-icon name="add-outline"></ion-icon>Novo banner</a></section>
<form class="studio-panel cms-motion" method="post" action="<?= url('/painel/slides') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="motion">
    <div><h2 class="studio-panel-title">Altura do topo</h2><p>Vale para todos os banners do topo da página inicial, que ficam do mesmo tamanho. O topo das categorias segue a própria medida, mais baixa, para os produtos aparecerem.</p></div>
    <fieldset class="cms-heights"><legend>Altura do topo da página inicial</legend><?php foreach (Banners::HEIGHTS as $key => [$name, $hint]): ?><label><input type="radio" name="height" value="<?= $key ?>" <?= Banners::height() === $key ? 'checked' : '' ?>><span class="cms-heights__screen is-<?= $key ?>" aria-hidden="true"><i></i></span><strong><?= $name ?></strong><small><?= $hint ?></small></label><?php endforeach; ?></fieldset>
    <div><h2 class="studio-panel-title">Troca dos banners</h2><p>Vale no topo da página inicial e no topo das categorias, quando há mais de um banner. Um some enquanto o outro aparece.</p></div>
    <label class="studio-check"><input type="checkbox" name="auto" value="1" <?= Banners::seconds() ? 'checked' : '' ?>><span>Passar sozinho<small>Desligado, o cliente troca pelas setas, pelas bolinhas ou arrastando.</small></span></label>
    <label class="studio-field studio-label">Segundos em cada banner<input class="studio-input" type="number" name="seconds" min="<?= Banners::SECONDS[0] ?>" max="<?= Banners::SECONDS[1] ?>" step="1" value="<?= Banners::pace() ?>" required></label>
    <button class="studio-btn primary">Salvar</button>
</form>
<?php foreach (Banners::PLACES as $place => [$name, $hint, $limit]): $items = $groups[$place]; ?>
<section class="studio-panel cms-banners"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= $name ?></h2><p><?= $hint ?><?= $limit > 1 ? " Aparecem até {$limit}." : '' ?> Medida: <?= $measure($place, false) ?> no computador<?= $place === 'menu' ? '' : ' e ' . $measure($place, true) . ' no celular' ?>.</p></div><a class="studio-btn sm" href="<?= url('/painel/slide') ?>?lugar=<?= $place ?>">Adicionar</a></header>
    <?php if (!$items): ?><p class="loja-help">Nenhum banner aqui.</p><?php else: ?><div class="studio-table-wrap"><table class="studio-table<?= $many ? ' has-sites' : '' ?>"><thead><tr><th>Banner</th><?php if ($many): ?><th>Aparece em</th><?php endif; ?><th>Período</th><th>Situação</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php foreach ($items as $n => $item): [$label, $tone] = $states[Banners::state($item)]; $edit = url("/painel/slide/{$item->id}"); ?><tr>
        <td><a class="cms-banners__item" href="<?= $edit ?>"><span><?php if ($item->cover): ?><img src="<?= image($item->cover, 300) ?>" alt=""><?php endif; ?></span><span><strong><?= $e($item->title) ?></strong><small><?= in_array($place, Banners::BY_CATEGORY, true) ? $e((int)$item->category_id ? ($item->category_name ?? 'Categoria excluída') : 'Todas as categorias') . ' · ' : '' ?><?= $e($item->link ?: 'Sem link') ?></small><?= $cuts($item) ?></span></a></td><?php if ($many): ?><td><?php $this->insert('components/sites/tags', ['list' => $where[(int)$item->id] ?? []]) ?></td><?php endif; ?>
        <td<?= $item->starts_at || $item->ends_at ? '' : ' class="no-date"' ?>><?= $when($item) ?></td><td><span class="loja-status <?= $tone ?>"><?= $label ?></span></td>
        <td class="studio-table-action"><div class="studio-row-actions"><?php foreach (['up' => ['Subir', $n === 0], 'down' => ['Descer', $n === count($items) - 1]] as $to => [$move, $edge]): ?><form method="post" action="<?= url('/painel/slides') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="move"><input type="hidden" name="slide_id" value="<?= $item->id ?>"><button name="to" value="<?= $to ?>" title="<?= $move ?>" aria-label="<?= $move ?> <?= $e($item->title) ?>" <?= $edge ? 'disabled' : '' ?>><ion-icon name="chevron-<?= $to ?>-outline"></ion-icon></button></form><?php endforeach; ?><a href="<?= $edit ?>" title="Editar" aria-label="Editar <?= $e($item->title) ?>"><ion-icon name="create-outline"></ion-icon></a></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php endforeach; ?>
