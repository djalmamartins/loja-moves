<?php
use Source\Services\Sites\Sites;

$this->layout('layouts/studio');
?>
<section class="studio-page-header"><div><h1 class="studio-page-title">Sites deste painel</h1><p class="studio-page-description">Todos usam o mesmo painel, a mesma equipe e a mesma biblioteca de fotos. Cada um tem endereço, cor e módulos próprios.</p></div><a class="studio-btn primary" href="<?= url('/painel/site-novo') ?>"><ion-icon name="add-outline"></ion-icon>Novo site</a></section>
<div class="cms-sites"><?php foreach ($sites as $item): ?><article>
    <span class="mk" style="background:<?= $item->color ?>;color:<?= Sites::ink($item->color) ?>" aria-hidden="true"><?= htmlspecialchars(Sites::initials($item->name)) ?></span>
    <div><h2><?= htmlspecialchars($item->name) ?></h2><p><?= htmlspecialchars($item->kind) ?><?= $item->is_main ? ', site principal' : '' ?></p></div>
    <span class="status <?= $item->enabled ? 'post' : 'draft' ?>"><?= $item->enabled ? 'No ar' : 'Fora do ar' ?></span>
    <dl><div><dt>Endereço</dt><dd><?= htmlspecialchars($item->domains ? implode(', ', $item->domains) : ($item->is_main ? 'O da instalação' : 'Ainda sem endereço')) ?></dd></div><div><dt>Módulos ligados</dt><dd><?= $counts[$item->id] ?></dd></div></dl>
    <footer><a class="studio-btn" href="<?= url("/painel/sites/{$item->id}") ?>">Editar</a><button class="studio-btn" type="button" data-post="<?= url('/painel/trocar-site') ?>" data-csrf="<?= csrf_token() ?>" data-site="<?= $item->id ?>" data-back="/painel/modulos">Escolher módulos</button><a class="studio-btn" href="<?= htmlspecialchars(Sites::address($item)) ?>" target="_blank">Ver o site</a></footer>
</article><?php endforeach; ?></div>
