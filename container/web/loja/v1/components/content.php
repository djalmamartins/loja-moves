<?php $this->layout('layouts/loja'); ?>
<article class="wrap page page--text"><h1><?= htmlspecialchars($title) ?></h1><?php if (!empty($cover)): ?><img src="<?= image($cover, 1200, 630) ?>" alt="" width="1200" height="630" fetchpriority="high"><?php endif; ?><div class="rich"><?= $content ?></div></article>
