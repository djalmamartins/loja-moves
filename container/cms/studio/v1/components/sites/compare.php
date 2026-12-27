<?php
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

$this->layout('layouts/studio');
$token = csrf_token();
?>
<section class="studio-page-header"><div><h1 class="studio-page-title">Módulos de todos os sites</h1><p class="studio-page-description">Toque para ligar ou desligar. Os módulos em construção não aparecem aqui.</p></div><a class="studio-btn" href="<?= url('/painel/modulos') ?>">Ver um site por vez</a></section>
<?php $this->insert('components/sites/undo', ['undo' => $undo]) ?>
<section class="studio-panel cms-matrix"><div class="studio-table-wrap"><table><thead><tr><th scope="col">Módulo</th><?php foreach ($sites as $item): ?><th scope="col"><span class="mk mk-s" style="background:<?= $item->color ?>;color:<?= Sites::ink($item->color) ?>" aria-hidden="true"><?= htmlspecialchars(Sites::initials($item->name)) ?></span><?= htmlspecialchars($item->name) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($parts as $key => [$part]): $list = array_filter($modules, static fn(array $m, string $slug): bool => $m['parte'] === $key && Modules::ready($slug) && !Modules::core($slug), ARRAY_FILTER_USE_BOTH); if (!$list) continue; ?>
<tr class="part"><th scope="colgroup" colspan="<?= count($sites) + 1 ?>"><?= $part ?></th></tr>
<?php foreach ($list as $slug => $module): ?><tr><th scope="row"><?= $module['nome'] ?></th><?php foreach ($sites as $item): $active = Modules::on($slug, $item->id); ?><td><?php if (!empty($module['principal']) && !$item->is_main): ?><span title="Só no site principal, por enquanto">não se aplica</span><?php else: ?><button type="button" role="switch" class="cms-toggle" aria-checked="<?= $active ? 'true' : 'false' ?>" aria-label="<?= $module['nome'] ?> em <?= htmlspecialchars($item->name) ?>" data-post="<?= url('/painel/modulos') ?>" data-csrf="<?= $token ?>" data-action="set" data-site="<?= $item->id ?>" data-module="<?= $slug ?>" data-on="<?= $active ? '' : '1' ?>"></button><?php endif; ?></td><?php endforeach; ?></tr>
<?php endforeach; endforeach; ?></tbody></table></div></section>
