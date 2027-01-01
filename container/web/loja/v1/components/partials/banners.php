<?php
/** Banners só de imagem no mesmo lugar: um fica como está; mais de um vira carrossel, com as setas e bolinhas do topo da página inicial. */
use Source\Services\Shop\Banners;

if (count($banners) === 1) {
    $this->insert('components/partials/banner', ['banner' => $banners[0]]);
    return;
}
?>
<?php if ($banners): ?><section class="page-banners" style="--slides:<?= count($banners) ?>" data-carousel<?= Banners::auto() ?> aria-label="Destaques">
    <?php foreach ($banners as $i => $banner): ?><div data-slide <?= $i ? 'hidden' : '' ?>><?php $this->insert('components/partials/banner', ['banner' => $banner, 'later' => $i > 0]) ?></div><?php endforeach; ?>
    <button class="hero__arrow hero__arrow--back" type="button" data-step="-1" aria-label="Destaque anterior"><svg aria-hidden="true"><use href="#i-left"/></svg></button><button class="hero__arrow hero__arrow--next" type="button" data-step="1" aria-label="Próximo destaque"><svg aria-hidden="true"><use href="#i-right"/></svg></button>
    <div class="hero__dots hero__dots--between"><?php foreach ($banners as $i => $banner): ?><button type="button" aria-label="Destaque <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>></button><?php endforeach; ?></div>
</section><?php endif; ?>
