<?php
/** O quadro de um vídeo em pé: capa, vídeo sem som que reels.js põe por cima e o toque que abre a tela cheia. */
use Source\Services\Shop\ReelNumbers;
use Source\Services\Shop\Reels;
use Source\Services\Shop\Site;

$e = static fn($v): string => htmlspecialchars((string)$v);
$buys = Reels::sells();
$buy = static fn(object $product): string => $buys && $product->available ? url("/reels/produto/{$product->slug}") : '';
$many = count($video['products'] ?? []) > 1 ? array_map(static fn(object $p): array => ['id' => (int)$p->id, 'name' => $p->name, 'url' => url("/produto/{$p->slug}"), 'image' => $p->image ? image($p->image, 160, 160) : '', 'price' => Reels::price($p), 'buy' => $buy($p)], $video['products']) : [];
$sound = Reels::sound($video['player']);
$name = $e($video['title'] !== '' ? $video['title'] : 'Vídeo da loja');
?>
<div class="reel" data-reel-frame<?= $sound === false ? ' data-silent' : '' ?> data-src="<?= $e($video['player']) ?>" data-title="<?= $e($video['title']) ?>"<?= !empty($video['id']) && ReelNumbers::on() ? " data-reel-number=\"{$video['id']}\"" . ($video['product'] ? " data-reel-main=\"{$video['product']->id}\"" : '') : '' ?><?= $video['product'] && $buy($video['product']) !== '' ? ' data-buy="' . $buy($video['product']) . '"' : '' ?><?= $many ? ' data-products="' . $e(json_encode($many, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"' : '' ?>><img src="<?= $e(Site::picture($video['image'], 540, 960)) ?>" alt="" width="540" height="960" loading="lazy" decoding="async"><button class="reel__open" type="button" data-reel-open aria-label="Ver em tela cheia: <?= $name ?>"><i><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></i></button><button class="reel__sound" type="button" data-reel-sound hidden></button><button class="reel__pause" type="button" data-reel-pause hidden></button></div>
