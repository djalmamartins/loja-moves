<?php
use Source\Services\Shop\Site;

$image = (string)($item['image'] ?? '');
$name = "{$base}[items][{$i}]";
?>
<li class="home-item" data-row>
    <?php $this->insert('components/site/partials/picture', ['id' => "imagem-{$section}-{$i}", 'name' => "{$name}[image]", 'file' => '', 'value' => $image, 'src' => $image === '' ? '' : Site::picture($image, 400, 400)]) ?>
    <label class="studio-field studio-label">Leva para<input class="studio-input" name="<?= $name ?>[link]" list="site-destinos" maxlength="255" value="<?= htmlspecialchars((string)($item['link'] ?? '')) ?>" placeholder="Vazio abre o seu perfil"></label>
    <?php $this->insert('components/site/partials/controls') ?>
</li>
