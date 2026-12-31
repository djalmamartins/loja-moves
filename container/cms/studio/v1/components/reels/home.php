<?php
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Reels;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$css = dirname(__DIR__, 2) . '/assets/css/reels.css';
$online = count(array_filter($reels, static fn(object $r): bool => $r->status === 'post'));
?>
<link rel="stylesheet" href="<?= themeStudio('/assets/css/reels.css', 'default') . '?v=' . filemtime($css) ?>">
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Reels</h1><p class="studio-page-description">Vídeos em pé que tocam na loja e levam ao produto. Cada seção mostra os <?= HomePage::VIDEOS ?> primeiros publicados.</p></div><a class="studio-btn primary" href="<?= url('/painel/reel') ?>"><ion-icon name="add-outline"></ion-icon>Novo vídeo</a></section>
<?php if ($online && !$atHome): ?><form class="reels-note" method="post" action="<?= url('/painel/reels') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="home"><p><strong>Os vídeos ainda não aparecem na página inicial.</strong> Eles entram na seção de vídeos em pé que ela já tem ou, sem ela, depois da primeira vitrine.</p><button class="studio-btn primary sm">Mostrar na página inicial</button></form><?php endif; ?>
<section class="studio-panel cms-banners reels-list">
    <?php if (!$reels): ?><div class="studio-empty reels-empty"><strong>Nenhum vídeo ainda</strong><p>Envie um vídeo em pé, MP4 ou MOV, de até 100 MB e 3 minutos. Enquanto não houver um publicado, a seção não aparece na loja.</p><a class="studio-btn primary" href="<?= url('/painel/reel') ?>">Enviar o primeiro</a></div>
    <?php else: ?><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Vídeo</th><th>Duração</th><th>Situação</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php foreach ($reels as $n => $reel): $edit = url("/painel/reel/{$reel->id}"); $name = $reel->title !== '' ? $reel->title : ($reel->product_name ?? 'Vídeo sem título'); $on = $reel->status === 'post'; ?><tr>
        <td><a class="reels-item" href="<?= $edit ?>"><span><?php if ($reel->picture !== ''): ?><img src="<?= $e(Site::picture($reel->picture, 108, 192)) ?>" alt=""><?php endif; ?></span><span><strong><?= $e($name) ?></strong><small><?= $e(count($reel->products) > 1 ? count($reel->products) . ' produtos' : ($reel->product_name === null ? 'Sem produto' : ($reel->product ? $reel->product_name : "{$reel->product_name}, fora da loja"))) ?></small></span></a></td>
        <td><?= sprintf('%d:%02d', intdiv((int)$reel->seconds, 60), (int)$reel->seconds % 60) ?></td><td><span class="loja-status <?= $on ? 'active' : '' ?>"><?= $on ? 'Publicado' : 'Rascunho' ?></span></td>
        <td class="studio-table-action"><div class="studio-row-actions"><?php foreach (['up' => ['Subir', $n === 0], 'down' => ['Descer', $n === count($reels) - 1]] as $to => [$move, $edge]): ?><form method="post" action="<?= url('/painel/reels') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="move"><input type="hidden" name="reel_id" value="<?= $reel->id ?>"><button name="to" value="<?= $to ?>" title="<?= $move ?>" aria-label="<?= $move ?> <?= $e($name) ?>" <?= $edge ? 'disabled' : '' ?>><ion-icon name="chevron-<?= $to ?>-outline"></ion-icon></button></form><?php endforeach; ?><form method="post" action="<?= url('/painel/reels') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="reel_id" value="<?= $reel->id ?>"><button name="to" value="<?= $on ? 'draft' : 'post' ?>" title="<?= $on ? 'Tirar da loja' : 'Publicar' ?>" aria-label="<?= $on ? 'Tirar da loja' : 'Publicar' ?>: <?= $e($name) ?>"><ion-icon name="<?= $on ? 'eye-outline' : 'eye-off-outline' ?>"></ion-icon></button></form><a href="<?= $edit ?>" title="Editar" aria-label="Editar <?= $e($name) ?>"><ion-icon name="create-outline"></ion-icon></a></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php if ($reels): ?><p class="cms-hint"><?= count($reels) ?> de <?= Reels::LIMIT ?> vídeos.<?= $atHome ? ' O título e o lugar da seção mudam em <a href="' . url('/painel/site/inicio') . '">Página inicial</a>.' : '' ?></p><?php endif; ?>
<?php if ($reels): ?><section class="studio-panel reels-places"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Mais opções</h2><p>Cada uma só vale se você ligar.</p></div></header>
    <form method="post" action="<?= url('/painel/reels') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="places">
        <label class="studio-check"><input type="checkbox" name="product_page" value="1" <?= Store::enabled('reels.product') ? 'checked' : '' ?>><span>Página do produto<small>Mostra, depois da descrição, os vídeos ligados àquele produto. Produto sem vídeo não muda.</small></span></label>
        <label class="studio-check"><input type="checkbox" name="buy" value="1" <?= Store::enabled('reels.buy') ? 'checked' : '' ?>><span>Comprar dentro do vídeo<small>Na tela cheia, o cliente escolhe cor e tamanho e põe no carrinho sem sair do vídeo. Vale nos layouts que vendem pelo carrinho.</small></span></label>
        <button class="studio-btn primary">Salvar</button></form></section><?php endif; ?>
