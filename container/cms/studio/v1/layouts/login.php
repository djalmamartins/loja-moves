<!doctype html>
<html lang="pt-BR" style="--cms-accent:<?= cms('panel_accent') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= $head ?>
    <link rel="stylesheet" href="<?= themeStudio('/assets/studio.min.css', 'default') . '?v=' . filemtime(dirname(__DIR__) . '/assets/studio.min.css') ?>">
    <link rel="icon" href="<?= themeStudio('/assets/images/' . cms('symbol'), 'default') ?>">
</head>
<body class="cms-login-body">
<div class="ajax_load"><div class="ajax_load_box"><div class="ajax_load_box_circle"></div><p class="ajax_load_box_title">Entrando...</p></div></div>
<?= $this->section('content') ?>
<script src="<?= themeStudio('/assets/js/login.js', 'default') ?>"></script>
</body>
</html>
