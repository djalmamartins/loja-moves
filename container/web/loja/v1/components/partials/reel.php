<?php
/** O quadro de um vídeo em pé: capa, vídeo sem som que reels.js põe por cima e o toque que abre a tela cheia. */
use Source\Services\Shop\Reels;
use Source\Services\Shop\Site;

$e = static fn($v): string => htmlspecialchars((string)$v);
$name = $e($video['title'] !== '' ? $video['title'] : 'Vídeo da loja');
?>
<div class="reel" data-reel-frame data-src="<?= $e($video['player']) ?>" data-title="<?= $e($video['title']) ?>"<?= $video['product'] && $video['product']->available && Reels::sells() ? ' data-buy="' . url("/reels/produto/{$video['product']->slug}") . '"' : '' ?>><img src="<?= $e(Site::picture($video['image'], 540, 960)) ?>" alt="" width="540" height="960" loading="lazy" decoding="async"><button class="reel__open" type="button" data-reel-open aria-label="Ver em tela cheia: <?= $name ?>"><i><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></i></button><button class="reel__pause" type="button" data-reel-pause aria-label="Pausar os vídeos" hidden><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg></button></div>
