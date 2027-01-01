<?php
/** Trocas e devoluções na página do pedido: o que está em andamento e o caminho para pedir outra. */
use Source\Services\Shop\Channels;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Returns;

$returns = Returns::of((int)$order->id);
$why = Returns::blocked($order);
$sent = !$order->voucher && in_array($order->status, ['shipped', 'delivered'], true);
if (!$returns && ($why !== null && (!$sent || !in_array($order->channel, Channels::OWN, true)))) return;
$e = static fn($v): string => htmlspecialchars((string)$v);
$loose = Credits::unclaimed((int)$order->id);
$next = [
    'requested' => 'A loja recebeu seu pedido e vai responder por e-mail.', 'approved' => 'Aprovada. Embale a peça, ponha um papel com o número acima e envie assim:', 'posted' => 'A peça está a caminho da loja. Avisamos quando chegar.',
    'received' => 'A peça chegou. A loja está conferindo e vai concluir.', 'done' => '', 'refused' => 'A loja não aceitou este pedido.', 'cancelled' => 'Este pedido foi cancelado.',
];
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/troca.css') ?>">
<section id="trocas" class="exchanges"><h2><?= $order->voucher ? 'Desistência' : 'Trocas e devoluções' ?></h2>
<?php if (($_GET['pedida'] ?? '') === '1' && $returns): ?><p class="notice">Pedido enviado. Mandamos a confirmação para o seu e-mail.</p><?php endif; ?>
<?php foreach ($returns as $return): $items = Returns::items((int)$return->id); $post = "{$base}/troca/{$return->id}"; $open = in_array($return->status, Returns::OPEN, true); ?><article class="exchange-card">
    <header><strong><?= $e($return->number) ?></strong><span><?= Returns::LABELS[$return->status] ?></span></header>
    <ul class="mini"><?php foreach ($items as $item): ?><li><span><?= (int)$item->quantity ?>× <?= $e($item->name) ?><small><?= $e($item->options_label) ?><?= $item->swap_label ? ', trocar por ' . $e($item->swap_label) : '' ?></small></span><span><?= $item->gift ? 'Brinde' : ($return->resolution === 'exchange' ? 'Troca' : Money::format(Money::cents($item->money) + Money::cents($item->credit))) ?></span></li><?php endforeach; ?>
        <?php if ((float)$return->shipping): ?><li><span>Frete da entrega</span><span><?= Money::format(Money::cents($return->shipping)) ?></span></li><?php endif; ?></ul>
    <?php if ($return->resolution !== 'exchange' && $open): ?><p><?= Returns::RESOLUTIONS[$return->resolution] ?>: <strong><?= Money::format(Returns::total($return)) ?></strong><?php if ((float)$return->credit): ?>, e <?= Money::format(Money::cents($return->credit)) ?> voltam para o seu saldo<?php endif; ?>.</p><?php endif; ?>
    <?php if ($next[$return->status] !== ''): ?><p><?= $next[$return->status] ?></p><?php endif; ?>
    <?php foreach ($return->status === 'approved' ? Returns::how($return) : ($return->status === 'done' ? Returns::outcome($return) : array_filter([$return->refusal])) as $text): ?><p><?= nl2br($e($text)) ?></p><?php endforeach; ?>
    <?php if ($return->status === 'approved'): ?><form class="inline" action="<?= $post ?>" method="post" data-ajax><?= csrf_input() ?><input type="hidden" name="action" value="posted"><input name="tracking_code" maxlength="80" aria-label="Código de rastreio, se tiver" placeholder="Código de rastreio, se tiver"><button class="button button--line">Já enviei</button></form><?php endif; ?>
    <?php if (in_array($return->status, ['requested', 'approved'], true)): ?><form action="<?= $post ?>" method="post" data-ajax><?= csrf_input() ?><input type="hidden" name="action" value="cancel"><button class="link">Não quero mais trocar</button></form><?php endif; ?>
</article><?php endforeach; ?>
<?php if ($loose): ?><div class="exchange-card"><p>Você tem um vale de <strong><?= Money::format($loose) ?></strong> desta compra. Ele precisa ficar numa conta para ser usado.</p><?php if ($customer): ?><form action="<?= $base ?>/vale" method="post" data-ajax><?= csrf_input() ?><button class="button button--line">Guardar na minha conta</button></form><?php elseif ($canRegister): ?><p><a href="#conta">Crie sua conta aqui embaixo</a>, falta só a senha.</p><?php else: ?><p><a href="<?= url('/conta/entrar') ?>">Entre na sua conta</a> e volte a esta página.</p><?php endif; ?></div><?php endif; ?>
<?php if ($why === null): ?><?php if (!$returns): ?><p><?= $sent ? 'Não serviu, veio com defeito ou mudou de ideia? Peça por aqui e acompanhe cada etapa.' : ($order->voucher ? 'Mudou de ideia? O vale ainda não foi usado, e você pode receber o dinheiro de volta.' : 'Mudou de ideia? O pedido ainda não saiu, e você pode desistir da compra.') ?></p><?php endif; ?><a class="button button--line" href="<?= $base ?>/troca"><?= $sent ? 'Trocar ou devolver' : 'Desistir da compra' ?></a>
<?php elseif (!$returns): ?><p><?= $e($why) ?></p><?php endif; ?></section>
