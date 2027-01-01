<?php
/** Pop-up da roleta. Aqui vai só o aviso para o roleta.js; o conteúdo vem do servidor na hora de mostrar. */
use Source\Services\Shop\Layouts;

$s = $wheel->settings;
?>
<script type="module" src="<?= Layouts::asset('js/roleta.js') ?>" data-wheel-popup></script>
<template id="roleta" data-url="<?= url("/roleta/{$wheel->id}") ?>" data-css="<?= Layouts::asset('css/roleta.css') ?>" data-id="<?= (int)$wheel->id ?>" data-trigger="<?= $e($s->trigger) ?>" data-delay="<?= (int)$s->delay ?>" data-again="<?= (int)$s->again ?>"><?php if ($s->trigger === 'button'): ?><div class="wheel-tab"><button class="button button--accent" type="button" data-wheel-open><?= $e($s->title) ?></button><button class="wheel-tab__close" type="button" aria-label="Esconder este botão">×</button></div><?php endif; ?></template>
