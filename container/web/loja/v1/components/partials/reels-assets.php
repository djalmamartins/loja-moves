<?php
// Estilo e programa dos vídeos em pé: só nas páginas que têm um, e uma vez por página.
use Source\Services\Shop\Layouts;

if (defined('LOJA_REELS')) {
    return;
}
define('LOJA_REELS', true);
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/reels.css') ?>">
<script src="<?= Layouts::asset('js/reels.js') ?>" defer></script>
