<?php /** Escolha de imagem: envio do computador ou biblioteca. $id, $name, $file, $value e $src vêm de quem inclui. */ ?>
<div class="cms-picture" data-picture>
    <img id="<?= $id ?>-foto" src="<?= htmlspecialchars($src) ?>" alt="" <?= $src === '' ? 'class="is-empty"' : '' ?>>
    <input type="hidden" id="<?= $id ?>" name="<?= $name ?>" value="<?= htmlspecialchars($value) ?>">
    <div><label class="studio-btn sm"><input type="file" name="<?= $file ?>" accept="image/jpeg,image/png,image/webp" data-picture-file><ion-icon name="cloud-upload-outline"></ion-icon><?= $src === '' ? 'Enviar imagem' : 'Trocar imagem' ?></label><button class="studio-btn sm" type="button" data-media-picker data-media-target="#<?= $id ?>" data-media-preview="#<?= $id ?>-foto"><ion-icon name="images-outline"></ion-icon>Biblioteca</button></div>
</div>
