<?php
use Source\Services\Shop\SizeGuide;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$on = SizeGuide::on();
$rows = [...$measures, ...array_fill(0, max(0, min(2, SizeGuide::LIMIT - count($measures))), ['name' => '', 'how' => ''])];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title">Sugestão de tamanho</h1><p class="studio-page-description">O cliente informa as medidas do corpo e a loja indica o tamanho pela tabela daquele produto. Sem tabela que sirva, o botão não aparece.</p></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Na loja</h2><span class="loja-status <?= $on ? 'active' : '' ?>"><?= $on ? 'Ligada' : 'Desligada' ?></span></header><form class="loja-gap" method="post" action="<?= url('/painel/loja/tamanhos') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
        <label class="studio-check"><input type="checkbox" name="enabled" value="1" <?= $on ? 'checked' : '' ?>>Sugerir o tamanho na página do produto e nos conjuntos</label>
        <div class="studio-fields-two"><label class="studio-field studio-label">Texto do botão<input class="studio-input" name="label" maxlength="40" value="<?= $e(Store::setting('sizes.label')) ?>" placeholder="<?= SizeGuide::LABEL ?>"></label>
            <label class="studio-field studio-label">Diferença aceita (cm)<input class="studio-input" name="slack" inputmode="decimal" maxlength="5" value="<?= $e(str_replace('.', ',', (string)Store::setting('sizes.slack'))) ?>" placeholder="2"></label></div>
        <p class="loja-help">Com 2 cm, quem mede 91 recebe o tamanho de 90. Passando disso, ou de um terço da distância até o tamanho vizinho, a loja diz que a pessoa está entre dois tamanhos e deixa ela escolher. Tabela com faixas, como 88 a 92, usa a faixa exata.</p>
        <fieldset class="loja-measures"><legend class="studio-label">Medidas pedidas ao cliente</legend>
            <div class="loja-measures__head" aria-hidden="true"><span>Nome, igual ao da coluna na tabela</span><span>Como medir</span></div>
            <?php foreach ($rows as $i => $measure): ?><div class="loja-measures__row"><input class="studio-input" name="names[<?= $i ?>]" maxlength="40" aria-label="Nome da medida <?= $i + 1 ?>" value="<?= $e($measure['name']) ?>" placeholder="Outra medida"><input class="studio-input" name="hows[<?= $i ?>]" maxlength="160" aria-label="Como medir, medida <?= $i + 1 ?>" value="<?= $e($measure['how']) ?>" placeholder="Explique em uma frase"></div><?php endforeach; ?></fieldset>
        <p class="loja-help">O cliente só vê as que existem na tabela do produto. Apague o nome para tirar uma medida da lista. As medidas que ele digita não chegam à loja: a conta é feita no aparelho dele.</p>
        <div><button class="studio-btn primary">Salvar</button></div></form></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Produtos com tabela</h2></header>
        <?php if (!$ready && !$without): ?><p class="loja-help" style="margin:0">Nenhum produto tem tabela de medidas. Ela fica no cadastro do produto.</p>
        <?php else: ?><ul class="loja-list"><li><span><?= $on ? 'Mostram a sugestão' : 'Prontos para mostrar' ?></span><strong><?= $ready ?></strong></li><li><span>Sem sugestão</span><strong><?= count($without) ?></strong></li></ul>
        <?php if ($without): ?><ul class="loja-list loja-measures__without"><?php foreach (array_slice($without, 0, 30) as $product): ?><li><span><a href="<?= url("/painel/loja/produto/{$product->id}") ?>"><?= $e($product->name) ?></a><small><?= SizeGuide::REASONS[$product->reason] ?></small></span></li><?php endforeach; ?></ul><?php if (count($without) > 30): ?><p class="loja-help">E mais <?= count($without) - 30 ?>.</p><?php endif; ?><?php endif; ?><?php endif; ?></section>
</div>
