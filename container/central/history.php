<?php use Source\Platform\Console; ?>
<header class="page__head"><div><h1>Histórico</h1><p>As últimas 100 mudanças em todas as lojas e no site.</p></div></header>
<section class="card">
    <?php if (!$events): ?><p class="empty">Nada mudou ainda.</p><?php else: ?>
    <table class="table table--wide"><thead><tr><th>Onde</th><th>O que mudou</th><th>Detalhe</th><th>Quem</th><th>Quando</th></tr></thead><tbody>
    <?php foreach ($events as $event): ?><tr><td><?php if ($event->slug): ?><a href="/loja/<?= $e($event->slug) ?>"><strong><?= $e($event->name) ?></strong></a><?php else: ?><a href="/site/versoes"><strong><?= $e($event->name) ?></strong></a><?php endif; ?></td><td data-label="Mudança"><?= $e($event->event === 'site' ? 'Site atualizado' : Console::EVENTS[$event->event] ?? $event->event) ?></td><td data-label="Detalhe"><?= $soft($event->detail ?: 'Sem detalhe') ?></td><td data-label="Quem"><?= $soft($event->actor ?: 'Não registrado') ?></td><td class="nowrap" data-label="Quando"><?= $date($event->created_at, 'd/m/Y H:i') ?></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
</section>
