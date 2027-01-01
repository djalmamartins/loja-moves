<?php
/** Quanto a loja ocupa no servidor e como liberar ou contratar mais. */
use Source\Platform\Disk;

$this->layout('layouts/studio');
$percent = $limit === null ? null : Disk::percent($disk['used'], $limit);
$left = $limit === null ? null : max(0, $limit - $disk['used']);
$parts = ['photos' => ['Fotos e banners', $user->can('media.manage') ? ['/painel/media?sort=largest&usage=free', 'Ver imagens sem uso'] : null], 'videos' => ['Vídeos', $user->can('slides.manage') ? ['/painel/reels', 'Ver os Reels'] : null], 'files' => ['Outros arquivos', null]];
$whole = max(1, $limit ?? $disk['used'], $disk['used']);
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Espaço em disco</h1><p class="studio-page-description">Quanto as fotos, os banners e os vídeos da loja ocupam.</p></div><?php if ($limit !== null): ?><a class="studio-btn primary" href="<?= url($buy ? '/painel/mensalidade' : '/painel/atendimento') ?>"><?= $buy ? 'Contratar mais espaço' : 'Pedir mais espaço' ?></a><?php endif; ?></section>
<section class="studio-panel space">
    <p class="space-total"><strong><?= Disk::size($disk['used']) ?></strong> <?= $limit === null ? 'em uso' : 'de ' . Disk::size($limit) . ' em uso' ?></p>
    <div class="space-bar" role="img" aria-label="<?= $percent === null ? Disk::size($disk['used']) . ' em uso' : "{$percent}% do espaço em uso" ?>"><?php foreach ($parts as $key => $part): if ($disk[$key]): ?><i class="<?= $key ?>" style="width:<?= round($disk[$key] * 100 / $whole, 2) ?>%"></i><?php endif; endforeach; ?></div>
    <p class="space-state <?= $percent !== null && $percent >= Disk::NEAR ? 'near' : '' ?>"><?php
        if ($limit === null): echo 'Esta loja não tem limite de espaço.';
        elseif (!$left): echo 'O espaço acabou. A loja continua vendendo, e nada é apagado, mas ela só recebe arquivos novos depois que você liberar ou contratar espaço.';
        else: echo 'Ainda cabem ' . Disk::size($left) . '. Quando acabar, a loja continua vendendo, mas não recebe arquivos novos.'; endif; ?></p>
    <ul class="space-parts"><?php foreach ($parts as $key => [$label, $link]): ?><li><i class="<?= $key ?>"></i><span><?= $label ?></span><strong><?= Disk::size($disk[$key]) ?></strong><?php if ($link && $disk[$key]): ?><a href="<?= url($link[0]) ?>"><?= $link[1] ?></a><?php else: ?><em></em><?php endif; ?></li><?php endforeach; ?></ul>
</section>
<p class="cms-hint">Os tamanhos menores que a loja cria de cada foto, para abrir mais rápido, não contam.</p>
