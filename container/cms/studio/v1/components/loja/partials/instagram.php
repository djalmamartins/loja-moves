<?php
/** Conta do Instagram, em Redes e anúncios. $instagram vem de Instagram::status(). */
use Source\Services\Shop\Site;

$post = url('/painel/loja/instagram');
$button = static fn(string $action, string $label, string $confirm = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $action . '"><button class="studio-btn"' . ($confirm ? ' data-confirm-submit="' . $confirm . '"' : '') . '>' . $label . '</button></form>';
?>
<section class="studio-panel" id="instagram"><header class="studio-panel-header"><h2 class="studio-panel-title">Fotos do Instagram</h2><?php if ($instagram['connected']): ?><span class="loja-status <?= $instagram['error'] ? 'pending' : 'active' ?>">Conectado como @<?= $e($instagram['username']) ?></span><?php endif; ?></header><div class="loja-gap">
    <?php if ($instagram['error']): ?><p class="loja-note" style="margin:0"><?= $e($instagram['error']) ?></p><?php endif; ?>
    <?php if (!$instagram['connected']): ?>
        <p class="loja-help" style="margin:0">Com a conta conectada, as últimas publicações entram sozinhas na seção <strong>Instagram e fotos</strong> da página inicial. A conta precisa ser profissional: comercial ou de criador.</p>
        <?php if ($instagram['configured']): ?><div class="loja-actions"><a class="studio-btn primary" href="<?= url('/painel/loja/instagram/conectar') ?>">Conectar Instagram</a></div>
        <?php else: ?><p class="loja-help" style="margin:0">A conexão ainda não foi ligada pela Moves. Enquanto isso, preencha o arroba acima e escolha as fotos na <a href="<?= url('/painel/site/inicio') ?>">página inicial</a>.</p><?php endif; ?>
    <?php else: ?>
        <?php if ($instagram['posts']): ?><div class="loja-instagram"><?php foreach ($instagram['posts'] as $photo): ?><a href="<?= $e($photo['link']) ?>" target="_blank" rel="noopener" aria-label="Abrir a publicação no Instagram"><img src="<?= $e(Site::picture($photo['image'], 400, 400)) ?>" alt="" width="400" height="400" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
        <p class="loja-help" style="margin:0"><?php if ($instagram['synced_at']): ?>Atualizado em <?= date('d/m \à\s H:i', $instagram['synced_at']) ?>. <?php endif; ?>A loja busca as fotos novas a cada três horas. <?= $instagram['showing'] ? '' : 'Por enquanto, a página mostra as fotos escolhidas no painel.' ?></p>
        <?php if (count($instagram['accounts']) > 1): ?><form class="loja-actions" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="account"><label class="studio-field studio-label">Conta mostrada na loja<select class="studio-select" name="account"><?php foreach ($instagram['accounts'] as $id => $name): ?><option value="<?= $e($id) ?>" <?= (string)$id === (string)$instagram['account'] ? 'selected' : '' ?>>@<?= $e($name) ?></option><?php endforeach; ?></select></label><button class="studio-btn">Usar esta conta</button></form><?php endif; ?>
        <div class="loja-actions"><?= $button('sync', 'Atualizar agora') ?><?php if ($instagram['configured']): ?><a class="studio-btn" href="<?= url('/painel/loja/instagram/conectar') ?>">Reconectar</a><?php endif; ?><?= $button('disconnect', 'Desconectar', 'Desconectar o Instagram? As fotos copiadas saem da loja.') ?></div>
    <?php endif; ?>
</div></section>
