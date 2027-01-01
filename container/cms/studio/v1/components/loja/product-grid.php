<?php
/** Grade de variações de um produto. $prefix é o começo do nome dos campos: "variants" ou "parts[1][variants]". */
$e = static fn($value): string => htmlspecialchars((string)$value);
$money = static fn($value): string => $value === null || $value === '' ? '' : number_format((float)$value, 2, ',', '.');
$blank = (object)['id' => '', 'sku' => '', 'options' => [], 'price' => '', 'compare_at' => '', 'wholesale_price' => '', 'cost' => '', 'stock' => 0, 'reserved' => 0, 'gtin' => '', 'weight_g' => 300, 'length_cm' => 25, 'width_cm' => 20, 'height_cm' => 4, 'active' => 1];
// A coluna acompanha o maior valor da opção, para "iPhone 18 Pro Max" aparecer inteiro.
$wide = array_map(static fn(array $o): int => min(30, max([0, ...array_map('mb_strlen', array_map('strval', $o['values'] ?? []))])), $options);
$row = function ($variant, string $i) use ($options, $prefix, $e, $money, $wide): string {
    $name = "{$prefix}[{$i}]";
    ob_start(); ?>
    <tr>
        <?php foreach ($options as $option => $definition): ?><td><input class="studio-input" list="op-<?= md5($option) ?>" name="<?= $name ?>[options][<?= $e($option) ?>]" data-option="<?= $e($option) ?>" value="<?= $e($variant->options[$option] ?? '') ?>" aria-label="<?= $e($option) ?>"<?= $wide[$option] > 7 ? " style=\"min-width:{$wide[$option]}ch\"" : '' ?>></td><?php endforeach; ?>
        <td><input class="studio-input" inputmode="decimal" name="<?= $name ?>[price]" value="<?= $money($variant->price) ?>" aria-label="Preço"></td>
        <td><input type="hidden" name="<?= $name ?>[stock_was]" value="<?= $variant->id === '' ? '' : (int)$variant->stock ?>"><input class="studio-input" type="number" min="0" name="<?= $name ?>[stock]" value="<?= (int)$variant->stock ?>" aria-label="Estoque"><?php if ($variant->reserved): ?><p class="loja-help"><?= (int)$variant->reserved ?> reservada(s)</p><?php endif; ?></td>
        <td><input type="hidden" name="<?= $name ?>[id]" value="<?= $e($variant->id) ?>"><input class="studio-input sku" name="<?= $name ?>[sku]" value="<?= $e($variant->sku) ?>" placeholder="Automático" aria-label="SKU"></td>
        <td><input class="studio-input" inputmode="decimal" name="<?= $name ?>[compare_at]" value="<?= $money($variant->compare_at) ?>" aria-label="Preço de"></td>
        <td><input class="studio-input" inputmode="decimal" name="<?= $name ?>[wholesale_price]" value="<?= $money($variant->wholesale_price) ?>" aria-label="Preço de atacado"></td>
        <td><input class="studio-input" type="number" min="1" name="<?= $name ?>[weight_g]" value="<?= (int)$variant->weight_g ?>" aria-label="Peso em gramas"></td>
        <td><input class="studio-input" name="<?= $name ?>[length_cm]" value="<?= $e((float)$variant->length_cm) ?>" aria-label="Comprimento"></td>
        <td><input class="studio-input" name="<?= $name ?>[width_cm]" value="<?= $e((float)$variant->width_cm) ?>" aria-label="Largura"></td>
        <td><input class="studio-input" name="<?= $name ?>[height_cm]" value="<?= $e((float)$variant->height_cm) ?>" aria-label="Altura"></td>
        <td><input class="studio-input" name="<?= $name ?>[gtin]" value="<?= $e($variant->gtin) ?>" aria-label="Código de barras" style="min-width:140px"></td>
        <td><input class="studio-input" name="<?= $name ?>[cost]" value="<?= $money($variant->cost) ?>" aria-label="Custo"></td>
        <td><label class="studio-check"><input type="checkbox" name="<?= $name ?>[active]" value="1" <?= $variant->active ? 'checked' : '' ?>>Ativa</label></td>
        <td><button class="studio-btn icon ghost" type="button" data-remove-variant aria-label="Remover variação"><ion-icon name="trash-outline"></ion-icon></button></td>
    </tr>
    <?php return (string)ob_get_clean();
};
?>
<div data-grid>
    <div class="loja-maker" data-maker><?php foreach ($options as $option => $definition): ?><label class="studio-field studio-label"><?= $e($option) ?><input class="studio-input" data-maker-option="<?= $e($option) ?>" placeholder="<?= $e(implode(', ', array_slice($definition['values'] ?? [], 0, 3))) ?>"></label><?php endforeach; ?>
        <label class="studio-field studio-label">Preço (R$)<input class="studio-input" inputmode="decimal" data-maker-price placeholder="99,90"></label><label class="studio-field studio-label">Estoque de cada<input class="studio-input" type="number" min="0" data-maker-stock placeholder="0"></label>
        <button class="studio-btn" type="button" data-make>Criar linhas</button></div>
    <p class="loja-help">Escreva os valores separados por vírgula e crie uma linha para cada combinação. Depois ajuste uma a uma, se precisar.<span data-maker-note role="status"></span></p>
    <div class="studio-table-scroll"><table class="loja-variants"><thead><tr><?php foreach ($options as $option => $definition): ?><th><?= $e($option) ?></th><?php endforeach; ?><th>Preço (R$)</th><th>Estoque</th><th>SKU</th><th>De (R$)</th><th>Atacado (R$)</th><th>Peso (g)</th><th>Comp. (cm)</th><th>Larg. (cm)</th><th>Alt. (cm)</th><th>Código de barras</th><th>Custo (R$)</th><th></th><th></th></tr></thead>
    <tbody data-variants><?php foreach ($variants ?: [$blank] as $i => $variant) echo $row($variant, (string)$i); ?></tbody></table></div>
    <template data-variant-template><?= $row($blank, '__i__') ?></template>
    <button class="studio-btn" type="button" data-add-variant><ion-icon name="add-outline"></ion-icon>Adicionar variação</button>
</div>
