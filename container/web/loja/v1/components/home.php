<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
use Source\Services\Sites\Modules;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$lines = static fn(string $text): string => implode('<br>', array_map(static fn(string $line): string => '<span>' . htmlspecialchars($line) . '</span>', explode(' / ', $text)));
$destinations = null;
$gallery = array_map(static function (array $photo) use (&$destinations): array {
    $link = $photo['link'] ?? '';
    $destinations ??= Site::destinations();
    return ['image' => $photo['image'], 'link' => $link, 'label' => $destinations[$link] ?? 'Foto da galeria'];
}, (array)Store::profile('gallery', []));
$tiles = array_values(array_filter($categories, static fn(object $c): bool => (bool)$c->image));
?>
<?php $blocks = array_keys(array_filter(Site::blocks())); if (!$slides || !in_array('hero', $blocks, true)): ?><h1 class="visually-hidden"><?= $e(CONF_SITE_NAME) ?></h1><?php endif; ?>
<?php foreach ($blocks as $block): switch ($block):
case 'hero': ?>
<?php if ($slides): ?><section class="hero" data-carousel aria-label="Destaques">
    <?php foreach ($slides as $i => $slide): $tag = $i ? 'h2' : 'h1'; ?><article class="hero__slide hero__slide--<?= $e($slide->position) ?><?= $slide->cover_mobile ? ' hero__slide--tall' : '' ?>" <?= $i ? 'hidden' : '' ?>>
        <?php if ($slide->cover): ?><picture><?php if ($slide->cover_mobile): ?><source media="(max-width:900px)" srcset="<?= image($slide->cover_mobile, 1080, 1350) ?>"><?php endif; ?><img src="<?= image($slide->cover, 1920, 850) ?>" alt="" width="1920" height="850" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>></picture><?php endif; ?>
        <div class="wrap"><div class="hero__text"><<?= $tag ?> class="script"><?= $lines($slide->title) ?></<?= $tag ?>><?php if ($slide->subtitle): ?><p><?= $e($slide->subtitle) ?></p><?php endif; ?><?php if ($slide->link): ?><a class="button button--accent" href="<?= $e(str_starts_with($slide->link, '/') ? url($slide->link) : $slide->link) ?>"><?= $e($slide->button ?: 'Saiba mais') ?><svg><use href="#i-arrow"/></svg></a><?php endif; ?></div></div>
    </article><?php endforeach; ?>
    <?php if (count($slides) > 1): ?><button class="hero__arrow" type="button" data-step="-1" aria-label="Destaque anterior"><svg><use href="#i-left"/></svg></button><button class="hero__arrow hero__arrow--next" type="button" data-step="1" aria-label="Próximo destaque"><svg><use href="#i-right"/></svg></button>
    <div class="hero__dots"><?php foreach ($slides as $i => $slide): ?><button type="button" aria-label="Destaque <?= $i + 1 ?>" <?= $i ? '' : 'aria-current="true"' ?>></button><?php endforeach; ?></div><?php endif; ?>
</section><?php endif; ?>
<?php break; case 'benefits': ?>
<?php if ($benefits = Store::profile('benefits', [])): ?><section class="benefits"><div class="wrap"><?php foreach ($benefits as [$icon, $title, $text]): ?><div><svg aria-hidden="true"><use href="#i-<?= $icon ?>"/></svg><p><strong><?= $e($title) ?></strong><?= $e($text) ?></p></div><?php endforeach; ?></div></section><?php endif; ?>
<?php break; case 'tiles': ?>
<?php if ($tiles): ?><section class="tiles wrap" aria-label="Categorias"><?php foreach (array_slice($tiles, 0, 4) as $tile): ?><a href="<?= url("/categoria/{$tile->slug}") ?>"><img src="<?= image($tile->image, 800, 800) ?>" alt="" width="800" height="800" loading="lazy"><strong><?= $e($tile->name) ?><svg><use href="#i-arrow"/></svg></strong></a><?php endforeach; ?></section><?php endif; ?>
<?php break; case 'featured': ?>
<?php if ($featured) $this->insert('components/partials/shelf', ['eyebrow' => Store::profile('texts.featured_eyebrow'), 'title' => Store::profile('texts.featured', 'Destaques'), 'items' => $featured]); ?>
<?php break; case 'banners': ?>
<?php if ($banners = Store::profile('banners')): ?><section class="banners" aria-label="Coleções"><?php foreach ($banners as $banner): ?><div class="banner banner--<?= $e($banner['tone']) ?>"><img src="<?= $e(Site::picture($banner['image'], 1200, 650)) ?>" alt="" width="1200" height="650" loading="lazy"><div><h2 <?= empty($banner['script']) ? '' : 'class="script"' ?>><?= $lines($banner['title']) ?></h2><?php if ($banner['text']): ?><p class="script"><?= $e($banner['text']) ?></p><?php endif; ?><a class="button" href="<?= $e(str_starts_with($banner['link'], '/') ? url($banner['link']) : $banner['link']) ?>"><?= $e($banner['button']) ?><svg><use href="#i-arrow"/></svg></a></div></div><?php endforeach; ?></section><?php endif; ?>
<?php break; case 'latest': ?>
<?php if ($latest) $this->insert('components/partials/shelf', ['eyebrow' => Store::profile('texts.latest_eyebrow'), 'title' => Store::profile('texts.latest', 'Novidades'), 'items' => $latest]); ?>
<?php break; case 'manifesto': ?>
<?php if ($manifesto = Store::profile('texts.manifesto')): ?><section class="manifesto"><div class="wrap"><h2><?= $e(Store::profile('texts.manifesto_title', '')) ?></h2><div><p><?= $e($manifesto) ?></p><?php foreach (Site::links([['Saiba mais', '/p/sobre']]) as $item): ?><a class="button button--accent" href="<?= $item['link'] ?>"><?= $item['label'] ?></a><?php endforeach; ?></div></div></section><?php endif; ?>
<?php break; case 'community': ?>
<?php if (($social = Store::profile('texts.social')) && ($gallery || $photos)): ?><section class="community"><div class="wrap"><div class="community__text"><svg aria-hidden="true"><use href="#i-instagram"/></svg><p><strong><?= $e($social) ?></strong><?= $e(Store::profile('texts.social_text')) ?></p></div><div class="community__photos"><?php foreach ($gallery as $photo): $image = '<img src="' . $e(Site::picture($photo['image'], 400, 400)) . '" alt="" width="400" height="400" loading="lazy">'; ?><?php if ($photo['link'] === ''): ?><span><?= $image ?></span><?php else: $external = !str_starts_with($photo['link'], '/'); ?><a href="<?= $e($external ? $photo['link'] : url($photo['link'])) ?>" <?= $external ? 'target="_blank" rel="noopener"' : '' ?> aria-label="<?= $e($photo['label']) ?>"><?= $image ?></a><?php endif; ?><?php endforeach; ?><?php if (!$gallery) foreach ($photos as $photo): ?><a href="<?= url("/produto/{$photo->slug}") ?>"><img src="<?= image($photo->image, 300, 300) ?>" alt="<?= $e($photo->name) ?>" width="300" height="300" loading="lazy"></a><?php endforeach; ?></div></div></section><?php endif; ?>
<?php break; endswitch; endforeach; ?>
<?php if (Modules::on('produtos') && !$latest && !$featured): ?><section class="wrap section empty"><h2>A loja está sendo montada</h2><p>Os primeiros produtos chegam em breve.</p></section><?php endif; ?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => CONF_SITE_NAME, 'url' => url('/')] + (Modules::on('produtos') ? ['potentialAction' => ['@type' => 'SearchAction', 'target' => url('/loja') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string']] : []), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
