<?php
use Source\Services\Shop\Site;

$image = (string)($item['image'] ?? '');
?>
<li class="cms-card" data-row>
    <?php $this->insert('components/site/partials/picture', ['id' => "foto-{$i}", 'name' => "gallery[{$i}][image]", 'file' => "gallery_file[{$i}]", 'value' => $image, 'src' => $image === '' ? '' : Site::picture($image, 400, 400)]) ?>
    <div class="cms-card__fields"><label class="studio-field studio-label">Leva para<input class="studio-input" name="gallery[<?= $i ?>][link]" list="site-destinos" value="<?= htmlspecialchars((string)($item['link'] ?? '')) ?>" placeholder="Vazio não abre nada"></label></div>
    <?php $this->insert('components/site/partials/controls') ?>
</li>
