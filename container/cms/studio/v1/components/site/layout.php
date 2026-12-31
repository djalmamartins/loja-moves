<?php
$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$layout = $layouts[$slug];
$on = $slug === $active;
?>
<section class="studio-page-header"><div><p class="studio-eyebrow"><a href="<?= url('/painel/site/layouts') ?>">Layouts</a></p><h1 class="studio-page-title"><?= $e($layout['name']) ?></h1><p class="studio-page-description"><?= $on ? 'Este é o layout que está na loja.' : 'Prévia com os seus produtos. A loja só muda quando você publicar.' ?></p></div>
    <div class="studio-page-actions"><a class="studio-btn" href="<?= url('/painel/site/layouts') ?>">Ver outros layouts</a><?php if (!$on): ?><form method="post" action="<?= url('/painel/site/layouts') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="layout" value="<?= $e($slug) ?>"><button class="studio-btn primary" data-confirm-submit="Publicar o layout <?= $e($layout['name']) ?> na loja? Dá para voltar ao atual depois.">Publicar na loja</button></form><?php endif; ?></div></section>
<div class="home-editor__stage layout-stage" data-layout-stage="<?= url("/painel/site/layouts/previa/{$slug}") ?>">
    <div class="home-stage__bar"><div role="group" aria-label="Página da prévia"><?php foreach ($pages as $name => $path): ?><button type="button" data-layout-page="<?= $e($path) ?>" aria-pressed="<?= $path === '/' ? 'true' : 'false' ?>"><?= $e($name) ?></button><?php endforeach; ?></div>
        <div role="group" aria-label="Tamanho da prévia"><button type="button" data-layout-device="1360" aria-pressed="true"><ion-icon name="desktop-outline"></ion-icon>Computador</button><button type="button" data-layout-device="390" aria-pressed="false"><ion-icon name="phone-portrait-outline"></ion-icon>Celular</button></div></div>
    <div class="home-stage__view"><iframe class="is-ready" title="Prévia do layout <?= $e($layout['name']) ?>"></iframe></div>
</div>
