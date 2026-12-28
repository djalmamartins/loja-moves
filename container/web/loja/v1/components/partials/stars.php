<?php $rate = number_format($average, $average == (int)$average ? 0 : 1, ',', ''); ?>
<span class="rating"><span class="stars" role="img" aria-label="Nota <?= $rate ?> de 5" style="--rate:<?= round($average * 20) ?>%"></span><?php if ($count): ?><span><?= $rate ?> <small>(<?= $count ?>)</small></span><?php endif; ?></span>
