<?php
use Source\Services\Shop\Reviews;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/avaliacoes');
$colors = ['pending' => 'pending', 'approved' => 'approved', 'rejected' => 'rejected'];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title">Avaliações</h1><p class="studio-page-description">Só avalia quem comprou e já recebeu. A avaliação aparece na loja depois que você aprova.</p></div></section>
<div class="loja-cols">
    <section class="studio-panel"><form class="loja-actions" method="get" action="<?= $post ?>"><label class="studio-field studio-label">Mostrar<select class="studio-select" name="status" onchange="this.form.submit()"><option value="">Todas</option><?php foreach (Reviews::LABELS as $key => $label): ?><option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label></form>
        <ul class="loja-reviews"><?php if (!$reviews): ?><li><div class="studio-empty">Nenhuma avaliação aqui.</div></li><?php endif; ?>
        <?php foreach ($reviews as $review): ?><li><div><span class="loja-stars" role="img" aria-label="<?= (int)$review->rating ?> de 5"><?= str_repeat('★', (int)$review->rating) ?><i><?= str_repeat('★', 5 - (int)$review->rating) ?></i></span> <span class="loja-status <?= $colors[$review->status] ?>"><?= Reviews::LABELS[$review->status] ?></span></div>
            <strong><?= $e($review->product) ?></strong><small><?= $e($review->author) ?> · pedido <a href="<?= url("/painel/loja/pedido/{$review->order_id}") ?>"><?= $e($review->number) ?></a> · <?= date_fmt($review->created_at, 'd/m/Y') ?></small>
            <?php if ($review->body): ?><p><?= nl2br($e($review->body)) ?></p><?php endif; ?>
            <form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="review"><input type="hidden" name="id" value="<?= $review->id ?>"><label class="studio-field studio-label">Resposta da loja (opcional)<textarea class="studio-input" name="reply" rows="2" maxlength="800"><?= $e($review->reply) ?></textarea></label>
                <div class="loja-actions"><button class="studio-btn sm primary" name="status" value="approved"><?= $review->status === 'approved' ? 'Salvar resposta' : 'Aprovar' ?></button><?php if ($review->status !== 'rejected'): ?><button class="studio-btn sm" name="status" value="rejected"><?= $review->status === 'approved' ? 'Tirar da loja' : 'Recusar' ?></button><?php endif; ?></div></form></li><?php endforeach; ?></ul><?= $paginator ?></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Pedir avaliação por e-mail</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="settings">
        <label class="studio-check"><input type="checkbox" name="ask" value="1" <?= Store::enabled('reviews.ask.enabled') ? 'checked' : '' ?>>Enviar um pedido depois da entrega</label>
        <label class="studio-field studio-label">Dias depois da entrega<input class="studio-input" type="number" name="days" min="1" max="60" value="<?= $e(Store::setting('reviews.ask.days', '7')) ?>"></label>
        <p class="loja-help">Um e-mail por pedido. Entregas antigas não recebem. Conta a partir do dia em que o pedido passou para Entregue.</p><div><button class="studio-btn primary">Salvar</button></div></form></section>
</div>
