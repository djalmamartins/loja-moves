<?php
$this->layout('layouts/studio');
$e = static fn($value): string => htmlspecialchars((string)$value);
$money = static fn($value): string => $value === null || $value === '' ? '' : number_format((float)$value, 2, ',', '.');
$chosen = array_map(static fn(object $c): int => (int)$c->id, $product->categories ?? []);
$chart = implode("\n", array_map(static fn(array $row): string => implode('; ', $row), $product->size_chart ?? []));
$variants = $product->variants ?? [(object)['id' => '', 'sku' => '', 'options' => [], 'price' => '', 'compare_at' => '', 'wholesale_price' => '', 'cost' => '', 'stock' => 0, 'reserved' => 0, 'gtin' => '', 'weight_g' => 300, 'length_cm' => 25, 'width_cm' => 20, 'height_cm' => 4, 'active' => 1]];
$row = function ($variant, string $i) use ($options, $e, $money): string {
    ob_start(); ?>
    <tr>
        <?php foreach ($options as $name => $option): ?><td><input class="studio-input" list="op-<?= md5($name) ?>" name="variants[<?= $i ?>][options][<?= $e($name) ?>]" value="<?= $e($variant->options[$name] ?? '') ?>" aria-label="<?= $e($name) ?>"></td><?php endforeach; ?>
        <td><input type="hidden" name="variants[<?= $i ?>][id]" value="<?= $e($variant->id) ?>"><input class="studio-input sku" name="variants[<?= $i ?>][sku]" value="<?= $e($variant->sku) ?>" aria-label="SKU"></td>
        <td><input class="studio-input" inputmode="decimal" name="variants[<?= $i ?>][price]" value="<?= $money($variant->price) ?>" aria-label="Preço"></td>
        <td><input class="studio-input" inputmode="decimal" name="variants[<?= $i ?>][compare_at]" value="<?= $money($variant->compare_at) ?>" aria-label="Preço de"></td>
        <td><input class="studio-input" inputmode="decimal" name="variants[<?= $i ?>][wholesale_price]" value="<?= $money($variant->wholesale_price) ?>" aria-label="Preço de atacado"></td>
        <td><input type="hidden" name="variants[<?= $i ?>][stock_was]" value="<?= $variant->id === '' ? '' : (int)$variant->stock ?>"><input class="studio-input" type="number" min="0" name="variants[<?= $i ?>][stock]" value="<?= (int)$variant->stock ?>" aria-label="Estoque"><?php if ($variant->reserved): ?><p class="loja-help"><?= (int)$variant->reserved ?> reservada(s)</p><?php endif; ?></td>
        <td><input class="studio-input" type="number" min="1" name="variants[<?= $i ?>][weight_g]" value="<?= (int)$variant->weight_g ?>" aria-label="Peso em gramas"></td>
        <td><input class="studio-input" name="variants[<?= $i ?>][length_cm]" value="<?= $e((float)$variant->length_cm) ?>" aria-label="Comprimento"></td>
        <td><input class="studio-input" name="variants[<?= $i ?>][width_cm]" value="<?= $e((float)$variant->width_cm) ?>" aria-label="Largura"></td>
        <td><input class="studio-input" name="variants[<?= $i ?>][height_cm]" value="<?= $e((float)$variant->height_cm) ?>" aria-label="Altura"></td>
        <td><input class="studio-input" name="variants[<?= $i ?>][gtin]" value="<?= $e($variant->gtin) ?>" aria-label="Código de barras" style="min-width:140px"></td>
        <td><input class="studio-input" name="variants[<?= $i ?>][cost]" value="<?= $money($variant->cost) ?>" aria-label="Custo"></td>
        <td><label class="studio-check"><input type="checkbox" name="variants[<?= $i ?>][active]" value="1" <?= $variant->active ? 'checked' : '' ?>>Ativa</label></td>
        <td><button class="studio-btn icon ghost" type="button" data-remove-variant aria-label="Remover variação"><ion-icon name="trash-outline"></ion-icon></button></td>
    </tr>
    <?php return (string)ob_get_clean();
};
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title"><?= $product ? $e($product->name) : 'Novo produto' ?></h1><p class="studio-page-description"><?= $product ? 'Alterações de estoque valem para a loja e para os marketplaces.' : 'O produto só aparece na loja quando a situação for "À venda".' ?></p></div><div class="loja-actions"><?php if ($product): ?><a class="studio-btn" href="<?= url("/painel/loja/produtos/etiquetas?produto={$product->id}") ?>">Imprimir etiquetas</a><?php endif; ?><a class="studio-btn" href="<?= url('/painel/loja/produtos') ?>">Voltar</a></div></section>
<form action="<?= url('/painel/loja/produto' . ($product ? "/{$product->id}" : '')) ?>" method="post" enctype="multipart/form-data">
    <?= csrf_input() ?><input type="hidden" name="action" value="save">
    <div class="loja-cols">
        <div>
            <section class="studio-panel"><div class="loja-gap">
                <label class="studio-field studio-label">Nome<input class="studio-input" name="name" value="<?= $e($product->name ?? '') ?>" maxlength="180" required></label>
                <label class="studio-field studio-label">Resumo<input class="studio-input" name="subtitle" value="<?= $e($product->subtitle ?? '') ?>" maxlength="255" placeholder="Uma linha que aparece abaixo do nome"></label>
                <label class="studio-field studio-label">Descrição<div class="studio-organic-editor"><textarea class="mce" data-organic-editor data-editor-height="300" name="description" rows="10"><?= $e($product->description ?? '') ?></textarea></div></label>
            </div></section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Fotos</h2></header>
                <?php if (!empty($product->images)): ?><div class="loja-images"><?php foreach ($product->images as $image): ?><figure><img src="<?= image($image->path, 240, 240) ?>" alt="<?= $e($image->alt) ?>"><label>Ordem <input class="studio-input" type="number" name="image_position[<?= $image->id ?>]" value="<?= (int)$image->position ?>"></label><label>Variação <input class="studio-input" style="min-width:0;padding:4px 6px" name="image_option[<?= $image->id ?>]" value="<?= $e($image->option_value) ?>" placeholder="Preto"></label><label><input type="checkbox" name="remove_images[]" value="<?= $image->id ?>"> Remover</label></figure><?php endforeach; ?></div><?php endif; ?>
                <div class="loja-actions"><label class="studio-field studio-label">Enviar fotos<input class="studio-input" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
                <input type="hidden" id="product-library" name="library_cover"><button class="studio-btn" type="button" data-media-picker data-media-target="#product-library" data-media-preview=".product-library-preview"><ion-icon name="images-outline"></ion-icon>Escolher da biblioteca</button><img class="studio-preview product-library-preview is-empty loja-thumb" src="" alt=""></div>
                <p class="loja-help">Fotos quadradas funcionam melhor. A de menor ordem é a capa. Preencha a variação para a foto aparecer quando o cliente escolher aquela cor.</p>
            </section>
        </div>
        <div>
            <section class="studio-panel"><div class="loja-gap">
                <label class="studio-field studio-label">Situação<select class="studio-select" name="status"><?php foreach (['draft' => 'Rascunho', 'active' => 'À venda', 'archived' => 'Arquivado'] as $key => $label): ?><option value="<?= $key ?>" <?= ($product->status ?? 'draft') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
                <label class="studio-check"><input type="checkbox" name="featured" value="1" <?= !empty($product->featured) ? 'checked' : '' ?>>Mostrar nos destaques da página inicial</label>
                <fieldset><legend class="studio-label">Categorias</legend><?php if (!$categories): ?><p class="loja-help">Crie categorias em Produtos, Categorias.</p><?php endif; ?><?php foreach ($categories as $category): ?><label class="studio-check" style="display:flex;margin-top:8px"><input type="checkbox" name="categories[]" value="<?= $category->id ?>" <?= in_array((int)$category->id, $chosen, true) ? 'checked' : '' ?>><?= $e($category->name) ?></label><?php endforeach; ?></fieldset>
                <div class="studio-fields-two"><label class="studio-field studio-label">Mínimo por pedido<input class="studio-input" type="number" min="1" max="999" name="min_quantity" value="<?= $e($product->min_quantity ?? '') ?>" placeholder="Livre"></label><label class="studio-field studio-label">Máximo por pedido<input class="studio-input" type="number" min="1" max="999" name="max_quantity" value="<?= $e($product->max_quantity ?? '') ?>" placeholder="Livre"></label></div>
                <button class="studio-btn primary">Salvar produto</button>
            </div></section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Ficha</h2></header><div class="loja-gap">
                <label class="studio-field studio-label">Marca<input class="studio-input" name="brand" value="<?= $e($product->brand ?? '') ?>"></label>
                <?php foreach ($attributes as $key => $attribute): ?><label class="studio-field studio-label"><?= $e($attribute['label']) ?><input class="studio-input" name="attributes[<?= $e($key) ?>]" value="<?= $e($product->attributes[$key] ?? '') ?>" placeholder="<?= $e($attribute['hint'] ?? '') ?>"></label><?php endforeach; ?>
                <label class="studio-field studio-label">NCM<input class="studio-input" name="ncm" inputmode="numeric" maxlength="10" value="<?= $e($product->ncm ?? '') ?>" placeholder="8 números, usado na nota fiscal"></label>
            </div></section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Combina com</h2></header><div class="loja-gap">
                <?php for ($i = 0; $i < min(\Source\Services\Shop\Suggestions::LIMIT, max(3, count($suggested) + 1)); $i++): ?><select class="studio-select" name="suggestions[]" aria-label="Sugestão <?= $i + 1 ?>"><option value="">Automático</option><?php foreach ($others as $other): ?><option value="<?= $other->id ?>" <?= ($suggested[$i] ?? 0) === (int)$other->id ? 'selected' : '' ?>><?= $e($other->name) ?></option><?php endforeach; ?></select><?php endfor; ?>
                <p class="loja-help">Aparecem na página deste produto e no carrinho. No automático, a loja sugere o que outros clientes levaram junto, produtos da mesma categoria e destaques.</p></div></section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Tabela de medidas</h2></header>
                <textarea class="studio-input" name="size_chart" rows="6" aria-label="Tabela de medidas" placeholder="Tamanho; Largura; Comprimento&#10;P; 52 cm; 70 cm"><?= $e($chart) ?></textarea><p class="loja-help">Uma linha por tamanho, com as colunas separadas por ponto e vírgula. A primeira linha é o cabeçalho.</p></section>
        </div>
    </div>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Variações, preço e estoque</h2><button class="studio-btn" type="button" data-add-variant><ion-icon name="add-outline"></ion-icon>Adicionar variação</button></header>
        <?php foreach ($options as $name => $option): ?><datalist id="op-<?= md5($name) ?>"><?php foreach ($option['values'] as $value): ?><option value="<?= $e($value) ?>"><?php endforeach; ?></datalist><?php endforeach; ?>
        <div class="studio-table-scroll"><table class="loja-variants"><thead><tr><?php foreach ($options as $name => $option): ?><th><?= $e($name) ?></th><?php endforeach; ?><th>SKU</th><th>Preço (R$)</th><th>De (R$)</th><th>Atacado (R$)</th><th>Estoque</th><th>Peso (g)</th><th>Comp. (cm)</th><th>Larg. (cm)</th><th>Alt. (cm)</th><th>Código de barras</th><th>Custo (R$)</th><th></th><th></th></tr></thead>
        <tbody data-variants><?php foreach ($variants as $i => $variant) echo $row($variant, (string)$i); ?></tbody></table></div>
        <template data-variant-template><?= $row((object)['id' => '', 'sku' => '', 'options' => [], 'price' => '', 'compare_at' => '', 'wholesale_price' => '', 'cost' => '', 'stock' => 0, 'reserved' => 0, 'gtin' => '', 'weight_g' => 300, 'length_cm' => 25, 'width_cm' => 20, 'height_cm' => 4, 'active' => 1], '__i__') ?></template>
        <p class="loja-help">Produto sem variação usa uma linha só, com as opções em branco. Peso e medidas são do pacote pronto para envio e definem o frete. "De" é o preço riscado. "Atacado" vale para revendedores aprovados.</p>
    </section>
</form>
<?php if ($product): ?>
<div class="loja-cols" style="margin-top:16px">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Últimos movimentos de estoque</h2></header><?php if (!$moves): ?><div class="studio-empty">Nenhum movimento ainda.</div><?php endif; ?>
        <ul class="loja-list"><?php foreach ($moves as $move): ?><li><span><?= $e($move->sku) ?><small><?= date_fmt($move->created_at, 'd/m/Y H:i') ?> · <?= $e(\Source\Services\Shop\Stock::REASONS[$move->reason] ?? $move->reason) ?> <?= $e($move->reference) ?></small></span><strong><?= $move->quantity > 0 ? '+' : '' ?><?= (int)$move->quantity ?></strong></li><?php endforeach; ?></ul></section>
    <section class="studio-panel"><p class="loja-help" style="margin-top:0">Produtos que já foram vendidos ou anunciados não podem ser excluídos. Nesses casos, mude a situação para Arquivado.</p><form action="<?= url("/painel/loja/produto/{$product->id}") ?>" method="post"><?= csrf_input() ?><input type="hidden" name="action" value="delete"><button class="studio-btn danger" data-confirm-submit="Excluir este produto?">Excluir produto</button></form></section>
</div>
<?php endif; ?>
<?php $this->start('scripts') ?><script>
(() => {
    const body = document.querySelector('[data-variants]'), template = document.querySelector('[data-variant-template]');
    let next = body.children.length;
    document.querySelector('[data-add-variant]').addEventListener('click', () => {
        body.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', next++));
        // Repete preço, peso e medidas da linha anterior: é o caso comum numa grade de tamanhos.
        const rows = body.querySelectorAll('tr'), last = rows[rows.length - 1], before = rows[rows.length - 2];
        if (before) ['price', 'compare_at', 'weight_g', 'length_cm', 'width_cm', 'height_cm', 'cost'].forEach(name => { last.querySelector(`[name$="[${name}]"]`).value = before.querySelector(`[name$="[${name}]"]`).value; });
        last.querySelector('input:not([type=hidden])').focus();
    });
    body.addEventListener('click', event => { if (event.target.closest('[data-remove-variant]')) event.target.closest('tr').remove(); });
})();
</script><?php $this->stop() ?>
