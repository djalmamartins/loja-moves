<?php
/** Pedaços que as páginas do site de vendas repetem. Entra no começo de cada uma. */
$assets = '/container/central/assets/site/';
$phone = static fn(string $slug): string => is_file(dirname(__DIR__) . "/assets/site/celular/{$slug}.webp") ? $file("{$assets}celular/{$slug}.webp") : '';
$anchor = static fn(string $text): string => trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)iconv('UTF-8', 'ASCII//TRANSLIT', $text))), '-');
$start = static fn(array $more = []): string => '/comecar' . (array_filter($more) ? '?' . htmlspecialchars(http_build_query(array_filter($more))) : '');
$groups = [];
foreach ($site['recursos']['items'] as $item) {
    $groups[$item['group']][] = $item;
}
$short = static fn(mixed $value): string => number_format((float)$value, fmod((float)$value, 1.0) > 0 ? 2 : 0, ',', '.');
$tick = '<svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4.500 10.500 3.500 3.500 7.500-8"/></svg>';
$arrow = '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10h12m-5-5 5 5-5 5"/></svg>';
$card = static function (string $slug, array $model) use ($e, $file): string {
    $words = mb_strtolower("{$model['name']} {$model['uses']} {$model['words']} {$model['group']}");
    return '<li data-group="' . $e($model['group']) . '" data-words="' . $e($words) . '"><a class="look" href="/layouts/' . $e($slug) . '"><img src="' . $e($file($model['cover'])) . '" alt="" width="960" height="720" loading="lazy"><strong>' . $e($model['name']) . '</strong><span>' . $e($model['uses']) . '</span></a></li>';
};
/** Loja do portfólio, igual no Início e na página dela. */
$work = static function (array $item) use ($e, $arrow): string {
    [$wide, $small] = [\Source\Platform\Content::image($item['image'] ?? ''), \Source\Platform\Content::image($item['phone'] ?? '')];
    $stage = ($wide ? '<img src="' . $e($wide) . '" alt="" width="1600" height="1200" loading="lazy">' : '') . ($small ? '<img class="hero__phone" src="' . $e($small) . '" alt="" width="780" height="1688" loading="lazy">' : '');
    return '<li><a class="work" href="' . $e($item['url']) . '" target="_blank" rel="noopener">' . ($stage ? "<div class=\"work__stage\">{$stage}</div>" : '')
        . '<p class="small">' . $e($item['kind']) . '</p><h3>' . $e($item['title']) . '</h3><p class="work__text">' . $e($item['text']) . '</p><span class="more">Visitar a loja ' . $arrow . '<span class="hide">, abre em outra aba</span></span></a></li>';
};
/** Dúvidas, iguais no Início e em Planos. */
$questions = static function () use ($site, $e): void {
    if (!$site['duvidas']['items']) {
        return;
    } ?>
<section class="band wrap split" id="duvidas"><h2><?= $e($site['duvidas']['title']) ?></h2>
    <div class="faq"><?php foreach ($site['duvidas']['items'] as $item): ?><details><summary><?= $e($item['title']) ?></summary><p><?= nl2br($e($item['text'])) ?></p></details><?php endforeach; ?></div>
</section>
<?php };
/** Cartões dos planos, iguais no Início e em Planos. */
$cards = static function () use ($site, $plans, $highlight, $short, $e, $start): void {
    $off = (int)$site['planos']['annual_discount']; ?>
<div class="prices">
    <?php if ($off): ?><fieldset class="switch"><legend class="hide">Forma de pagar</legend><label><input type="radio" name="periodo" value="mensal" checked>Mensal</label><label><input type="radio" name="periodo" value="anual" data-year>Anual, <?= $off ?>% menos</label></fieldset><?php endif; ?>
    <ul class="plans" style="--count:<?= count($plans) ?>"><?php foreach ($plans as $plan): $best = (int)$plan->id === $highlight; $year = round((float)$plan->price * (100 - $off) / 100, 2); ?>
        <li class="plan<?= $best ? ' plan--best' : '' ?>">
            <p class="plan__tag"><?= $best ? $e($site['planos']['highlight_label']) : '' ?></p>
            <h3><?= $e($plan->name) ?></h3>
            <p class="plan__for"><?= $e($plan->description) ?></p>
            <p class="plan__price"><span class="month">R$ <b><?= $short($plan->price) ?></b> por mês</span><?php if ($off): ?><span class="year">R$ <b><?= $short($year) ?></b> por mês<small>R$ <?= $short($year * 12) ?> por ano</small></span><?php endif; ?></p>
            <ul class="plan__fits"><li><?= $plan->max_products === null ? '<b>Produtos</b> sem limite' : 'Até <b>' . number_format((int)$plan->max_products, 0, ',', '.') . '</b> ' . ((int)$plan->max_products === 1 ? 'produto' : 'produtos') ?></li><li><?= $plan->max_team === null ? '<b>Equipe</b> sem limite' : 'Até <b>' . (int)$plan->max_team . '</b> ' . ((int)$plan->max_team === 1 ? 'pessoa' : 'pessoas') . ' no painel' ?></li><li><?= $plan->max_space === null ? '<b>Espaço</b> sem limite' : '<b>' . \Source\Platform\Disk::space((int)$plan->max_space) . '</b> para fotos e vídeos' ?></li></ul>
            <p class="plan__go"><a class="button month <?= $best ? 'primary' : '' ?>" href="<?= $start(['plano' => $plan->id]) ?>">Escolher <?= $e($plan->name) ?></a><?php if ($off): ?><a class="button year <?= $best ? 'primary' : '' ?>" href="<?= $start(['plano' => $plan->id, 'periodo' => 'anual']) ?>">Escolher <?= $e($plan->name) ?></a><?php endif; ?></p>
        </li><?php endforeach; ?>
    </ul>
</div>
<?php };
