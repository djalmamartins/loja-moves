<?php
/** Pedido de troca ou devolução. A conta ao lado vem pronta do servidor, e o formulário funciona sem o programa. */
use Source\Services\Shop\Layouts;
use Source\Services\Shop\ReturnRules;
use Source\Services\Shop\Returns;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$base = url("/pedido/{$order->public_token}");
$day = static fn(int $days): string => ($until = ReturnRules::until($order, $days)) ? 'Até ' . $until->format('d/m/Y') . '.' : "Até {$days} dias depois de receber.";
$about = [
    'regret' => 'Não precisa explicar. ' . $day(ReturnRules::regretDays()), 'size' => 'Peça sem uso e com etiqueta. ' . $day(ReturnRules::sizeDays()),
    'defect' => 'Costura, tecido, peça quebrada. ' . $day(ReturnRules::defectDays()), 'wrong' => 'Modelo, cor ou tamanho errado. ' . $day(ReturnRules::defectDays()),
];
$gives = ['exchange' => 'O mesmo produto em outra opção, sem diferença de preço.', 'credit' => 'Entra no seu saldo para a próxima compra e vale por ' . ReturnRules::creditDays() . ' dias.', 'refund' => 'O que você pagou pela peça, já com os descontos da compra.'];
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/troca.css') ?>">
<div class="wrap page"><p class="eyebrow">Pedido <?= $e($order->number) ?></p><h1><?= $unsent ? 'Desistir da compra' : 'Trocar ou devolver' ?></h1>
<?php if ($blocked): ?><p class="notice"><?= $e($blocked) ?></p><p><a class="button button--line" href="<?= $base ?>">Voltar ao pedido</a></p>
<?php else: ?><form class="split exchange" action="<?= $base ?>/troca" method="post" enctype="multipart/form-data" data-ajax data-exchange="<?= $base ?>/troca/conta" data-allowed="<?= $e(json_encode($allowed)) ?>"><?= csrf_input() ?><div class="steps">
    <?php if ($unsent): ?><section><h2><?= $order->voucher ? 'O vale ainda não foi usado' : 'Seu pedido ainda não saiu da loja' ?></h2><p><?= $order->voucher ? 'Você recebe de volta tudo o que pagou, e o vale é cancelado. Não precisa explicar o motivo.' : 'Você pode desistir da compra inteira e receber de volta tudo o que pagou, com o frete. Não precisa explicar o motivo.' ?></p><ul class="mini"><?php foreach ($items as $item): ?><li><span><?= (int)$item->quantity ?>× <?= $e($item->name) ?><small><?= $e($item->options_label) ?></small></span></li><?php endforeach; ?></ul></section>
    <?php else: ?>
    <section><h2>Quais peças?</h2><ul class="exchange__pieces"><?php foreach ($items as $item): $id = (int)$item->id; $most = $left[$id]; ?><li data-piece>
        <label class="exchange__piece"><input type="checkbox" name="pieces[<?= $id ?>]" value="1" <?= count($items) === 1 ? 'checked' : '' ?>><?php if ($item->image): ?><img src="<?= image($item->image, 160, 160) ?>" alt="" width="72" height="72" loading="lazy"><?php endif; ?><span><strong><?= $e($item->name) ?></strong><small><?= $e($item->options_label) ?></small></span></label>
        <?php if ($most > 1): ?><label class="field exchange__quantity">Quantas<select name="quantity[<?= $id ?>]"><?php for ($n = 1; $n <= $most; $n++): ?><option><?= $n ?></option><?php endfor; ?></select></label><?php endif; ?>
        <label class="field exchange__swap" data-when="exchange">Trocar por<select name="swap[<?= $id ?>]"><option value=""><?= $swaps[$id] ? 'Escolha a nova opção' : 'Nenhuma outra opção em estoque' ?></option><?php foreach ($swaps[$id] as $variant => $label): ?><option value="<?= $variant ?>" <?= $variant === (int)$item->variant_id ? 'data-same' : '' ?>><?= $e($label) ?><?= $variant === (int)$item->variant_id ? ' (a mesma)' : '' ?></option><?php endforeach; ?></select></label>
    </li><?php endforeach; ?></ul></section>
    <section><h2>Por quê?</h2><div class="options" role="radiogroup" aria-label="Motivo"><?php foreach ($reasons as $key => $label): ?><label class="option"><input type="radio" name="reason" value="<?= $key ?>" required><span><strong><?= $label ?></strong><small><?= $about[$key] ?></small></span></label><?php endforeach; ?></div></section>
    <section><h2>O que você prefere?</h2><div class="options" role="radiogroup" aria-label="Solução"><?php foreach (Returns::RESOLUTIONS as $key => $label): if (!in_array($key, array_merge(...array_values($allowed)), true)) continue; ?><label class="option" data-choice="<?= $key ?>"><input type="radio" name="resolution" value="<?= $key ?>" required><span><strong><?= $label ?></strong><small><?= $gives[$key] ?></small></span></label><?php endforeach; ?></div></section>
    <section data-when="defect wrong"><h2>Mostre para a gente</h2><label class="field">Fotos do problema (opcional)<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></label><p class="hint">Até <?= Returns::PHOTOS ?> fotos. Elas ajudam a loja a resolver mais rápido, e só a loja e você conseguem ver.</p></section>
    <?php endif; ?>
    <section><h2>Algo mais?</h2><div class="stack"><label class="field">Recado para a loja (opcional)<textarea name="note" rows="3" maxlength="1000"></textarea></label><label class="field" data-when="refund">Chave Pix para receber (opcional)<input name="pay_key" maxlength="140" autocomplete="off"><small>Usada só para devolver o dinheiro e apagada no fim. Quem pagou com cartão costuma receber no próprio cartão.</small></label></div></section>
</div>
<aside class="summary exchange__sum"><h2>A conta</h2><div data-sum aria-live="polite"><p class="hint" data-sum-empty><?= $unsent ? 'Calculando o valor.' : 'Marque as peças, o motivo e o que você prefere. O valor aparece aqui antes de você enviar.' ?></p></div>
    <button class="button button--big"><?= $unsent ? 'Desistir da compra' : 'Enviar pedido' ?></button><p class="field-error" data-form-error role="alert"></p><p class="hint">A loja responde por e-mail. <a href="<?= url('/p/trocas-e-devolucoes') ?>">Política de trocas</a></p></aside>
</form>
<?php $this->start('scripts'); ?><script src="<?= Layouts::asset('js/troca.js') ?>" defer></script><?php $this->stop(); ?><?php endif; ?></div>
