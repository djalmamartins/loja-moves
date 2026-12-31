<?php
$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$card = static fn(string $icon, string $title, string $text, string $href, bool $out): string => '<a class="cms-support__card" href="' . $e($href) . '"' . ($out ? ' target="_blank" rel="noopener"' : '') . '><i><ion-icon name="' . $icon . '"></ion-icon></i><span><strong>' . $e($title) . '</strong><small>' . $e($text) . '</small></span></a>';
?>
<section class="studio-page-header"><div><h1 class="studio-page-title">Atendimento</h1><p class="studio-page-description">Ajuda para usar o <?= $e(cms('name')) ?>.</p></div></section>
<div class="cms-support">
    <?php foreach ($groups as $title => $cards): ?><section><h2><?= $e($title) ?></h2><?php foreach ($cards as $item) echo $card($item['icon'], $item['title'], $item['text'], $item['href'], str_starts_with($item['href'], 'https://')); ?></section><?php endforeach; ?>
    <section><h2>Sobre o painel</h2><?= $card('layers-outline', 'Versões', 'O que mudou em cada atualização', url('/painel/versions'), false) ?><?= $card('globe-outline', cms('maker'), 'Conheça quem faz o painel', cms('maker_url'), true) ?></section>
</div>
