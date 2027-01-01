<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Store;

$theme = Store::profile('brand.theme');
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Prévia</title>
<style>:root{<?php foreach ($theme as $name => $value) echo "--{$name}:{$value};"; ?>}<?= Layouts::faces() ?></style><link rel="stylesheet" href="<?= Layouts::asset('css/loja.css') ?>"><?php foreach (Layouts::stylesheets() as $sheet): ?><link rel="stylesheet" href="<?= $sheet ?>"><?php endforeach; ?><link rel="stylesheet" href="<?= Layouts::asset('css/roleta.css') ?>">
<style>body{padding:0;background:var(--paper)}.wheel-dialog{position:static;display:block;width:100%;max-width:none;max-height:none;margin:0;box-shadow:none;border-radius:0}</style></head>
<body><div class="wheel-dialog"><?php if ($odds): $this->insert('components/wheel/box', ['wheel' => $wheel, 'odds' => $odds]); else: ?><p style="padding:28px;color:var(--muted)">Sem prêmio disponível, a loja não mostra nada.</p><?php endif; ?></div></body></html>
