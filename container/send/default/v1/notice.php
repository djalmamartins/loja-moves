<?php
use Source\Services\Shop\Store;

$e = static fn($v): string => htmlspecialchars((string)$v);
$color = Store::profile('brand.theme.primary');
?>
<!doctype html><html lang="pt-BR"><body style="margin:0;background:#f4f2f6;font-family:Arial,sans-serif;color:#1a1022"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px"><table role="presentation" width="100%" style="max-width:560px;background:#fff" cellpadding="0" cellspacing="0">
<tr><td style="padding:20px 28px;background:<?= $color ?>;color:#fff;font-size:18px;font-weight:bold"><?= $e(CONF_SITE_NAME) ?></td></tr>
<tr><td style="padding:28px"><h1 style="margin:0 0 12px;font-size:24px"><?= $e($title) ?></h1><p style="font-size:16px;line-height:1.5"><?= nl2br($e($text)) ?></p>
<?php if ($items): ?><table width="100%" cellpadding="0" cellspacing="0" style="font-size:15px"><?php foreach ($items as $item): ?><tr><td style="padding:8px 0;border-bottom:1px solid #e6e1ea"><?= $e($item->name) ?> <span style="color:#695f72"><?= $e($item->detail) ?></span></td></tr><?php endforeach; ?></table><?php endif; ?>
<p style="margin:26px 0"><a href="<?= $e($link) ?>" style="display:inline-block;padding:14px 24px;background:<?= $color ?>;color:#fff;font-weight:bold;text-decoration:none"><?= $e($button) ?></a></p>
<?php if ($footer): ?><p style="color:#695f72;font-size:13px;line-height:1.5"><?= nl2br($e($footer)) ?></p><?php endif; ?>
<?php if ($optoutLink): ?><p style="color:#695f72;font-size:13px">Não quer mais este tipo de e-mail? <a href="<?= $e($optoutLink) ?>" style="color:#695f72">Pare de receber</a>.</p><?php endif; ?></td></tr></table></td></tr></table></body></html>
