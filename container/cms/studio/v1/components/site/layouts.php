<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$back = $previous ? $layouts[$previous]['name'] : '';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Layouts</h1><p class="studio-page-description">O layout muda as telas, as cores e as fontes da loja. Produtos, textos, menus e página inicial continuam os mesmos.</p></div>
    <?php if ($previous): ?><div class="studio-page-actions"><form method="post" action="<?= url('/painel/site/layouts') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="back"><button class="studio-btn" data-confirm-submit="Voltar a loja para o layout <?= $e($back) ?>?">Voltar para <?= $e($back) ?></button></form></div><?php endif; ?></section>
<section class="layout-group" aria-labelledby="layouts-instalados"><h2 id="layouts-instalados">Prontos para usar</h2><ul class="layout-list">
    <?php foreach ($layouts as $slug => $layout): $on = $slug === $active; $cover = Layouts::cover($slug); ?><li class="layout-card<?= $on ? ' is-active' : '' ?>">
        <div class="layout-card__cover"><?php if ($cover): ?><img src="<?= $e($cover) ?>" alt="" width="800" height="600" loading="lazy"><?php else: ?><iframe src="<?= url("/painel/site/layouts/previa/{$slug}") ?>" title="" tabindex="-1" aria-hidden="true" loading="lazy"></iframe><?php endif; ?></div>
        <div class="layout-card__body"><div class="layout-card__name"><h3><?= $e($layout['name']) ?></h3><?php if ($on): ?><span class="studio-badge success">Na loja</span><?php elseif (!$layout['free']): ?><span class="studio-badge primary no-dot">Liberado</span><?php endif; ?></div><p class="layout-card__segment"><?= $e($layout['segment']) ?></p><p><?= $e($layout['description']) ?></p>
            <a class="studio-btn<?= $on ? '' : ' primary' ?>" href="<?= url("/painel/site/layouts?ver={$slug}") ?>"><?= $on ? 'Ver o layout' : 'Ver com os meus produtos' ?></a></div>
    </li><?php endforeach; ?>
</ul></section>
<?php if ($offers): ?><section class="layout-group" aria-labelledby="layouts-moves"><h2 id="layouts-moves">Layouts da <?= $e(cms('maker')) ?></h2><p class="cms-hint">Peça o layout e a <?= $e(cms('maker')) ?> combina o pagamento e libera na sua loja.</p><ul class="layout-list">
    <?php foreach ($offers as $offer): ?><li class="layout-card">
        <div class="layout-card__cover"><?php if ($offer['image']): ?><img src="<?= $e($offer['image']) ?>" alt="" width="800" height="600" loading="lazy"><?php endif; ?></div>
        <div class="layout-card__body"><div class="layout-card__name"><h3><?= $e($offer['name']) ?></h3><strong><?= Money::format(Money::cents($offer['price'])) ?></strong></div><p class="layout-card__segment"><?= $e($offer['segment']) ?></p><p><?= $e($offer['description']) ?></p>
            <div class="layout-card__actions"><a class="studio-btn primary" href="<?= $e($ask($offer['name'])) ?>" target="_blank" rel="noopener">Pedir à <?= $e(cms('maker')) ?></a><?php if ($offer['demo']): ?><a class="studio-btn" href="<?= $e($offer['demo']) ?>" target="_blank" rel="noopener">Ver demonstração</a><?php endif; ?></div></div>
    </li><?php endforeach; ?>
</ul></section><?php endif; ?>
