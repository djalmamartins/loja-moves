<?php
use Source\Services\Shop\Site;

$e = static fn(mixed $v): string => htmlspecialchars((string)$v);
$image = (string)($item['image'] ?? '');
$name = "{$base}[items][{$i}]";
?>
<li class="home-item" data-row>
    <?php $this->insert('components/site/partials/picture', ['id' => "imagem-{$section}-{$i}", 'name' => "{$name}[image]", 'file' => '', 'value' => $image, 'src' => $image === '' ? '' : Site::picture($image, 400)]) ?>
    <label class="studio-field studio-label">Peça que aparece<input class="studio-input" name="<?= $name ?>[product]" list="site-pecas" maxlength="255" value="<?= $e($item['product'] ?? '') ?>" placeholder="Escreva o nome e escolha"></label>
    <label class="studio-field studio-label">Descrição da foto<input class="studio-input" name="<?= $name ?>[alt]" maxlength="120" value="<?= $e($item['alt'] ?? '') ?>" placeholder="Para quem não vê a imagem"></label>
    <?php $this->insert('components/site/partials/controls') ?>
</li>
