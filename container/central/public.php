<?php
/** Moldura da página de cadastro do lojista. */
$images = '/container/cms/studio/v1/assets/images/';
[$before, $after] = array_pad(explode($cms['name_accent'], $cms['name'], 2), 2, '');
?>
<!doctype html>
<html lang="pt-BR" style="--accent:<?= $e($cms['panel_accent']) ?>;--canvas:<?= $e($cms['panel_canvas']) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> | <?= $e($cms['name']) ?></title>
    <link rel="icon" href="<?= $images . $e($cms['symbol']) ?>">
    <link rel="stylesheet" href="<?= $file('/container/central/assets/central.css') ?>">
    <script src="<?= $file('/container/central/assets/signup.js') ?>" defer></script>
</head>
<body class="open">
<header class="open__bar"><a class="brand" href="/"><img src="<?= $images . $e($cms['symbol']) ?>" alt="" width="34" height="34"><strong><?= $e($before) ?><b><?= $e($cms['name_accent']) ?></b><?= $e($after) ?></strong></a></header>
<main class="open__page <?= $wide ? 'open__page--wide' : '' ?>"><?= $content ?></main>
</body>
</html>
