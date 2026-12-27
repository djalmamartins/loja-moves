<?php
use Source\Services\Sites\Sites;

$this->layout('layouts/studio');
?>
<section class="studio-page-header"><div><h1 class="studio-page-title"><?= htmlspecialchars($module['nome']) ?></h1><p class="studio-page-description">Aqui se cuida de um site por vez. Qual você quer abrir?</p></div></section>
<div class="cms-choose"><?php foreach ($options as $option): ?><button type="button" data-post="<?= url('/painel/trocar-site') ?>" data-csrf="<?= csrf_token() ?>" data-site="<?= $option->id ?>" data-back="<?= htmlspecialchars($back) ?>"><span class="mk" style="background:<?= $option->color ?>;color:<?= Sites::ink($option->color) ?>" aria-hidden="true"><?= htmlspecialchars(Sites::initials($option->name)) ?></span><span><b><?= htmlspecialchars($option->name) ?></b><small><?= htmlspecialchars($option->kind) ?></small></span><ion-icon name="chevron-forward-outline"></ion-icon></button><?php endforeach; ?></div>
