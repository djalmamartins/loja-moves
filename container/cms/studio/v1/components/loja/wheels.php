<?php
use Source\Services\Shop\Wheels;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/roletas');
$states = ['running' => ['No ar', 'active'], 'waiting' => ['Agendada', 'pending'], 'ended' => ['Encerrada', ''], 'off' => ['Desligada', '']];
$button = static fn(object $wheel, string $action, string $label, string $confirm = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . (int)$wheel->id . '"><button class="studio-btn sm"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Marketing</p><h1 class="studio-page-title">Roleta e presentes</h1><p class="studio-page-description">O cliente deixa o e-mail e ganha um cupom. Quem participa aparece em <a href="<?= url('/painel/loja/novidades') ?>">Contatos</a>.</p></div></section>
<section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Criar</h2><p>Nasce desligada. Nada aparece na loja até você ligar.</p></div></header>
    <form class="cms-new wheel-new" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="create">
        <label class="studio-field studio-label">Nome<input class="studio-input" name="name" maxlength="80" placeholder="Boas-vindas" required></label>
        <label class="studio-field studio-label">Tipo<select class="studio-select" name="mode"><option value="same">Presente igual para todos</option><option value="draw">Roleta com sorteio</option></select></label>
        <button class="studio-btn primary">Criar</button></form>
    <p class="loja-help"><strong>Presente</strong>: todos recebem o mesmo cupom. <strong>Roleta</strong>: o prêmio sai por sorteio, e sorteio de prêmios pode exigir autorização do Ministério da Fazenda. Confira com um advogado antes de ligar.</p></section>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Suas promoções</h2></header>
    <?php if (!$wheels): ?><p class="loja-help">Nenhuma ainda.</p><?php else: ?><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Nome</th><th>Participantes</th><th>Prêmios</th><th>Cupons usados</th><th>Situação</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php foreach ($wheels as $wheel): [$label, $tone] = $states[$wheel->state]; ?><tr><td><a href="<?= url("/painel/loja/roleta/{$wheel->id}") ?>"><strong><?= $e($wheel->name) ?></strong></a><small><?= Wheels::MODES[$wheel->mode] ?><?= $wheel->popup ? ', em pop-up' : '' ?></small></td><td><?= (int)$wheel->spins ?></td><td><?= (int)$wheel->won ?></td><td><?= (int)$wheel->used ?></td><td><span class="loja-status <?= $tone ?>"><?= $label ?></span></td>
        <td class="studio-table-action"><div class="loja-actions"><a class="studio-btn sm" href="<?= url("/painel/loja/roleta/{$wheel->id}") ?>">Editar</a><?= $button($wheel, $wheel->active ? 'off' : 'on', $wheel->active ? 'Desligar' : 'Ligar') ?><?= $wheel->spins ? '' : $button($wheel, 'delete', 'Excluir', 'Excluir esta promoção?') ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
