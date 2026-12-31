<?php
use Source\Services\Shop\Site;
?>
<?php if ($s['text'] !== ''): ?><section class="manifesto"><div class="wrap"><h2><?= $e($s['title']) ?></h2><div><p><?= $e($s['text']) ?></p><?php if ($s['button'] !== '' && ($to = Site::href($s['link']))): ?><a class="button button--accent" href="<?= $e($to) ?>"><?= $e($s['button']) ?></a><?php endif; ?></div></div></section><?php endif; ?>
