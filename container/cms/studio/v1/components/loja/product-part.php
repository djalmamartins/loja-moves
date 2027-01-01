<?php
/** Uma das outras partes do conjunto, no mesmo formulário da primeira. $part é null quando ainda vai ser cadastrada. */
$e = static fn($value): string => htmlspecialchars((string)$value);
$chosen = array_map(static fn(object $c): int => (int)$c->id, $part->categories ?? []);
$field = "parts[{$key}]";
?>
<section class="studio-panel loja-part" data-part><header class="studio-panel-header"><h2 class="studio-panel-title">Outra parte do conjunto</h2><button class="studio-btn" type="button" data-remove-part><ion-icon name="close-outline"></ion-icon>Tirar do conjunto</button></header>
    <input type="hidden" name="<?= $field ?>[id]" value="<?= (int)($part->id ?? 0) ?>">
    <div class="loja-gap">
        <div class="studio-fields-two"><label class="studio-field studio-label">Nome da parte<input class="studio-input" name="<?= $field ?>[label]" maxlength="60" value="<?= $e($part->label ?? '') ?>" placeholder="Parte de baixo"></label>
            <?php if ($part): ?><label class="studio-field studio-label">Nome do produto<input class="studio-input" name="<?= $field ?>[name]" maxlength="180" value="<?= $e($part->name) ?>"></label>
            <?php else: ?><label class="studio-field studio-label">Cadastro<select class="studio-select" name="<?= $field ?>[link]" data-link><option value="">Cadastrar agora</option><?php foreach ($others as $other): ?><option value="<?= (int)$other->id ?>">Usar: <?= $e($other->name) ?></option><?php endforeach; ?></select></label><?php endif; ?></div>
        <?php if ($part): ?><p class="loja-help"><a href="<?= url("/painel/loja/produto/{$part->id}?conjunto=0") ?>">Abrir o cadastro completo desta parte</a>, com descrição, marca e ficha.<?php if ($part->others): ?> Ela também está em <?= $e(implode(', ', $part->others)) ?>, e o que mudar aqui vale lá.<?php endif; ?></p><?php endif; ?>
        <div class="loja-gap" data-part-new>
            <?php if (!$part): ?><label class="studio-field studio-label">Nome do produto (opcional)<input class="studio-input" name="<?= $field ?>[name]" maxlength="180" placeholder="Sem nada aqui, vale o nome da parte com o do conjunto"></label><?php endif; ?>
            <?php if ($categories): ?><fieldset class="loja-choices"><legend class="studio-label">Categorias</legend><?php foreach ($categories as $category): ?><label class="studio-check"><input type="checkbox" name="<?= $field ?>[categories][]" value="<?= (int)$category->id ?>" <?= in_array((int)$category->id, $chosen, true) ? 'checked' : '' ?>><?= $e($category->name) ?></label><?php endforeach; ?></fieldset><?php endif; ?>
            <?php if (!empty($part->images)): ?><div class="loja-images"><?php foreach ($part->images as $image): ?><figure><img src="<?= image($image->path, 240, 240) ?>" alt="<?= $e($image->alt) ?>"><label>Ordem <input class="studio-input" type="number" name="<?= $field ?>[image_position][<?= $image->id ?>]" value="<?= (int)$image->position ?>"></label><label>Variação <input class="studio-input loja-images__option" name="<?= $field ?>[image_option][<?= $image->id ?>]" value="<?= $e($image->option_value) ?>" placeholder="Preto"></label><label><input type="checkbox" name="<?= $field ?>[remove_images][]" value="<?= $image->id ?>"> Remover</label></figure><?php endforeach; ?></div><?php endif; ?>
            <label class="studio-field studio-label">Fotos só desta parte (opcional)<input class="studio-input" type="file" name="part_images_<?= $key ?>[]" accept="image/jpeg,image/png,image/webp" multiple></label>
            <h3 class="loja-subtitle">Tamanhos, preço e estoque desta parte</h3>
            <?= $this->fetch('components/loja/product-grid', ['options' => $options, 'prefix' => "{$field}[variants]", 'variants' => $part->variants ?? []]) ?>
            <details class="loja-details"><summary>Tabela de medidas desta parte</summary><textarea class="studio-input" name="<?= $field ?>[size_chart]" rows="5" aria-label="Tabela de medidas" placeholder="Tamanho; Quadril&#10;P; 92 cm"><?= $e(implode("\n", array_map(static fn(array $line): string => implode('; ', $line), $part->size_chart ?? []))) ?></textarea><label class="studio-field studio-label loja-chart-kind">O que a tabela mostra<select class="studio-select" name="<?= $field ?>[size_guide]"><?php foreach (\Source\Services\Shop\SizeGuide::MODES as $keyMode => $label): ?><option value="<?= $keyMode ?>" <?= ($part->size_guide ?? 'auto') === $keyMode ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label></details>
        </div>
    </div>
</section>
