<?php require __DIR__ . '/parts.php'; $kinds = array_unique(array_column($models, 'group')); $chosen = in_array($_GET['ramo'] ?? '', $kinds, true) ? $_GET['ramo'] : ''; ?>
<header class="intro wrap"><h1><?= $e($site['layouts']['title']) ?></h1><p class="lead"><?= $e($site['layouts']['text']) ?></p></header>
<section class="wrap" data-filter>
    <div class="finder" hidden>
        <label class="finder__search"><span class="hide">Buscar pelo que você vende</span><input type="search" placeholder="Pizza, pneus, livros..." autocomplete="off"></label>
        <fieldset class="chips"><legend class="hide">Ramo</legend><label><input type="radio" name="ramo" value="" <?= $chosen === '' ? 'checked' : '' ?>>Todos</label><?php foreach ($kinds as $kind): ?><label><input type="radio" name="ramo" value="<?= $e($kind) ?>" <?= $chosen === $kind ? 'checked' : '' ?>><?= $e($kind) ?></label><?php endforeach; ?></fieldset>
    </div>
    <p class="finder__count" aria-live="polite" data-count data-one="layout" data-many="layouts"><?= count($models) ?> layouts</p>
    <ul class="looks"><?php foreach ($models as $slug => $model): echo $card($slug, $model); endforeach; ?></ul>
    <div class="none" data-none hidden><h2>Ainda não temos um layout só para isso</h2><p>Comece por um parecido e troque cores, textos e categorias, ou conte o que você vende.</p><a class="button" href="/comecar">Contar o que eu vendo</a></div>
</section>
