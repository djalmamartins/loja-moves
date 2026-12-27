<?php
use Source\Services\Shop\Site;

$e = static fn($v): string => htmlspecialchars((string)$v);
$image = (string)($item['image'] ?? '');
?>
<li class="cms-card" data-row>
    <?php $this->insert('components/site/partials/picture', ['id' => "chamada-{$i}", 'name' => "banners[{$i}][image]", 'file' => "banners_file[{$i}]", 'value' => $image, 'src' => $image === '' ? '' : Site::picture($image, 600, 384)]) ?>
    <div class="cms-card__fields">
        <label class="studio-field studio-label">Título<input class="studio-input" name="banners[<?= $i ?>][title]" maxlength="80" value="<?= $e($item['title'] ?? '') ?>"></label>
        <label class="studio-field studio-label">Texto<input class="studio-input" name="banners[<?= $i ?>][text]" maxlength="80" value="<?= $e($item['text'] ?? '') ?>"></label>
        <label class="studio-field studio-label">Botão<input class="studio-input" name="banners[<?= $i ?>][button]" maxlength="40" value="<?= $e($item['button'] ?? '') ?>" placeholder="Ver coleção"></label>
        <label class="studio-field studio-label">Leva para<input class="studio-input" name="banners[<?= $i ?>][link]" list="site-destinos" value="<?= $e($item['link'] ?? '') ?>" placeholder="/categoria/skate"></label>
        <label class="studio-field studio-label">Cor do texto<select class="studio-select" name="banners[<?= $i ?>][tone]"><option value="light">Escuro, para imagem clara</option><option value="dark" <?= ($item['tone'] ?? '') === 'dark' ? 'selected' : '' ?>>Branco, para imagem escura</option></select></label>
        <label class="studio-check"><input type="checkbox" name="banners[<?= $i ?>][script]" value="1" <?= empty($item['script']) ? '' : 'checked' ?>>Título com a letra especial da marca</label>
    </div>
    <?php $this->insert('components/site/partials/controls') ?>
</li>
