<?php
use Source\Services\Shop\Networks;

$this->layout('layouts/loja');
$whatsapp = Networks::links()['whatsapp'] ?? '';
?>
<div class="wrap page sale-closed"><h1><?= $link->status === 'expired' ? 'Este link venceu' : 'Este link foi cancelado' ?></h1>
<p><?= $link->status === 'expired' ? 'O prazo terminou em ' . date_fmt($link->expires_at, 'd/m \à\s H:i') . '.' : 'A loja encerrou este pedido.' ?> Nada foi cobrado. Peça um link novo na conversa com a loja.</p>
<p class="sale-closed__actions"><?php if ($whatsapp): ?><a class="button" href="<?= htmlspecialchars($whatsapp) ?>" target="_blank" rel="noopener">Falar com a loja</a><?php endif; ?><a class="button button--line" href="<?= url('/loja') ?>">Ver produtos</a></p></div>
