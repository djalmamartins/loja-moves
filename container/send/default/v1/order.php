<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Store;

$e = static fn($v): string => htmlspecialchars((string)$v);
$color = Store::profile('brand.theme.primary');
$pickup = $order->shipping_provider === 'retirada';
[$title, $text] = [
    'created' => ['Recebemos seu pedido', 'Assim que o pagamento for confirmado, começamos a separar. Se ainda não pagou, use o botão abaixo até ' . date_fmt($order->expires_at, 'd/m \à\s H:i') . '.'],
    'paid' => ['Pagamento confirmado', 'Já estamos separando suas peças. O próximo aviso traz o envio.'],
    'shipped' => $pickup ? ['Pronto para retirar', 'Leve um documento com foto e o número do pedido.'] : ['Seu pedido foi enviado', $order->tracking_code ? 'Código de rastreio: ' . $order->tracking_code : 'A entrega já está com a transportadora.'],
    'cancelled' => ['Pedido cancelado', 'Nada foi cobrado. Se ainda quiser as peças, é só fazer um novo pedido.'],
    'refunded' => ['Reembolso registrado', 'O prazo para o valor aparecer depende do meio de pagamento usado.'],
][$moment];
?>
<!doctype html><html lang="pt-BR"><body style="margin:0;background:#f4f2f6;font-family:Arial,sans-serif;color:#1a1022"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px"><table role="presentation" width="100%" style="max-width:560px;background:#fff" cellpadding="0" cellspacing="0">
<tr><td style="padding:20px 28px;background:<?= $color ?>;color:#fff;font-size:18px;font-weight:bold"><?= $e(CONF_SITE_NAME) ?></td></tr>
<tr><td style="padding:28px"><h1 style="margin:0 0 12px;font-size:24px"><?= $e($title) ?></h1><p style="font-size:16px;line-height:1.5">Olá, <?= $e(explode(' ', $order->customer_name)[0]) ?>. <?= $e($text) ?></p>
<p style="font-size:16px">Pedido <strong><?= $e($order->number) ?></strong></p><table width="100%" cellpadding="0" cellspacing="0" style="font-size:15px"><?php foreach ($items as $item): ?><tr><td style="padding:8px 0;border-bottom:1px solid #e6e1ea"><?= (int)$item->quantity ?>x <?= $e($item->name) ?> <span style="color:#695f72"><?= $e($item->options_label) ?></span></td><td align="right" style="padding:8px 0;border-bottom:1px solid #e6e1ea"><?= $item->gift ? 'Brinde' : Money::format(Money::cents($item->total)) ?></td></tr><?php endforeach; ?>
<?php foreach (Orders::discounts($order) as $label => $cents): ?><tr><td style="padding:8px 0"><?= $e($label) ?></td><td align="right">-<?= Money::format($cents) ?></td></tr><?php endforeach; ?><tr><td style="padding:8px 0">Entrega</td><td align="right"><?= Money::format(Money::cents($order->shipping)) ?></td></tr><tr><td style="padding:8px 0;font-weight:bold">Total</td><td align="right" style="font-weight:bold"><?= Money::format(Money::cents($order->total)) ?></td></tr><?php if ($moment === 'created' && (float)$order->pix_offer): ?><tr><td style="padding:4px 0">Pagando no Pix</td><td align="right"><?= Money::format(Money::cents($order->total) - Money::cents($order->pix_offer)) ?></td></tr><?php endif; ?></table>
<p style="margin:26px 0"><a href="<?= $e($link) ?>" style="display:inline-block;padding:14px 24px;background:<?= $color ?>;color:#fff;font-weight:bold;text-decoration:none"><?= $moment === 'created' ? 'Pagar ou acompanhar' : 'Ver pedido' ?></a></p><p style="color:#695f72;font-size:13px">Este link abre seu pedido sem senha. Não compartilhe.</p></td></tr></table></td></tr></table></body></html>
