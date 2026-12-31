<?php
use Source\Services\Shop\Site;

$e = static fn($v): string => htmlspecialchars((string)$v);
$image = (string)($item['image'] ?? '');
$name = "{$base}[items][{$i}]";
?>
<li class="home-item" data-row>
    <?php $this->insert('components/site/partials/picture', ['id' => "imagem-{$section}-{$i}", 'name' => "{$name}[image]", 'file' => '', 'value' => $image, 'src' => $image === '' ? '' : Site::picture($image, 600, 384)]) ?>
    <label class="studio-field studio-label">Linha de cima<input class="studio-input" name="<?= $name ?>[label]" maxlength="40" value="<?= $e($item['label'] ?? '') ?>" placeholder="Vazio não mostra"></label>
    <label class="studio-field studio-label">Título<input class="studio-input" name="<?= $name ?>[title]" maxlength="80" value="<?= $e($item['title'] ?? '') ?>" data-summary></label>
    <label class="studio-field studio-label">Texto<input class="studio-input" name="<?= $name ?>[text]" maxlength="120" value="<?= $e($item['text'] ?? '') ?>"></label>
    <label class="studio-field studio-label">Botão<input class="studio-input" name="<?= $name ?>[button]" maxlength="40" value="<?= $e($item['button'] ?? '') ?>" placeholder="Ver coleção"></label>
    <label class="studio-field studio-label">Leva para<input class="studio-input" name="<?= $name ?>[link]" list="site-destinos" maxlength="255" value="<?= $e($item['link'] ?? '') ?>" placeholder="/categoria/skate"></label>
    <label class="studio-field studio-label">Cor do texto<select class="studio-select" name="<?= $name ?>[tone]"><option value="light">Escuro, para imagem clara</option><option value="dark" <?= ($item['tone'] ?? '') === 'dark' ? 'selected' : '' ?>>Branco, para imagem escura</option></select></label>
    <label class="studio-check"><input type="checkbox" name="<?= $name ?>[script]" value="1" <?= empty($item['script']) ? '' : 'checked' ?>>Título com a letra especial da marca</label>
    <label class="studio-check"><input type="checkbox" name="<?= $name ?>[whole]" value="1" <?= empty($item['whole']) ? '' : 'checked' ?>><span>A arte já traz o texto<small>Aparece inteira, na largura do conteúdo, e vira o link. O título é lido para quem não enxerga a imagem.</small></span></label>
    <div><p class="cms-label">Arte no celular, 1080 × 1350 (opcional, só para arte com texto)</p><?php $mobile = (string)($item['image_mobile'] ?? ''); $this->insert('components/site/partials/picture', ['id' => "imagem-{$section}-{$i}-celular", 'name' => "{$name}[image_mobile]", 'file' => '', 'value' => $mobile, 'src' => $mobile === '' ? '' : Site::picture($mobile, 480, 600)]) ?><button class="studio-btn sm" type="button" data-picture-clear="#imagem-<?= $e($section) ?>-<?= $e($i) ?>-celular" style="margin-top:8px">Usar a do computador</button></div>
    <?php $this->insert('components/site/partials/controls') ?>
</li>
