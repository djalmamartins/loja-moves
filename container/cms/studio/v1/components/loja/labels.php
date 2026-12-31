<?php
use Source\Controllers\Studio\Dispatching;
use Source\Services\Shop\Paper\ProductLabels;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title">Etiquetas de produto</h1><p class="studio-page-description">Nome, variação, SKU, código de barras e, se quiser, o preço.</p></div></section>
<form class="loja-cols ajax_off" method="get" action="<?= url('/painel/loja/produtos/etiquetas.pdf') ?>" target="_blank" data-labels>
    <section class="studio-panel" data-picker="<?= url('/painel/loja/produtos/buscar.json') ?>" data-fill="stock" data-start="<?= $e(json_encode(array_map(Dispatching::piece(...), $variants), JSON_UNESCAPED_UNICODE)) ?>">
        <header class="studio-panel-header"><div><h2 class="studio-panel-title">O que imprimir</h2><p class="loja-help"><strong data-total>0</strong> etiqueta(s)</p></div><div class="loja-actions"><button class="studio-btn sm" type="button" data-use-stock>Uma por peça em estoque</button><button class="studio-btn sm" type="button" data-clear>Limpar</button></div></header>
        <div class="dispatch-search"><label class="studio-field studio-label">Buscar por nome, SKU ou código de barras<input class="studio-input" type="search" autocomplete="off" data-search autofocus></label><ul data-found hidden></ul></div>
        <ul class="dispatch-items" data-picked></ul><div class="studio-empty" data-none>Busque um produto para começar.</div>
        <input type="hidden" name="itens">
    </section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Etiqueta</h2></header><div class="loja-gap">
        <label class="studio-field studio-label">Folha A4 ou rolo de impressora térmica<select class="studio-select" name="formato"><?php foreach (ProductLabels::FORMATS as $key => $format): ?><option value="<?= $key ?>" data-slots="<?= $format['grid'][0] * $format['grid'][1] ?>"><?= $e($format['name']) ?></option><?php endforeach; ?></select></label>
        <label class="studio-check"><input type="checkbox" name="preco" value="1" checked>Mostrar o preço de venda</label>
        <label class="studio-field studio-label" data-sheet>Começar na etiqueta número<input class="studio-input" type="number" name="inicio" min="1" value="1"></label>
        <details class="loja-details"><summary>Acertar a posição na impressora</summary><div class="loja-gap">
            <div class="studio-fields-two"><label class="studio-field studio-label">Para a direita (mm)<input class="studio-input" type="number" name="direita" min="-10" max="10" step="0.5" value="0"></label><label class="studio-field studio-label">Para baixo (mm)<input class="studio-input" type="number" name="baixo" min="-10" max="10" step="0.5" value="0"></label></div>
            <label class="studio-check"><input type="checkbox" name="contorno" value="1">Desenhar o contorno, para testar em papel comum</label>
            <p class="loja-help" style="margin:0">Imprima com o contorno em papel comum e coloque a folha de etiquetas por cima, contra a luz. Se estiver fora, corrija aqui. Número negativo vai para a esquerda ou para cima.</p></div></details>
        <div><button class="studio-btn primary">Gerar PDF</button></div>
        <p class="loja-help" style="margin:0">Imprima em tamanho real ou 100%, sem ajustar à página. Produto com código do fabricante sai com ele; os outros saem com o SKU ou, se ele não couber, com um número interno da loja.</p>
    </div></section>
</form>
<?php $this->start('scripts') ?><?php include __DIR__ . '/partials/dispatch-assets.php' ?><?php $this->stop() ?>
