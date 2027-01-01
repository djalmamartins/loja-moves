<?php
/** Nota fiscal na página do pedido. */
use Source\Services\Shop\Invoices;

$invoice = Invoices::find((int)$order->id);
if (!$invoice) return;
?>
<section><h2>Nota fiscal</h2><?php if ($invoice->number): ?><p>Número <strong><?= htmlspecialchars($invoice->number) ?></strong></p><?php endif; ?><?php if ($invoice->access_key): ?><p class="hint" style="overflow-wrap:anywhere">Chave <?= htmlspecialchars($invoice->access_key) ?></p><?php endif; ?><?php if (in_array('pdf', $invoice->files, true)): ?><a class="button button--line" href="<?= $base ?>/nota/pdf">Baixar nota</a><?php elseif ($invoice->url): ?><a class="button button--line" href="<?= htmlspecialchars($invoice->url) ?>" rel="noopener noreferrer" target="_blank">Ver nota</a><?php endif; ?><?php if (in_array('xml', $invoice->files, true)): ?> <a class="button button--line" href="<?= $base ?>/nota/xml">Baixar XML</a><?php endif; ?></section>
