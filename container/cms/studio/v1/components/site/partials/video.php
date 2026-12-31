<?php
use Source\Services\Shop\Site;

$e = static fn($v): string => htmlspecialchars((string)$v);
$image = (string)($item['image'] ?? '');
$name = "{$base}[items][{$i}]";
?>
<li class="home-item" data-row>
    <label class="studio-field studio-label">Endereço do vídeo<input class="studio-input" name="<?= $name ?>[video]" maxlength="255" value="<?= $e($item['video'] ?? '') ?>" placeholder="https://youtu.be/... ou um arquivo .mp4"></label>
    <label class="studio-field studio-label">Produto que aparece<input class="studio-input" name="<?= $name ?>[product]" list="site-produtos" maxlength="255" value="<?= $e($item['product'] ?? '') ?>" placeholder="Escreva o nome e escolha"></label>
    <label class="studio-field studio-label">Título<input class="studio-input" name="<?= $name ?>[title]" maxlength="80" value="<?= $e($item['title'] ?? '') ?>" placeholder="Vazio usa o nome do produto"></label>
    <p class="cms-label">Capa</p>
    <?php $this->insert('components/site/partials/picture', ['id' => "imagem-{$section}-{$i}", 'name' => "{$name}[image]", 'file' => '', 'value' => $image, 'src' => $image === '' ? '' : Site::picture($image, 600, 384)]) ?>
    <?php $this->insert('components/site/partials/controls') ?>
</li>
