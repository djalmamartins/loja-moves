<?php
/** Banner só de imagem: a faixa de todas as páginas e o topo da categoria. O título é lido por quem não enxerga a imagem. */
use Source\Services\Shop\Banners;
use Source\Services\Shop\Site;

[, , , [$width, $height], [$mobileWidth, $mobileHeight]] = Banners::PLACES[$banner->place];
$to = $banner->link ? Site::href($banner->link) : null;
$tag = $to ? 'a' : 'div';
?>
<<?= $tag ?> class="page-banner page-banner--<?= $banner->place ?>"<?= $to ? ' href="' . htmlspecialchars($to) . '"' : '' ?>><picture><?php if ($banner->cover_mobile): ?><source media="(max-width:900px)" srcset="<?= image($banner->cover_mobile, $mobileWidth, $mobileHeight) ?>" width="<?= $mobileWidth ?>" height="<?= $mobileHeight ?>"><?php endif; ?><img src="<?= image($banner->cover, $width, $height) ?>" alt="<?= htmlspecialchars($banner->title) ?>" width="<?= $width ?>" height="<?= $height ?>"<?= empty($later) ? '' : ' loading="lazy"' ?>></picture></<?= $tag ?>>
