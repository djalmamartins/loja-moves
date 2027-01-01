<?php
// Estilo das coleções e a compra rápida: só nas páginas que usam, e uma vez por página.
use Source\Services\Shop\Layouts;

if (defined('LOJA_COMPRA')) {
    return;
}
define('LOJA_COMPRA', true);
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/colecao.css') ?>">
<script src="<?= Layouts::asset('js/compra.js') ?>" defer></script>
