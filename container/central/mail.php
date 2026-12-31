<?php /** E-mail da Moveshop para o lojista. Recebe $cms, $subject, $text, $button e $link de Mailer. */
$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES); ?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title><?= $e($subject) ?></title></head>
<body style="margin:0;padding:24px;background:<?= $e($cms['panel_canvas']) ?>;color:#1b2333;font:16px/1.5 Arial,sans-serif">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;background:#ffffff;border:1px solid #dfe3ea;border-radius:12px"><tr><td style="padding:32px">
<p style="margin:0 0 20px;color:<?= $e($cms['panel_accent']) ?>;font-weight:bold"><?= $e($cms['name']) ?></p>
<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3"><?= $e($subject) ?></h1>
<?php foreach ($text as $paragraph): ?><p style="margin:0 0 16px"><?= $e($paragraph) ?></p>
<?php endforeach; if ($button !== ''): ?><p style="margin:24px 0"><a href="<?= $e($link) ?>" style="display:inline-block;padding:12px 20px;background:<?= $e($cms['panel_accent']) ?>;border-radius:8px;color:#ffffff;font-weight:bold;text-decoration:none"><?= $e($button) ?></a></p>
<p style="margin:0;color:#566072;font-size:13px;word-break:break-all">Se o botão não abrir, copie este endereço: <?= $e($link) ?></p><?php endif; ?>
</td></tr></table></td></tr></table></body></html>
