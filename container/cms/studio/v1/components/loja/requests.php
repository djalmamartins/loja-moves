<?php
use Source\Services\Shop\Requests;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/dados-pessoais');
$today = date('Y-m-d');
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Clientes</p><h1 class="studio-page-title">Dados pessoais</h1><p class="studio-page-description">Pedidos de clientes para ver, corrigir ou apagar os próprios dados. A lei dá até <?= Requests::DAYS ?> dias para responder.</p></div><div class="studio-page-actions"><a class="studio-btn" href="<?= url('/meus-dados') ?>" target="_blank" rel="noopener">Ver a página do cliente</a></div></section>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $closed ? 'Respondidos' : 'Esperando resposta' ?></h2><a class="studio-btn sm" href="<?= $post . ($closed ? '' : '?situacao=respondidas') ?>"><?= $closed ? "Ver os que esperam ({$waiting})" : 'Ver os respondidos' ?></a></header>
    <?php if (!$requests): ?><div class="studio-empty"><?= $closed ? 'Nenhum pedido respondido.' : 'Nenhum pedido esperando resposta.' ?></div><?php endif; ?>
    <ul class="loja-list loja-requests"><?php foreach ($requests as $row): $late = !$row->closed_at && $row->due_at < $today; ?><li><div class="loja-gap"><div><strong><?= Requests::LABELS[$row->kind] ?? $e($row->kind) ?></strong><small><?= $e($row->name) ?>, <?= $e($row->email) ?></small><small>Protocolo <?= $e($row->protocol) ?>, recebido em <?= date_fmt($row->created_at, 'd/m/Y') ?></small></div>
        <?php if ($row->message !== ''): ?><p><?= nl2br($e($row->message)) ?></p><?php endif; ?>
        <?php if ($row->closed_at): ?><p class="loja-help">Resposta: <?= nl2br($e($row->answer)) ?></p><?php else: ?><details class="loja-details"><summary>Responder</summary><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="answer"><input type="hidden" name="id" value="<?= (int)$row->id ?>"><label class="studio-field studio-label">Resposta ao cliente<textarea class="studio-input" name="answer" rows="4" maxlength="1500" required></textarea></label><div><button class="studio-btn primary" data-confirm-submit="Enviar a resposta para <?= $e($row->email) ?>?">Enviar e concluir</button></div></form></details><?php endif; ?></div>
        <span class="loja-status <?= $row->closed_at ? 'active' : ($late ? 'error' : 'pending') ?>"><?= $row->closed_at ? 'Respondido em ' . date_fmt($row->closed_at, 'd/m') : ($late ? 'Venceu em ' : 'Até ') . date_fmt($row->due_at, 'd/m') ?></span></li><?php endforeach; ?></ul>
    <?= $pager->render('studio-pagination') ?>
    <p class="loja-help">Antes de mandar ou apagar dados, confirme que a pessoa é dona deles: responda só para o e-mail que está no cadastro ou no pedido. Os dados ficam em <a href="<?= url('/painel/loja/clientes') ?>">Clientes</a> e em <a href="<?= url('/painel/loja/novidades') ?>">Contatos</a>. Pedidos e notas não podem ser apagados antes do prazo fiscal: explique isso na resposta.</p></section>
