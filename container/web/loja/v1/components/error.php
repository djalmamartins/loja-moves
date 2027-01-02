<?php
$this->layout('layouts/loja');
$shop = \Source\Services\Sites\Modules::on('produtos');
[$title, $text, $link, $label] = match (true) {
    $status === 404 => ['Não achamos esta página', $shop ? 'O endereço mudou ou o produto saiu da loja.' : 'O endereço mudou ou a página saiu do ar.', $shop ? '/loja' : '/', $shop ? 'Ver produtos' : 'Voltar ao início'],
    $status === 503 => ['Estamos preparando este site', 'Volte em breve.', '', ''],
    default => ['Algo deu errado do nosso lado', 'Tente de novo em alguns minutos.' . ($shop ? ' Se você estava comprando, seu pedido não foi perdido.' : ''), '/', 'Voltar ao início'],
}; ?>
<div class="wrap page empty"><h1><?= $title ?></h1><p><?= $text ?></p><?php if ($link): ?><a class="button" href="<?= url($link) ?>"><?= $label ?></a><?php endif; ?></div>
