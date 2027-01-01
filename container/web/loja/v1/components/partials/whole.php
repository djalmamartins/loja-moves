<?php
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\SizeGuide;
use Source\Services\Shop\Store;

/** Modelo completo: uma página de produto em que cada peça tem o seu tamanho. O preço daqui é uma prévia: carrinho e pedido calculam de novo. */
$e = static fn($v): string => htmlspecialchars((string)$v);
$json = static fn(mixed $value): string => $e(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$match = $kit->match_option;
$guides = array_filter(array_combine(array_map(static fn(object $p): int => (int)$p->id, $kit->products), array_map(SizeGuide::of(...), $kit->products)));
$picked = [];
foreach ($kit->products as $piece) {
    foreach ($piece->variants as $variant) {
        if ((int)$variant->id === ($chosen[(int)$piece->id]['variant'] ?? 0)) $picked[(int)$piece->id] = $variant->options;
    }
}
$asked = (string)(array_column($picked, (string)$match)[0] ?? $value);
$open = in_array($asked, $kit->values, true) ? $asked : $kit->open;
$offer = Pricing::labels($kit->price, -(int)$kit->id);
// Pix e parcelas de cada total possível, para a página trocar sem recarregar.
$totals = [0];
foreach ($kit->products as $piece) {
    $prices = array_unique(array_map(static fn(object $v): int => Money::cents($v->price), $piece->variants));
    $totals = array_unique(array_merge(...array_map(static fn(int $sum): array => array_map(static fn(int $p): int => $sum + $p, $prices), $totals)));
}
$labels = [];
foreach (array_slice($totals, 0, 300) as $full) $labels[$full] = Pricing::labels($full - Money::percent($full, $kit->percent), -(int)$kit->id);
$shared = array_values(array_filter($kit->products[0]->categories, static fn(object $c): bool => $c->active && !array_filter($kit->products, static fn(object $p): bool => !in_array($c->id, array_column($p->categories, 'id')))))[0] ?? null;
$away = static fn(array $photo): bool => $photo['value'] !== '' && $photo['value'] !== $open;
$main = array_values(array_filter($kit->photos, static fn(array $p): bool => $open === '' || $p['value'] === $open))[0] ?? $kit->photos[0] ?? null;
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/conjunto.css') ?>">
<?php if ($guides) $this->insert('components/partials/size-assets') ?>
<nav class="wrap trail" aria-label="Você está em"><a href="<?= url('/') ?>">Início</a><?php if ($shared): ?><a href="<?= url("/categoria/{$shared->slug}") ?>"><?= $e($shared->name) ?></a><?php else: ?><a href="<?= url('/kits') ?>">Kits</a><?php endif; ?></nav>
<article class="wrap product whole">
    <div class="gallery"><div class="gallery__main"><?php if ($main): ?><img data-gallery-main src="<?= image($main['path'], 1200, $high = Layouts::height($main['path'], 1200)) ?>" alt="<?= $e($kit->name . ($main['value'] !== '' ? ", {$main['value']}" : '')) ?>" width="1200" height="<?= $high ?>" fetchpriority="high"><?php endif; ?></div>
        <?php if (count($kit->photos) > 1): ?><div class="gallery__thumbs"><?php foreach ($kit->photos as $i => $photo): ?><button type="button" data-value="<?= $e($photo['value']) ?>" data-full="<?= image($photo['path'], 1200, Layouts::height($photo['path'], 1200)) ?>" aria-label="Foto <?= $i + 1 ?><?= $photo['value'] !== '' ? ', ' . $e($photo['value']) : '' ?>"<?= $photo === $main ? ' aria-current="true"' : '' ?><?= $away($photo) ? ' hidden' : '' ?>><img src="<?= image($photo['path'], 200, $high = Layouts::height($photo['path'], 200)) ?>" alt="" width="200" height="<?= $high ?>"></button><?php endforeach; ?></div><?php endif; ?></div>
    <div class="product__info">
        <p class="whole__tag">Conjunto</p><h1><?= $e($kit->name) ?></h1><p class="product__subtitle"><?= $e(implode(' + ', array_map(static fn(object $p): string => $p->name, $kit->products))) ?></p>
        <?php if ($swap): ?><p class="notice">Troque o que quiser e confirme. O conjunto do carrinho só muda quando você confirmar.</p><?php endif; ?>
        <form action="<?= url('/carrinho/kit') ?>" method="post" data-ajax data-whole data-percent="<?= (float)$kit->percent ?>" data-match="<?= $e($match) ?>" data-labels="<?= $json((object)$labels) ?>"><?= csrf_input() ?><input type="hidden" name="kit" value="<?= (int)$kit->id ?>"><?php foreach ($swap as $id): ?><input type="hidden" name="replace[]" value="<?= (int)$id ?>"><?php endforeach; ?>
            <p class="price price--big"><?php if ((float)$kit->percent): ?><s data-whole-full><?= Money::format($kit->full) ?></s> <?php endif; ?><span data-whole-price><?= Money::format($kit->price) ?></span><small class="price__pix" data-whole-pix <?= $offer['pix'] ? '' : 'hidden' ?>><?= $offer['pix'] ?></small><small data-whole-installments <?= $offer['installments'] ? '' : 'hidden' ?>><?= $offer['installments'] ?></small></p>
            <?php if ((float)$kit->percent): ?><p class="whole__save"><?= Promotions::percentLabel($kit->percent) ?> de desconto levando as <?= count($kit->products) ?> peças</p><?php endif; ?>
            <?php if ($kit->values): $swatches = Store::profile("options.{$match}.swatches", []); ?><fieldset class="picker"><legend><?= $e($match) ?></legend><div class="choices"><?php foreach ($kit->values as $one): ?><label class="choice<?= in_array($one, $kit->sold, true) ? ' is-out' : '' ?>"><input type="radio" name="match" data-match value="<?= $e($one) ?>" <?= $one === $open ? 'checked' : '' ?>><?php if (isset($swatches[$one])): ?><i style="background:<?= $swatches[$one] ?>"></i><?php endif; ?><?= $e($one) ?></label><?php endforeach; ?></div></fieldset><?php endif; ?>
            <p class="whole__rest" data-whole-rest role="status"<?= $kit->out ? '' : ' hidden' ?>>Esgotado no momento.</p>
            <?php if ($guides) $this->insert('components/partials/size-button') ?>
            <?php foreach ($kit->products as $piece): $id = (int)$piece->id; $names = [];
                foreach ($piece->variants as $variant) foreach ($variant->options as $name => $one) if ($name !== $match) $names[$name][(string)$one] = (string)$one; ?>
            <section class="whole__piece" data-piece="<?= $id ?>" data-label="<?= $e($piece->label) ?>"<?php if (isset($guides[$id])): ?> data-fit-label="<?= $e($piece->label) ?>" data-fit="<?= $json($guides[$id]) ?>"<?php endif; ?><?php if ($piece->status === 'active'): ?> data-href="<?= url("/produto/{$piece->slug}") ?>"<?php endif; ?> data-variants="<?= $json(array_map(static fn(object $v): array => ['id' => (int)$v->id, 'sku' => $v->sku, 'options' => (object)array_map('strval', $v->options), 'cents' => Money::cents($v->price), 'available' => $v->available], $piece->variants)) ?>" aria-labelledby="peca-<?= $id ?>">
                <header><h2 id="peca-<?= $id ?>"><?= $e($piece->label) ?></h2><span class="price" data-piece-price><?= Money::format(Money::cents(Bundles::first($piece, $match, $open)->price)) ?></span></header>
                <?php foreach ($names as $name => $ones): $swatches = Store::profile("options.{$name}.swatches", []); ?><fieldset class="picker"><legend><?= $e($name) ?><span class="visually-hidden">, <?= $e($piece->label) ?></span></legend><div class="choices"><?php foreach (\Source\Services\Shop\Catalog::sortOptions((string)$name, array_values($ones)) as $one): ?><label class="choice"><input type="radio" name="op[<?= $id ?>][<?= $e($name) ?>]" data-option="<?= $e($name) ?>" value="<?= $e($one) ?>" <?= count($ones) === 1 || (string)($picked[$id][$name] ?? '') === $one ? 'checked' : '' ?>><?php if (isset($swatches[$one])): ?><i style="background:<?= $swatches[$one] ?>"></i><?php endif; ?><?= $e($one) ?></label><?php endforeach; ?></div></fieldset><?php endforeach; ?>
                <input type="hidden" name="variants[<?= $id ?>]" value="" data-variant><p class="whole__note" data-piece-note role="status"></p>
            </section><?php endforeach; ?>
            <button class="button button--big whole__buy" data-buy="<?= $buy = $swap ? 'Trocar no carrinho' : 'Colocar o conjunto no carrinho' ?>"<?= $kit->out ? ' disabled' : '' ?>><?= $kit->out ? 'Esgotado' : $buy ?></button><p class="field-error" data-form-error role="alert"></p>
            <?php if ($swap): ?><a class="whole__back" href="<?= url('/carrinho') ?>">Voltar sem trocar</a><?php endif; ?>
        </form>
        <?php foreach ($kit->products as $piece): $id = (int)$piece->id; ?><form class="alert-me" action="<?= url('/avise-me') ?>" method="post" data-ajax data-reset data-alert-piece="<?= $id ?>" hidden><?= csrf_input() ?><input type="hidden" name="variant_id" value=""><label for="avise-<?= $id ?>">Avise-me quando chegar: <span data-alert-name><?= $e($piece->label) ?></span></label><div><input id="avise-<?= $id ?>" type="email" name="email" autocomplete="email" placeholder="Seu e-mail" value="<?= $e($customer->email ?? '') ?>" required><button class="button button--line">Avisar</button></div><p class="hint">Usamos o e-mail só para este aviso.</p><p class="field-error" data-form-error role="alert"></p></form><?php endforeach; ?>
        <?php if ($apart = array_values(array_filter($kit->products, static fn(object $p): bool => $p->status === 'active'))): ?><p class="whole__apart">Quer só uma das peças? <?php foreach ($apart as $i => $piece): ?><?= $i ? ' · ' : '' ?><a href="<?= url("/produto/{$piece->slug}") ?>"><?= $e($piece->label) ?></a><?php endforeach; ?></p><?php endif; ?>
        <?php foreach ($kit->products as $piece): if ($piece->size_chart): ?><details class="fold"><summary>Medidas: <?= $e($piece->label) ?></summary><div class="scroll"><table><?php foreach ($piece->size_chart as $i => $row): ?><tr><?php foreach ($row as $cell): ?><<?= $i ? 'td' : 'th' ?>><?= $e($cell) ?></<?= $i ? 'td' : 'th' ?>><?php endforeach; ?></tr><?php endforeach; ?></table></div></details><?php endif; endforeach; ?>
        <?php $told = array_filter($kit->products, static fn(object $p): bool => trim(strip_tags((string)$p->description)) !== ''); if ($told || $kit->description): ?><details class="fold" open><summary>Descrição</summary><div class="rich"><?php if ($kit->description): ?><p><?= nl2br($e($kit->description)) ?></p><?php endif; ?><?php foreach ($told as $piece): ?><h3><?= $e($piece->name) ?></h3><?= $piece->description ?><?php endforeach; ?></div></details><?php endif; ?>
    </div>
</article>
