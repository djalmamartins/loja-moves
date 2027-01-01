<?php
require __DIR__ . '/parts.php';
$all = array_filter(\Source\Platform\Content::integrations($site['integracoes']['status']), static fn(array $item): bool => $item['status'] !== 'hidden');
uasort($all, static fn(array $a, array $b): int => [$a['status'] !== 'ready', $a['type'], $a['name']] <=> [$b['status'] !== 'ready', $b['type'], $b['name']]);
$types = array_unique(array_column($all, 'type'));
sort($types);
?>
<header class="intro wrap"><h1><?= $e($site['integracoes']['title']) ?></h1><p class="lead"><?= $e($site['integracoes']['text']) ?></p></header>
<section class="wrap" data-filter>
    <div class="finder" hidden>
        <label class="finder__search"><span class="hide">Buscar integração</span><input type="search" placeholder="Buscar pelo nome" autocomplete="off"></label>
        <fieldset class="chips"><legend class="hide">Tipo</legend><label><input type="radio" name="tipo" value="" checked>Todas</label><?php foreach ($types as $type): ?><label><input type="radio" name="tipo" value="<?= $e($type) ?>"><?= $e($type) ?></label><?php endforeach; ?></fieldset>
    </div>
    <p class="finder__count" aria-live="polite" data-count data-one="integração" data-many="integrações"><?= count($all) ?> integrações</p>
    <ul class="plugs"><?php foreach ($all as $item): ?><li data-group="<?= $e($item['type']) ?>" data-words="<?= $e(mb_strtolower("{$item['name']} {$item['type']} {$item['text']}")) ?>"><h2><?= $e($item['name']) ?></h2><p><?= $e($item['text']) ?></p><span class="plugs__type"><?= $e($item['type']) ?></span><span class="badge badge--<?= $e($item['status']) ?>"><?= \Source\Platform\Content::STATUS[$item['status']] ?></span></li><?php endforeach; ?></ul>
    <div class="none" data-none hidden><h2>Essa ainda não temos</h2><p>Conte qual sistema a sua loja usa.</p><a class="button" href="/comecar">Deixar meu contato</a></div>
    <p class="small plugs__note">“Em testes” quer dizer que a integração está pronta no sistema e ainda passa por conferência com contas reais.</p>
</section>
