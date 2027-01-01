<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Store;
use Source\Services\Shop\Wheels;

$theme = Store::profile('brand.theme');
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Prévia</title>
<style>:root{<?php foreach ($theme as $name => $value) echo "--{$name}:{$value};"; ?>}<?= Layouts::faces() ?></style><link rel="stylesheet" href="<?= Layouts::asset('css/loja.css') ?>"><?php foreach (Layouts::stylesheets() as $sheet): ?><link rel="stylesheet" href="<?= $sheet ?>"><?php endforeach; ?><link rel="stylesheet" href="<?= Layouts::asset('css/roleta.css') ?>">
<style>body{padding:12px;background:color-mix(in srgb,<?= Wheels::look($wheel)['veil'] ?> 60%,#fff)}.wheel-dialog{position:static;display:block;width:100%;max-width:none;max-height:none;margin:0;box-shadow:none}</style></head>
<body><div class="wheel-dialog" style="<?= htmlspecialchars(Wheels::style($wheel)) ?>"><?php if ($odds): $this->insert('components/wheel/box', ['wheel' => $wheel, 'odds' => $odds]); else: ?><p style="padding:28px;color:var(--muted)">Sem cupom disponível, a loja não mostra nada.</p><?php endif; ?></div></body></html>
