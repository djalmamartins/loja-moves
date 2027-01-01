<?php require __DIR__ . '/parts.php'; $mobile = $phone($slug); ?>
<section class="sample" style="--hue:<?= $e($model['color']) ?>"><div class="wrap sample__in">
    <p class="crumb"><a href="/layouts">Layouts</a> / <a href="/layouts?ramo=<?= $e(rawurlencode($model['group'])) ?>"><?= $e($model['group']) ?></a></p>
    <div class="sample__stage<?= $mobile ? ' sample__stage--two' : '' ?>"><img src="<?= $e($file($model['cover'])) ?>" alt="Página inicial do layout <?= $e($model['name']) ?> no computador" width="960" height="720"><?php if ($mobile): ?><img class="hero__phone" src="<?= $e($mobile) ?>" alt="A mesma página no celular" width="390" height="844"><?php endif; ?></div>
    <div class="sample__text"><h1><?= $e($model['name']) ?></h1><p class="lead"><?= $e($model['uses']) ?></p>
        <div class="actions"><a class="button primary big" href="<?= $start(['layout' => $slug]) ?>">Começar com este layout</a></div>
        <p class="small">A loja da imagem é um exemplo, com marca e produtos fictícios.</p></div>
</div></section>
<section class="wrap facts">
    <div><h2>O que muda na tela</h2><p><?= $e($model['about']) ?></p></div>
    <?php if ($model['categories']): ?><div><h2>Categorias que já vêm</h2><ul class="tags"><?php foreach ($model['categories'] as $category): ?><li><?= $e($category) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <div><h2>O que você pode mudar</h2><p>Logo, cores, letras, categorias, banners e a ordem da página inicial. Dá para trocar de layout depois sem perder os produtos.</p></div>
</section>
<?php if ($near): ?><section class="band wrap"><header class="head"><h2>Outros de <?= $e($model['group']) ?></h2></header><ul class="looks"><?php foreach ($near as $key => $item): echo $card($key, $item); endforeach; ?></ul></section><?php endif; ?>
