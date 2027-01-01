<?php /** Aviso da plataforma, fora de qualquer loja. Recebe $title e $text de Gate::stop(). */ ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= htmlspecialchars($title) ?></title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#eef0f4;color:#1b2333;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
        main{width:100%;max-width:440px;padding:40px 32px;background:#fff;border:1px solid #dfe3ea;border-radius:12px;text-align:center}
        img{display:block;width:48px;height:48px;margin:0 auto 24px}
        h1{margin:0 0 8px;font-size:24px;line-height:1.25}
        p{margin:0;color:#566072}
    </style>
</head>
<body>
<main>
    <img src="<?= htmlspecialchars((require dirname(__DIR__, 2) . '/config/cms.php')['icon']) ?>" alt="Moveshop" width="48" height="48">
    <h1><?= htmlspecialchars($title) ?></h1>
    <p><?= htmlspecialchars($text) ?></p>
</main>
</body>
</html>
