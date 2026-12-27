<?php
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

$this->layout('layouts/studio');
$on = static fn(string $slug): bool => Modules::on($slug, $site->id);
$total = count(array_filter(array_keys($modules), $on));
$token = csrf_token();
?>
<section class="studio-page-header"><div><h1 class="studio-page-title">Módulos</h1><p class="studio-page-description">Ligue só o que <b><?= htmlspecialchars($site->name) ?></b> precisa. O que você desliga some do menu, e nada é apagado. Agora são <?= $total ?> ligados.</p></div>
    <div class="actions"><?php if (Sites::many()): ?><a class="studio-btn" href="<?= url('/painel/modulos?comparar=1') ?>">Comparar todos os sites</a><?php endif; ?></div></section>
<?php $this->insert('components/sites/undo', ['undo' => $undo]) ?>
<form class="studio-panel cms-template" action="<?= url('/painel/modulos') ?>" method="post"><?= csrf_input() ?><input type="hidden" name="action" value="template"><input type="hidden" name="site" value="<?= $site->id ?>"><label for="modelo">Usar um modelo pronto</label><select class="studio-select" id="modelo" name="template" required><option value="">Escolha</option><?php foreach ($templates as $name): if ($name === 'Loja virtual' && !$site->is_main) continue; ?><option><?= htmlspecialchars($name) ?></option><?php endforeach; ?></select><button class="studio-btn">Aplicar</button></form>
<?php foreach ($parts as $key => [$part, $hint]): $list = array_filter($modules, static fn(array $m): bool => $m['parte'] === $key); ?>
<section class="cms-part"><header><h2><?= $part ?></h2><p><?= $hint ?></p></header><div class="cms-mods">
    <?php foreach ($list as $slug => $module): $ready = Modules::ready($slug); $core = Modules::core($slug); $active = $on($slug); $mainOnly = !empty($module['principal']) && !$site->is_main; $locked = $core || !$ready || $mainOnly;
    $note = match (true) { !empty($module['estudo']) => 'Em estudo', !$ready => 'Em construção', $core => 'Sempre ligado', $mainOnly => 'Só no site principal, por enquanto', !empty($module['precisa']) => 'Precisa de ' . implode(' e ', array_map(static fn(string $n): string => $modules[$n]['nome'], $module['precisa'])), default => '' }; ?>
    <article class="<?= $active ? 'on' : '' ?><?= $ready ? '' : ' wip' ?>"><div><i><ion-icon name="<?= $module['icone'] ?>"></ion-icon></i><h3><?= $module['nome'] ?></h3><button type="button" role="switch" class="cms-toggle" aria-checked="<?= $active ? 'true' : 'false' ?>" aria-label="<?= $module['nome'] ?>" <?= $locked ? 'disabled' : '' ?> data-post="<?= url('/painel/modulos') ?>" data-csrf="<?= $token ?>" data-action="set" data-site="<?= $site->id ?>" data-module="<?= $slug ?>" data-on="<?= $active ? '' : '1' ?>"></button></div><p><?= $module['faz'] ?></p><?php if ($note): ?><small><?= $note ?></small><?php endif; ?></article>
    <?php endforeach; ?>
</div></section>
<?php endforeach; ?>
