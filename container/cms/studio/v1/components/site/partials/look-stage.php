<?php /** Prévia ao lado do formulário de um visual. $preview e $title vêm de quem inclui. */ ?>
<div class="home-editor__stage">
    <div class="home-stage__bar"><div role="group" aria-label="Tamanho da prévia"><button type="button" data-look-device="desktop" aria-pressed="true"><ion-icon name="desktop-outline"></ion-icon>Computador</button><button type="button" data-look-device="phone" aria-pressed="false"><ion-icon name="phone-portrait-outline"></ion-icon>Celular</button></div><a href="<?= $preview ?>" target="_blank" rel="noopener"><ion-icon name="open-outline"></ion-icon>Abrir a prévia</a></div>
    <div class="home-stage__view" data-look-stage data-title="<?= $title ?>"></div>
</div>
