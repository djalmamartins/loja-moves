<?php $this->layout('layouts/loja'); ?>
<div class="wrap page page--text"><h1>Ajuda</h1><?php foreach ($questions as $question): ?><details class="fold"><summary><?= htmlspecialchars($question->question) ?></summary><div class="rich"><?= $question->response ?></div></details><?php endforeach; ?><p><a class="button button--line" href="<?= url('/rastrear') ?>">Acompanhar um pedido</a></p></div>
