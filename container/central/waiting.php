<?php /** Pedidos que ainda não terminaram. Usado na lista e na ficha da loja. */
if ($requests): ?>
<section class="card" data-progress="<?= $e($mark) ?>" data-shop="<?= $e($shop->slug ?? '') ?>">
    <header class="card__head"><h2>Em andamento</h2></header>
    <?php if ($late): ?><p class="notice error">Os pedidos estão parados. No servidor, deixe rodando: <code>php service/commands/moveshop.php atender --loop</code></p><?php endif; ?>
    <ul class="requests">
        <?php foreach ($requests as $request): [$label, $tone] = ['pending' => ['Na fila', 'pending'], 'running' => ['Fazendo', 'busy'], 'failed' => ['Não deu certo', 'error']][$request->status]; ?>
        <li><p><strong><?= $e($request->title) ?></strong><small><?= $e($request->message ?: 'Pedido às ' . $date($request->created_at, 'H:i')) ?></small></p>
            <span class="status <?= $tone ?>"><?= $label ?></span>
            <form method="post" action="/"><?= $csrf ?><input type="hidden" name="request" value="<?= (int)$request->id ?>"><?php if ($request->status === 'failed'): ?><button class="button" name="action" value="retry">Tentar de novo</button><?php endif; ?><?php if ($request->status !== 'running'): ?><button class="button" name="action" value="discard">Descartar</button><?php endif; ?></form></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
