<?php require __DIR__ . '/site-tabs.php'; ?>
<section class="card">
    <?php if (!$versions): ?><p class="empty">Ninguém mudou o site ainda. A primeira gravação aparece aqui.</p><?php else: ?>
    <table class="table"><thead><tr><th>O que mudou</th><th>Quem</th><th>Quando</th><th></th></tr></thead><tbody>
    <?php foreach ($versions as $i => $item): ?><tr><td><strong><?= $e($item->summary) ?></strong></td><td data-label="Quem"><?= $soft($item->actor) ?></td><td class="nowrap" data-label="Quando"><?= $date($item->created_at, 'd/m/Y H:i') ?></td><td class="table__go"><?php if ($i === 0): ?><span class="status active">No site</span><?php else: ?><form method="post" action="/site/versoes"><?= $csrf ?><button class="button" name="version" value="<?= (int)$item->id ?>" data-ask="O site volta a ser o de <?= $date($item->created_at, 'd/m H:i') ?>. Continuar?">Voltar para esta</button></form><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
</section>
