<?php require __DIR__ . '/parts.php'; ?>
<header class="intro wrap"><h1><?= $e($site['portfolio']['title']) ?></h1><p class="lead"><?= $e($site['portfolio']['text']) ?></p></header>
<section class="wrap" aria-label="Lojas"><ul class="works"><?php foreach ($site['portfolio']['items'] as $item): echo $work($item); endforeach; ?></ul></section>
<section class="end"><div class="wrap end__in">
    <h2><?= $e($site['inicio']['end_title']) ?></h2><p><?= $e($site['inicio']['end_text']) ?></p>
    <div class="actions"><a class="button light big" href="/comecar"><?= $e($site['inicio']['button']) ?></a><a class="more" href="/layouts">Ver os layouts <?= $arrow ?></a></div>
</div></section>
