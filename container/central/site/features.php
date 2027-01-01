<?php require __DIR__ . '/parts.php'; ?>
<header class="intro wrap"><h1><?= $e($site['recursos']['title']) ?></h1><p class="lead"><?= $e($site['recursos']['text']) ?></p></header>
<?php foreach ($groups as $group => $items): ?>
<section class="wrap group" id="<?= $anchor($group) ?>"><h2><?= $e($group) ?></h2>
    <dl class="group__items"><?php foreach ($items as $item): ?><div id="<?= $anchor($item['title']) ?>"><dt><?= $e($item['title']) ?></dt><dd><?= $e($item['text']) ?></dd></div><?php endforeach; ?></dl>
</section>
<?php endforeach; ?>
<section class="wrap callout"><div><h2>Falta alguma coisa para a sua loja?</h2><p>Veja o que já se conecta com a Moveshop ou conte do que você precisa.</p></div><div class="actions"><a class="button" href="/integracoes">Ver integrações</a><a class="button primary" href="/comecar"><?= $e($site['inicio']['button']) ?></a></div></section>
