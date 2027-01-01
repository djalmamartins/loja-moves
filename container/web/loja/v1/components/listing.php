<?php
use Source\Controllers\Web\Store as Page;
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Store;

$this->layout('layouts/loja', ['search' => $search]);
$e = static fn($v): string => htmlspecialchars((string)$v);
$link = static fn(array $change): string => url($path) . (($q = http_build_query(array_filter(array_replace($query, $change)))) ? "?{$q}" : '');
$toggle = static function (string $name, string $value) use ($options, $link): string {
    $next = $options;
    if (($next[$name] ?? null) === $value) unset($next[$name]); else $next[$name] = $value;
    return $link(['f' => $next]);
};
// Lista comprida vira um campo de escolha. Cor continua em botões, para se ver a amostra.
$long = static fn(array $values, array $swatches): bool => count($values) > 12 && !$swatches;
// O valor escolhido numa lista comprida, como o aparelho, aparece no título do filtro, que no celular fica fechado para os produtos virem logo.
$picked = array_filter($options, static fn(string $name): bool => $long($available[$name] ?? [], Store::profile("options.{$name}.swatches", [])), ARRAY_FILTER_USE_KEY);
$filtered = array_diff_key($query, ['marca' => 1, 'f' => 1]) || array_diff_key($options, $picked);
?>
<?php if ($brand) $this->insert('components/partials/brand-head', ['brand' => $brand, 'e' => $e]) ?>
<?php $this->insert('components/partials/banners', ['banners' => $banners]) ?>
<div class="wrap listing">
    <header class="listing__head"><div><?php if (!$brand): ?><h1><?= $e($title) ?></h1><?php endif; ?><?php if ($category?->description): ?><p><?= $e($category->description) ?></p><?php endif; ?></div>
        <form method="get" action="<?= url($path) ?>"><?php foreach ($query as $key => $value): if ($key === 'ordem') continue; foreach (is_array($value) ? $value : [null => $value] as $k => $v): ?><input type="hidden" name="<?= $e(is_array($value) ? "{$key}[{$k}]" : $key) ?>" value="<?= $e($v) ?>"><?php endforeach; endforeach; ?>
            <label>Ordenar por <select name="ordem" data-autosubmit><?php foreach (Catalog::SORTS as $key => [$label]): ?><option value="<?= $key ?>" <?= $sort === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label></form></header>
    <details class="filters" <?= $filtered ? 'open' : '' ?>><summary>Filtrar<?= $picked ? ': ' . $e(implode(', ', $picked)) : '' ?></summary>
        <?php foreach ($available as $name => $values): $swatches = Store::profile("options.{$name}.swatches", []); ?><fieldset><legend><?= $e($name) ?></legend><?php if ($long($values, $swatches)): ?><form method="get" action="<?= url($path) ?>"><?php foreach (array_diff_key($query, ['f' => 1]) as $key => $value): ?><input type="hidden" name="<?= $e($key) ?>" value="<?= $e($value) ?>"><?php endforeach; foreach (array_diff_key($options, [$name => 1]) as $key => $value): ?><input type="hidden" name="f[<?= $e($key) ?>]" value="<?= $e($value) ?>"><?php endforeach; ?><select name="f[<?= $e($name) ?>]" aria-label="<?= $e($name) ?>" data-autosubmit><option value="">Todos</option><?php foreach ($values as $value): ?><option <?= ($options[$name] ?? null) === $value ? 'selected' : '' ?>><?= $e($value) ?></option><?php endforeach; ?></select></form></fieldset><?php continue; endif; ?><div class="choices"><?php foreach ($values as $value): $on = ($options[$name] ?? null) === $value; ?><a class="choice" rel="nofollow" href="<?= $e($toggle($name, $value)) ?>" <?= $on ? 'aria-current="true"' : '' ?>><?php if (isset($swatches[$value])): ?><i style="background:<?= $swatches[$value] ?>"></i><?php endif; ?><?= $e($value) ?></a><?php endforeach; ?></div></fieldset><?php endforeach; ?>
        <?php if (count($brands) > 1 && !$category): ?><fieldset><legend>Marca</legend><div class="choices"><?php foreach ($brands as $one): $on = ($query['marca'] ?? '') === $one->brand; ?><a class="choice" rel="nofollow" href="<?= $e($link(['marca' => $on ? null : $one->brand])) ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $e($one->brand) ?></a><?php endforeach; ?></div></fieldset><?php endif; ?>
        <form class="filters__price" method="get" action="<?= url($path) ?>"><?php foreach ($options as $k => $v): ?><input type="hidden" name="f[<?= $e($k) ?>]" value="<?= $e($v) ?>"><?php endforeach; ?><?php foreach (['q', 'marca'] as $key): if (!empty($query[$key])): ?><input type="hidden" name="<?= $key ?>" value="<?= $e($query[$key]) ?>"><?php endif; endforeach; ?>
            <fieldset><legend>Preço</legend><label>De <input name="de" inputmode="decimal" value="<?= $e($query['de'] ?? '') ?>" placeholder="0"></label><label>Até <input name="ate" inputmode="decimal" value="<?= $e($query['ate'] ?? '') ?>" placeholder="500"></label></fieldset>
            <label class="check"><input type="checkbox" name="estoque" value="1" <?= !empty($query['estoque']) ? 'checked' : '' ?>>Só com estoque</label><button class="button button--line">Aplicar</button></form>
        <?php if ($query): ?><a class="filters__clear" href="<?= url($path) ?>">Limpar filtros</a><?php endif; ?>
    </details>
    <section aria-label="Produtos"><?php if ($wholes): ?><div class="listing__wholes"><header><div><h2>Conjuntos</h2><p class="hint">Escolha as opções de cada peça e leve o conjunto.</p></div><?php if ($products && count($wholes) > Page::WHOLES): ?><a href="<?= url('/kits') ?>">Ver todos</a><?php endif; ?></header><div class="grid grid--three"><?php foreach (($products ? array_slice($wholes, 0, Page::WHOLES) : $wholes) as $kit) $this->insert('components/partials/card', ['item' => Bundles::card($kit)]); ?></div></div><?php if ($products): ?><h2>Peças separadas</h2><?php endif; ?><?php endif; ?>
        <?php if ($products || !$wholes): ?><p class="listing__count"><?= $total . ' ' . (Layouts::sale() === 'cart' ? 'produto' : 'serviço') . ($total === 1 ? '' : 's') ?></p><?php endif; ?>
        <?php if (!$products && !$wholes): ?><div class="empty"><h2>Nada por aqui com esses filtros</h2><p>Tente outra busca ou veja tudo o que temos.</p><a class="button" href="<?= url('/loja') ?>">Ver <?= Layouts::sale() === 'cart' ? 'todos os produtos' : 'todos os serviços' ?></a></div><?php endif; ?>
        <div class="grid grid--three"><?php foreach ($products as $item) $this->insert('components/partials/card', ['item' => $item]); ?></div>
        <?php if ($pages > 1): ?><nav class="pages" aria-label="Páginas"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= $e($link(['p' => $i > 1 ? $i : null])) ?>" <?= $i === $pageNumber ? 'aria-current="page"' : '' ?>><?= $i ?></a><?php endfor; ?></nav><?php endif; ?></section>
</div>
