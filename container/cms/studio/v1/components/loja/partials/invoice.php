<?php
/** Nota fiscal na tela do pedido: emitida pelo ERP ou registrada à mão. */
use Source\Services\Shop\Erp\Sync;
use Source\Services\Shop\Invoices;

$invoice = Invoices::find((int)$order->id);
$paid = in_array($order->status, ['paid', 'processing', 'shipped', 'delivered'], true);
$connected = Sync::client()->connected();
$link = Sync::find((int)$order->id);
if (!$paid && !$invoice) return;
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url("/painel/loja/pedido/{$order->id}/nota");
$button = static fn(string $action, string $label, string $confirm = '', string $class = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $action . '"><button class="studio-btn ' . $class . '"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
$issues = $connected && !$invoice && $paid && !$order->stock_elsewhere && $link?->status !== 'skipped';
$waiting = $issues && $link?->invoice_id;
?>
<section class="studio-panel" id="nota"><header class="studio-panel-header"><h2 class="studio-panel-title">Nota fiscal</h2><span class="loja-status <?= $invoice ? 'active' : ($connected && $link?->status === 'error' ? 'error' : 'pending') ?>"><?= $invoice ? 'Emitida' : ($waiting ? 'Aguardando autorização' : 'Sem nota') ?></span></header><div class="loja-gap">
    <?php if ($connected && $link?->error && !$invoice): ?><p class="loja-note" style="margin:0"><?= $e($link->error) ?></p><?php endif; ?>
    <?php if ($invoice): ?>
        <dl class="loja-facts"><?php if ($invoice->number): ?><dt>Número</dt><dd><?= $e($invoice->number) ?><?= $invoice->series !== null ? ', série ' . $e($invoice->series) : '' ?></dd><?php endif; ?><?php if ($invoice->access_key): ?><dt>Chave</dt><dd><?= $e($invoice->access_key) ?></dd><?php endif; ?><dt>Origem</dt><dd><?= $e(Sync::PROVIDERS[$invoice->source] ?? 'Registrada no painel') ?></dd></dl>
        <div class="loja-actions"><?php if ($invoice->url): ?><a class="studio-btn" href="<?= $e($invoice->url) ?>" target="_blank" rel="noopener">Abrir DANFE</a><?php endif; ?><?php foreach (['pdf' => 'Baixar DANFE', 'xml' => 'Baixar XML'] as $kind => $label): if (in_array($kind, $invoice->files, true)): ?><a class="studio-btn" href="<?= $post ?>/<?= $kind ?>"><?= $label ?></a><?php endif; endforeach; ?><?= $button('remove', 'Retirar', 'Retirar a nota deste pedido? Isso não cancela a nota na Sefaz.', 'danger') ?></div>
    <?php elseif ($issues): ?>
        <p class="loja-help" style="margin:0">A nota é emitida pela sua conta do Bling, com os dados fiscais cadastrados lá, e vale de verdade.</p>
        <div class="loja-actions"><?= $button('issue', $waiting ? 'Emitir de novo' : 'Emitir nota no Bling', "Emitir a nota fiscal do pedido {$order->number}? Ela é enviada à Sefaz.", 'primary') ?><?php if ($link?->external_id) echo $button('refresh', 'Atualizar situação'); ?><?php if ($link?->status === 'error') echo $button('send', 'Enviar de novo ao Bling'); ?><?php if ($link?->status === 'error' && !$link->external_id) echo $button('skip', 'Já lancei no Bling', 'Marcar que este pedido foi lançado no Bling por você? A loja não envia mais.'); ?></div>
    <?php endif; ?>
    <?php if ($order->stock_elsewhere && !$invoice && $paid): ?><p class="loja-help" style="margin:0">A nota desta venda sai pelo Bling, que também a envia ao canal. Quando for autorizada, aparece aqui sozinha.</p><?php endif; ?>
    <?php if ($paid): ?><details class="loja-details" <?= $invoice || $issues || $order->stock_elsewhere ? '' : 'open' ?>><summary><?= $invoice ? 'Trocar ou completar' : 'Registrar nota feita em outro emissor' ?></summary><form class="loja-gap" method="post" enctype="multipart/form-data" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
        <div class="studio-fields-two"><label class="studio-field studio-label">Número<input class="studio-input" name="number" inputmode="numeric" maxlength="20" value="<?= $e($invoice->number ?? '') ?>"></label><label class="studio-field studio-label">Chave de acesso<input class="studio-input" name="key" maxlength="80" placeholder="44 posições" value="<?= $e($invoice->access_key ?? '') ?>"></label></div>
        <div class="studio-fields-two"><label class="studio-field studio-label">XML da nota<input class="studio-input" type="file" name="xml" accept=".xml"></label><label class="studio-field studio-label">DANFE em PDF<input class="studio-input" type="file" name="pdf" accept=".pdf"></label></div>
        <p class="loja-help" style="margin:0">Com o XML, o número e a chave são preenchidos sozinhos. O cliente baixa os arquivos na página do pedido.</p>
        <div><button class="studio-btn <?= $invoice || $issues ? '' : 'primary' ?>">Guardar nota</button></div></form></details><?php endif; ?>
</div></section>
