<?php
/** Campanha. Feito em tabelas e com estilo em cada parte, porque muitos programas de e-mail ignoram o resto. */
use Source\Services\Shop\Money;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
use Source\Services\Shop\Wholesale;

$e = static fn($v): string => htmlspecialchars((string)$v);
$color = Store::profile('brand.theme.primary');
$ink = Site::ink($color);
$hidden = Wholesale::hidden();
$picture = static fn(string $path, int $w, int $h): string => $e(Site::picture($path, $w, $h));
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $e($subject) ?></title></head><body style="margin:0;background:#f3f4f6;font-family:Arial,sans-serif;color:#1a1c20">
<?php if ($c->preheader !== ''): ?><div style="display:none;max-height:0;overflow:hidden"><?= $e($c->preheader) ?></div><?php endif; ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px"><table role="presentation" width="100%" style="max-width:600px;background:#ffffff" cellpadding="0" cellspacing="0">
<tr><td style="padding:20px 28px;background:<?= $color ?>;color:<?= $ink ?>;font-size:18px;font-weight:bold"><?= $e(CONF_SITE_NAME) ?></td></tr>
<?php if ($c->image !== ''): $image = '<img src="' . $picture($c->image, 1200, 600) . '" width="600" alt="' . $e($c->title) . '" style="display:block;width:100%;height:auto;border:0">'; ?><tr><td><?= Site::href($c->link) !== null ? '<a href="' . $e($link($c->link)) . '">' . $image . '</a>' : $image ?></td></tr><?php endif; ?>
<?php if ($c->title !== '' || $c->text !== '' || $coupon || $c->button !== ''): ?><tr><td style="padding:28px"><?php if ($c->title !== ''): ?><h1 style="margin:0;font-size:24px;line-height:1.25"><?= $e($c->title) ?></h1><?php endif; ?>
<?php if ($c->text !== ''): ?><p style="margin:12px 0 0;font-size:16px;line-height:1.5"><?= nl2br($e($c->text)) ?></p><?php endif; ?>
<?php if ($coupon): ?><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px"><tr><td align="center" style="padding:16px;border:2px dashed <?= $color ?>"><span style="font-size:14px;color:#5b6068"><?= $personal ? 'Seu cupom' : 'Use o cupom' ?></span><br><strong style="font-size:22px;letter-spacing:1px"><?= $e($coupon->code) ?></strong><br><span style="font-size:13px;color:#5b6068"><?= $e(implode(' ', array_filter([$coupon->ends_at ? 'Vale até ' . date_fmt($coupon->ends_at, 'd/m/Y') . '.' : '', Money::cents($coupon->min_subtotal) ? 'Compra mínima de ' . Money::format(Money::cents($coupon->min_subtotal)) . '.' : '', $personal ? 'Use na compra este mesmo e-mail.' : '']))) ?></span></td></tr></table><?php endif; ?>
<?php if ($c->button !== '' && Site::href($c->link) !== null): ?><p style="margin:24px 0 0"><a href="<?= $e($link($c->link)) ?>" style="display:inline-block;padding:14px 24px;background:<?= $color ?>;color:<?= $ink ?>;font-weight:bold;text-decoration:none"><?= $e($c->button) ?></a></p><?php endif; ?></td></tr><?php endif; ?>
<?php if ($products): ?><tr><td style="padding:0 20px 20px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><?php foreach (array_chunk($products, 2) as $pair): ?><tr><?php foreach ($pair as $p): ?><td width="50%" valign="top" style="padding:8px"><a href="<?= $e($link('/produto/' . $p->slug)) ?>" style="color:#1a1c20;text-decoration:none"><?php if ($p->image): ?><img src="<?= $picture($p->image, 520, 520) ?>" width="264" alt="" style="display:block;width:100%;height:auto;border:0"><?php endif; ?><span style="display:block;margin-top:10px;font-size:15px;line-height:1.35"><?= $e($p->name) ?></span><?php if (!$hidden): ?><strong style="display:block;margin-top:4px;font-size:16px"><?= $p->price_min !== $p->price_max ? 'A partir de ' : '' ?><?= Money::format(Money::cents($p->price_min)) ?></strong><?php endif; ?></a></td><?php endforeach; ?></tr><?php endforeach; ?></table></td></tr><?php endif; ?>
<tr><td style="padding:20px 28px;border-top:1px solid #e3e5e8;color:#5b6068;font-size:13px;line-height:1.5"><?php if ($footer): ?><p style="margin:0 0 10px"><?= nl2br($e($footer)) ?></p><?php endif; ?><p style="margin:0"><?= $e($company !== '' ? $company : CONF_SITE_NAME) ?>. Você recebeu este e-mail porque autorizou ofertas e novidades da loja. <a href="<?= $e($exit) ?>" style="color:#5b6068">Não quero mais receber</a>.</p></td></tr></table></td></tr></table></body></html>
