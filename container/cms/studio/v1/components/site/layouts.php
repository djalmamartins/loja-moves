<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
// Os grupos na ordem de Layouts::GROUPS. O Padrão e os layouts sem ramo vêm antes.
$groups = [];
foreach (['', ...Layouts::GROUPS] as $group) {
    if ($inside = array_keys(array_filter($layouts, static fn(array $layout): bool => (in_array($layout['group'], Layouts::GROUPS, true) ? $layout['group'] : '') === $group))) {
        $groups[$group] = $inside;
    }
}
$back = $previous ? $layouts[$previous]['name'] : '';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Layouts</h1><p class="studio-page-description">Escolha o modelo do seu ramo. Ele muda as telas, as cores e as fontes da loja. Seus produtos, textos e menus continuam os mesmos. A altura dos banners do topo fica em <a href="<?= url('/painel/slides') ?>">Banners</a>.</p></div>
    <?php if ($previous): ?><div class="studio-page-actions"><form method="post" action="<?= url('/painel/site/layouts') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="back"><button class="studio-btn" data-confirm-submit="Voltar a loja para o layout <?= $e($back) ?>?">Voltar para <?= $e($back) ?></button></form></div><?php endif; ?></section>
<?php $card = static function (string $slug) use ($layouts, $active, $e): void { $layout = $layouts[$slug]; $on = $slug === $active; $cover = Layouts::cover($slug); ?><li class="layout-card<?= $on ? ' is-active' : '' ?>" data-layout-card="<?= $e(implode(' ', [$layout['name'], $layout['segment'], $layout['group'], $layout['words'], ...array_keys($layout['kit']['categories'] ?? []), ...array_merge(...array_values($layout['kit']['categories'] ?? []))])) ?>">
        <div class="layout-card__cover"><?php if ($cover): ?><img src="<?= $e($cover) ?>" alt="" width="960" height="720" loading="lazy"><?php else: ?><iframe src="<?= url("/painel/site/layouts/previa/{$slug}") ?>" title="" tabindex="-1" aria-hidden="true" loading="lazy"></iframe><?php endif; ?></div>
        <div class="layout-card__body"><div class="layout-card__name"><h3><?= $e($layout['name']) ?></h3><?php if ($on): ?><span class="studio-badge success">Na loja</span><?php elseif (!$layout['free']): ?><span class="studio-badge primary no-dot">Liberado</span><?php endif; ?></div><p class="layout-card__segment"><?= $e($layout['segment']) ?></p>
            <a class="studio-btn<?= $on ? '' : ' primary' ?>" href="<?= url("/painel/site/layouts?ver={$slug}") ?>" aria-label="Ver o layout <?= $e($layout['name']) ?>"><?= $on ? 'Ver o layout' : 'Ver com os meus produtos' ?></a></div>
    </li><?php }; ?>
<div class="layout-find"><label class="layout-find__search"><ion-icon name="search-outline"></ion-icon><input type="search" data-layout-search placeholder="Busque pelo seu ramo: pizzaria, ótica, pneus" aria-label="Buscar um ramo"></label>
    <div class="layout-find__groups" role="group" aria-label="Grupo de ramos"><button type="button" data-layout-group="" aria-pressed="true">Todos</button><?php foreach (array_keys($groups) as $n => $group): if ($group !== ''): ?><button type="button" data-layout-group="ramo-<?= $n ?>" aria-pressed="false"><?= $e($group) ?></button><?php endif; endforeach; ?></div></div>
<?php foreach ($groups as $group => $slugs): $n = array_search($group, array_keys($groups), true); ?><section class="layout-group" id="ramo-<?= $n ?>" aria-labelledby="ramo-<?= $n ?>-nome" data-layout-section><h2 id="ramo-<?= $n ?>-nome"><?= $group === '' ? 'Para qualquer loja' : $e($group) ?></h2><ul class="layout-list"><?php foreach ($slugs as $slug) $card($slug); ?></ul></section><?php endforeach; ?>
<p class="cms-hint" data-layout-none role="status" hidden>Nenhum modelo com esse nome. Tente outra palavra ou comece por um ramo parecido.</p>
<?php if ($offers): ?><section class="layout-group" aria-labelledby="layouts-moves"><h2 id="layouts-moves">Layouts da <?= $e(cms('maker')) ?></h2><p class="cms-hint">Peça o layout e a <?= $e(cms('maker')) ?> combina o pagamento e libera na sua loja.</p><ul class="layout-list">
    <?php foreach ($offers as $offer): ?><li class="layout-card">
        <div class="layout-card__cover"><?php if ($offer['image']): ?><img src="<?= $e($offer['image']) ?>" alt="" width="800" height="600" loading="lazy"><?php endif; ?></div>
        <div class="layout-card__body"><div class="layout-card__name"><h3><?= $e($offer['name']) ?></h3><strong><?= Money::format(Money::cents($offer['price'])) ?></strong></div><p class="layout-card__segment"><?= $e($offer['segment']) ?></p><p><?= $e($offer['description']) ?></p>
            <div class="layout-card__actions"><a class="studio-btn primary" href="<?= $e($ask($offer['name'])) ?>" target="_blank" rel="noopener">Pedir à <?= $e(cms('maker')) ?></a><?php if ($offer['demo']): ?><a class="studio-btn" href="<?= $e($offer['demo']) ?>" target="_blank" rel="noopener">Ver demonstração</a><?php endif; ?></div></div>
    </li><?php endforeach; ?>
</ul></section><?php endif; ?>
