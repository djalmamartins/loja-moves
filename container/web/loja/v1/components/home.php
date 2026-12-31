<?php
use Source\Services\Shop\Site;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$lines = static fn(string $text): string => implode('<br>', array_map(static fn(string $line): string => '<span>' . htmlspecialchars($line) . '</span>', explode(' / ', $text)));
$destinations = null;
?>
<?php if (!$slides || !in_array('hero', array_column($sections, 'type'), true)): ?><h1 class="visually-hidden"><?= $e(CONF_SITE_NAME) ?></h1><?php endif; ?>
<?php foreach ($sections as $s): if ($preview) ob_start(); switch ($s['type']):
case 'hero': ?>
<?php if ($slides): ?><section class="hero" data-carousel aria-label="Destaques">
    <?php foreach ($slides as $i => $slide): $tag = $i ? 'h2' : 'h1'; ?><article class="hero__slide hero__slide--<?= $e($slide->position) ?><?= $slide->cover_mobile ? ' hero__slide--tall' : '' ?><?= $slide->show_text ? '' : ' hero__slide--whole' ?>" <?= $i ? 'hidden' : '' ?>>
        <?php if ($slide->cover): ?><picture><?php if ($slide->cover_mobile): ?><source media="(max-width:900px)" srcset="<?= image($slide->cover_mobile, 1080, 1350) ?>"><?php endif; ?><img src="<?= image($slide->cover, 1920, 850) ?>" alt="" width="1920" height="850" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>></picture><?php endif; ?>
        <?php if (!$slide->show_text): ?><<?= $tag ?> class="visually-hidden"><?= $e($slide->title) ?></<?= $tag ?>><?php if ($slide->link): ?><a class="hero__link" href="<?= $e(Site::href($slide->link)) ?>" aria-label="<?= $e($slide->title) ?>"></a><?php endif; ?><?php else: ?><div class="wrap"><div class="hero__text"><<?= $tag ?> class="script"><?= $lines($slide->title) ?></<?= $tag ?>><?php if ($slide->subtitle): ?><p><?= $e($slide->subtitle) ?></p><?php endif; ?><?php if ($slide->link): ?><a class="button button--accent" href="<?= $e(str_starts_with($slide->link, '/') ? url($slide->link) : $slide->link) ?>"><?= $e($slide->button ?: 'Ver produtos') ?><svg><use href="#i-arrow"/></svg></a><?php endif; ?></div></div><?php endif; ?>
    </article><?php endforeach; ?>
    <?php if (count($slides) > 1): ?><button class="hero__arrow" type="button" data-step="-1" aria-label="Destaque anterior"><svg><use href="#i-left"/></svg></button><button class="hero__arrow hero__arrow--next" type="button" data-step="1" aria-label="Próximo destaque"><svg><use href="#i-right"/></svg></button>
    <div class="hero__dots"><?php foreach ($slides as $i => $slide): ?><button type="button" aria-label="Destaque <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>></button><?php endforeach; ?></div><?php endif; ?>
</section><?php endif; ?>
<?php break; case 'benefits': ?>
<?php if ($s['items']): ?><section class="benefits"><div class="wrap"><?php foreach ($s['items'] as [$icon, $title, $text]): ?><div><svg aria-hidden="true"><use href="#i-<?= $icon ?>"/></svg><p><strong><?= $e($title) ?></strong><?= $e($text) ?></p></div><?php endforeach; ?></div></section><?php endif; ?>
<?php break; case 'tiles': ?>
<?php if ($s['items']): ?><section class="tiles wrap" aria-label="Categorias"><?php foreach ($s['items'] as $tile): ?><a href="<?= url("/categoria/{$tile->slug}") ?>"><img src="<?= image($tile->image, 800, 800) ?>" alt="" width="800" height="800" loading="lazy"><strong><?= $e($tile->name) ?><svg><use href="#i-arrow"/></svg></strong></a><?php endforeach; ?></section><?php endif; ?>
<?php break; case 'products': ?>
<?php if ($s['items']) $this->insert('components/partials/shelf', ['eyebrow' => $s['eyebrow'], 'title' => $s['title'], 'items' => $s['items'], 'more' => $s['more']]); ?>
<?php break; case 'banners': ?>
<?php if ($s['items']): ?><section class="banners" aria-label="Coleções"><?php foreach ($s['items'] as $banner): ?><div class="banner banner--<?= $e($banner['tone']) ?>"><img src="<?= $e(Site::picture($banner['image'], 1200, 650)) ?>" alt="" width="1200" height="650" loading="lazy"><div><h2 <?= empty($banner['script']) ? '' : 'class="script"' ?>><?= $lines($banner['title']) ?></h2><?php if ($banner['text']): ?><p class="script"><?= $e($banner['text']) ?></p><?php endif; ?><a class="button" href="<?= $e(Site::href($banner['link']) ?? url('/loja')) ?>"><?= $e($banner['button'] ?: 'Ver coleção') ?><svg><use href="#i-arrow"/></svg></a></div></div><?php endforeach; ?></section><?php endif; ?>
<?php break; case 'text': ?>
<?php if ($s['text'] !== ''): ?><section class="manifesto"><div class="wrap"><h2><?= $e($s['title']) ?></h2><div><p><?= $e($s['text']) ?></p><?php if ($s['button'] !== '' && ($to = Site::href($s['link']))): ?><a class="button button--accent" href="<?= $e($to) ?>"><?= $e($s['button']) ?></a><?php endif; ?></div></div></section><?php endif; ?>
<?php break; case 'gallery': ?>
<?php if ($s['title'] !== '' && ($s['items'] || $s['photos'])): ?><section class="community"><div class="wrap"><div class="community__text"><svg aria-hidden="true"><use href="#i-instagram"/></svg><p><strong><?= $e($s['title']) ?></strong><?= $e($s['text']) ?></p></div><div class="community__photos"><?php foreach ($s['items'] as $photo): $image = '<img src="' . $e(Site::picture($photo['image'], 400, 400)) . '" alt="" width="400" height="400" loading="lazy">'; $to = Site::href($photo['link']); ?><?php if (!$to): ?><span><?= $image ?></span><?php else: $external = !str_starts_with($photo['link'], '/'); $destinations ??= Site::destinations(); ?><a href="<?= $e($to) ?>" <?= $external ? 'target="_blank" rel="noopener"' : '' ?> aria-label="<?= $e($destinations[$photo['link']] ?? 'Foto da galeria') ?>"><?= $image ?></a><?php endif; ?><?php endforeach; ?><?php foreach ($s['photos'] as $photo): ?><a href="<?= url("/produto/{$photo->slug}") ?>"><img src="<?= image($photo->image, 300, 300) ?>" alt="<?= $e($photo->name) ?>" width="300" height="300" loading="lazy"></a><?php endforeach; ?></div></div></section><?php endif; ?>
<?php break; endswitch;
if ($preview): $html = trim((string)ob_get_clean()); ?><div data-section="<?= $e($s['id']) ?>" style="display:contents"><?= $html !== '' ? $html : '<p class="wrap" style="margin-block:24px;padding:28px;border:2px dashed var(--line);color:var(--muted);text-align:center">' . $e(\Source\Services\Shop\HomePage::TYPES[$s['type']][0]) . ': ainda sem nada para mostrar. O cliente não vê esta caixa.</p>' ?></div><?php endif; endforeach; ?>
<?php if ($empty): ?><section class="wrap section empty"><h2>A loja está sendo montada</h2><p>Os primeiros produtos chegam em breve.</p></section><?php endif; ?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => CONF_SITE_NAME, 'url' => url('/'), 'potentialAction' => ['@type' => 'SearchAction', 'target' => url('/loja') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
