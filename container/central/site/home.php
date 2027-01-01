<?php
require __DIR__ . '/parts.php';
$home = $site['inicio'];
$picks = array_filter($models, static fn(string $slug): bool => $phone($slug) !== '', ARRAY_FILTER_USE_KEY);
// Começa por um ramo colorido; os outros seguem na ordem dos grupos.
$first = isset($picks['floricultura']) ? 'floricultura' : (string)array_key_first($picks);
$picks = array_intersect_key($picks, [$first => 1]) + $picks;
$shown = array_filter(array_map(static fn(string $slug): ?array => $models[$slug] ?? null, array_combine($site['layouts']['featured'], $site['layouts']['featured'])));
$total = count($models);
?>
<section class="hero" data-hero style="--hue:<?= $e($picks[$first]['color'] ?? $cms['color']) ?>"><div class="wrap hero__in">
    <div class="hero__text">
        <h1><?= $e($home['title']) ?></h1>
        <p class="lead"><?= $e($home['text']) ?></p>
        <?php if ($picks): ?><p class="hero__ask" id="eu-vendo">Eu vendo</p>
        <ul class="chips" aria-labelledby="eu-vendo"><?php foreach ($picks as $slug => $model): ?><li><a href="/layouts/<?= $e($slug) ?>" data-pick="<?= $e($slug) ?>" data-cover="<?= $e($file($model['cover'])) ?>" data-phone="<?= $e($phone($slug)) ?>" data-hue="<?= $e($model['color']) ?>" <?= $slug === $first ? 'aria-current="true"' : '' ?>><?= $e($model['name']) ?></a></li><?php endforeach; ?><li><a class="chips__all" href="/layouts">Outro ramo</a></li></ul><?php endif; ?>
        <div class="actions"><a class="button primary big" href="<?= $start(['layout' => $first]) ?>" data-start><?= $e($home['button']) ?></a><a class="more" href="/layouts/<?= $e($first) ?>" data-look>Ver este layout <?= $arrow ?></a></div>
        <?php if ($open && $settings->trial_days): ?><p class="hero__note">Teste por <?= (int)$settings->trial_days ?> dias, sem cartão.</p><?php endif; ?>
    </div>
    <?php if ($picks): ?><div class="hero__stage" aria-live="polite">
        <img class="hero__wide" src="<?= $e($file($picks[$first]['cover'])) ?>" alt="Loja de exemplo no computador, layout <?= $e($picks[$first]['name']) ?>" width="960" height="720">
        <img class="hero__phone" src="<?= $e($phone($first)) ?>" alt="A mesma loja no celular" width="390" height="844">
    </div><?php endif; ?>
</div></section>

<?php if ($home['panel']): ?>
<section class="band wrap" id="painel">
    <header class="head"><h2><?= $e($home['panel_title']) ?></h2><p><?= $e($home['panel_text']) ?></p></header>
    <div class="screens">
        <fieldset class="screens__list"><legend class="hide">Telas do painel</legend><?php foreach ($home['panel'] as $i => $item): ?><label><input type="radio" name="tela" <?= $i === 0 ? 'checked' : '' ?>><strong><?= $e($item['title']) ?></strong><span><?= $e($item['text']) ?></span></label><?php endforeach; ?></fieldset>
        <div class="screens__view"><?php foreach ($home['panel'] as $item): $src = \Source\Platform\Content::image($item['image']); ?><?php if ($src): ?><img src="<?= $e($src) ?>" alt="Painel: <?= $e($item['title']) ?>" width="1600" height="1012" loading="lazy"><?php else: ?><i></i><?php endif; ?><?php endforeach; ?><p class="small">Painel de uma loja de exemplo, com pedidos fictícios.</p></div>
    </div>
</section>
<?php endif; ?>

<?php if ($site['portfolio']['items']): ?>
<section class="band wrap" id="portfolio">
    <header class="head head--row"><div><h2><?= $e($site['portfolio']['title']) ?></h2><p><?= $e($site['portfolio']['text']) ?></p></div><?php if (count($site['portfolio']['items']) > 4): ?><a class="button" href="/portfolio">Ver o portfólio</a><?php endif; ?></header>
    <ul class="works"><?php foreach (array_slice($site['portfolio']['items'], 0, 4) as $item): echo $work($item); endforeach; ?></ul>
</section>
<?php endif; ?>

<?php if ($shown): ?>
<section class="band wrap" id="layouts">
    <header class="head head--row"><div><h2><?= $e($site['layouts']['title']) ?></h2><p><?= $e($site['layouts']['text']) ?></p></div><a class="button" href="/layouts">Ver os <?= $total ?> layouts</a></header>
    <ul class="looks"><?php foreach ($shown as $slug => $model): echo $card($slug, $model); endforeach; ?></ul>
</section>
<?php endif; ?>

<?php if ($groups): ?>
<section class="band band--soft"><div class="wrap">
    <header class="head head--row"><div><h2><?= $e($site['recursos']['title']) ?></h2><p><?= $e($site['recursos']['text']) ?></p></div><a class="button" href="/recursos">Ver os recursos</a></header>
    <div class="index" style="--count:<?= min(4, count($groups)) ?>"><?php foreach ($groups as $group => $items): ?><div><h3><?= $e($group) ?></h3><ul><?php foreach ($items as $item): ?><li><a href="/recursos#<?= $anchor($item['title']) ?>"><?= $e($item['title']) ?></a></li><?php endforeach; ?></ul></div><?php endforeach; ?></div>
</div></section>
<?php endif; ?>

<?php if ($plans): ?>
<section class="band wrap" id="planos">
    <header class="head head--row"><div><h2><?= $e($site['planos']['title']) ?></h2><p><?= $e($site['planos']['text']) ?></p></div><a class="button" href="/planos">Comparar planos</a></header>
    <?php $cards(); ?>
</section>
<?php endif; ?>

<?php if ($home['demo']): ?>
<section class="band wrap"><header class="head"><h2>Visite uma loja de demonstração</h2><p>Navegue, coloque no carrinho e veja como o seu cliente compra.</p></header>
    <ul class="demos"><?php foreach ($home['demo'] as $item): ?><li><a href="<?= $e($item['url']) ?>" target="_blank" rel="noopener"><strong><?= $e($item['title']) ?></strong><?= $arrow ?></a></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<?php $questions(); ?>

<section class="end"><div class="wrap end__in">
    <h2><?= $e($home['end_title']) ?></h2><p><?= $e($home['end_text']) ?></p>
    <div class="actions"><a class="button light big" href="/comecar"><?= $e($home['button']) ?></a><a class="more" href="/layouts">Ver os layouts <?= $arrow ?></a></div>
</div></section>
