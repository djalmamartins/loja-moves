<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Overview;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

$this->layout('layouts/studio');
$site = Sites::current();
$shop = Modules::on('pedidos');
$missing = count(array_filter($steps, static fn(array $step): bool => !$step[0]));
$selling = $shop && $user->can('shop.orders');
$report = $overview->report;
$whole = static fn(int|float $value): string => number_format($value, 0, ',', '.');
$tenth = static fn(int|float $value): string => number_format($value, 1, ',', '.');
// Texto e sentido da comparação. A conversão já é porcentagem, então a diferença dela é em pontos.
$compare = static function (int|float|null $now, int|float|null $then, bool $points = false) use ($tenth): array {
    if ($then === null || $now === null) {
        return ['Sem período anterior para comparar', ''];
    }
    if (!$points && !$then) {
        return [$now ? 'O período anterior ficou em zero' : 'Igual ao período anterior', ''];
    }
    $change = $points ? round($now - $then, 1) : (int)round(($now - $then) / $then * 100);
    if (!$change) {
        return ['Igual ao período anterior', ''];
    }
    $size = $points ? $tenth(abs($change)) . (abs($change) < 2 ? ' ponto' : ' pontos') : number_format(abs($change), 0, ',', '.') . '%';
    return ["{$size} " . ($change > 0 ? 'a mais' : 'a menos'), $change > 0 ? 'up' : 'down'];
};
$links = ['periodo' => $report->period];
$cards = $selling ? [
    ['Vendas pagas', Money::format($numbers['sales'][0]), $compare(...$numbers['sales']), url('/painel/loja/relatorios?' . http_build_query($links))],
    ['Pedidos pagos', $whole($numbers['orders'][0]), $compare(...$numbers['orders']), url('/painel/loja/pedidos')],
] : [];
$cards[] = ['Visitas', $whole($numbers['visits'][0]), $compare(...$numbers['visits']), $user->can('reports.view') ? url('/painel/reports') : ''];
if ($selling) {
    $cards[] = ['Conversão', $numbers['conversion'][0] === null ? 'Sem visitas' : $tenth($numbers['conversion'][0]) . '%', $compare($numbers['conversion'][0], $numbers['conversion'][1], true), ''];
}
if ($finance) {
    $cards[] = ['Sobrou no mês', Money::format($finance['in'] - $finance['out']), [Money::format($finance['in']) . ' entraram', ''], url('/painel/negocio')];
}
$charts = array_filter(['Vendas pagas por dia' => $selling ? [$overview->sales(), static fn(int $value): string => Money::format($value), 'Nenhuma venda paga neste período.'] : null, 'Visitas por dia' => [$overview->daily(), static fn(int $value): string => $whole($value) . ($value === 1 ? ' visita' : ' visitas'), 'Nenhuma visita contada neste período.']]);
$cleaned = $overview->cleaned();
?>
<section class="studio-page-header"><div><h1 class="studio-page-title">Olá, <?= htmlspecialchars((string)$user->first_name) ?></h1><p class="studio-page-description"><?= htmlspecialchars($site->name ?? 'Todos os sites') ?>, <?= date('d/m/Y') ?><?= $site && !$site->enabled ? '. Este site ainda está fora do ar.' : '' ?></p></div><div class="studio-page-actions"><a class="studio-btn" href="<?= htmlspecialchars(Sites::address(Sites::context())) ?>" target="_blank"><ion-icon name="open-outline"></ion-icon><?= $shop ? 'Ver a loja' : 'Ver o site' ?></a><?php if ($toPack): ?><a class="studio-btn primary" href="<?= url('/painel/loja/pedidos?status=paid') ?>"><?= $toPack === 1 ? '1 pedido para separar' : "{$toPack} pedidos para separar" ?></a><?php endif; ?></div></section>
<div class="cms-period"><nav aria-label="Período"><?php foreach (Overview::PERIODS as $key => $label): ?><a href="<?= url("/painel/dash?periodo={$key}") ?>"<?= $report->period === (string)$key ? ' aria-current="true"' : '' ?>><?= $label ?></a><?php endforeach; ?></nav><p>De <?= $report->from->format('d/m') ?> a <?= $report->to->format('d/m/Y') ?>, <?= $report->days() === 1 ? 'contra o dia anterior' : "contra os {$report->days()} dias anteriores" ?></p></div>
<section class="loja-kpis cms-overview" aria-label="Visão geral"><?php foreach ($cards as [$label, $value, [$change, $way], $link]): $tag = $link ? 'a' : 'div'; ?>
    <<?= $tag ?><?= $link ? ' href="' . $link . '"' : '' ?>><span><?= $label ?></span><strong><?= $value ?></strong><small<?= $way ? " class=\"is-{$way}\"" : '' ?>><?php if ($way): ?><ion-icon name="trending-<?= $way ?>-outline"></ion-icon><?php endif; ?><?= $change ?></small></<?= $tag ?>><?php endforeach; ?>
</section>
<details class="cms-since"><summary><span><?php if ($overview->since): ?>Números a partir de <strong><?= $overview->since->format('d/m/Y') ?></strong>.<?php elseif ($overview->counting): ?>Visitas contadas desde <strong><?= $overview->counting->format('d/m/Y') ?></strong>.<?php else: ?>Nenhuma visita contada ainda.<?php endif; ?><?php if ($cleaned): ?> Antes de <?= $cleaned->format('d/m/Y') ?>, seus testes, o painel e robôs também contavam como visita.<?php endif; ?></span><b>Entenda<?= $user->can('settings.manage') ? ' ou mude a data' : '' ?></b></summary>
    <div><p>Uma visita vai de quando a pessoa abre a loja até fechar o navegador. Robôs conhecidos e quem está conectado com acesso ao painel não contam. Conversão é quantas de cada 100 visitas viraram pedido pago na loja; vendas por marketplace ficam fora dela.</p>
        <?php if ($user->can('settings.manage')): ?><form method="post" action="<?= url('/painel/dash') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="since"><label class="studio-field studio-label">Contar a partir de<input class="studio-input" type="date" name="since" max="<?= date('Y-m-d') ?>" value="<?= $overview->since?->format('Y-m-d') ?>"></label><button class="studio-btn">Salvar data</button></form><p>Use o dia em que a loja abriu, para deixar os testes de fora destes quatro números e dos gráficos. Vazio soma tudo. Nada é apagado, e os Relatórios não mudam.</p><?php endif; ?></div></details>
<div class="loja-reports cms-overview__charts"><?php foreach ($charts as $title => [$points, $format, $none]): $max = max(1, ...array_values($points)); $peak = array_search($max, $points, true); ?>
    <section class="studio-panel"><header><div><h2><?= $title ?></h2></div></header><div class="cms-overview__plot"><?php if (array_sum($points)): ?>
        <div class="loja-chart <?= count($points) > 45 ? 'dense' : '' ?>"><?php $at = 0; foreach ($points as $day => $value): $name = date_fmt($day, 'd/m'); ?><button type="button" class="<?= $day === $peak ? 'peak' : '' ?>" style="--v:<?= round($value / $max * 100, 1) ?>%;--x:<?= round(($at++ + .5) / count($points), 4) ?>" aria-label="<?= $name ?>: <?= $format($value) ?>"><i></i><b><?= $name ?> · <?= $format($value) ?></b></button><?php endforeach; ?></div>
        <div class="loja-axis"><span><?= date_fmt(array_key_first($points), 'd/m') ?></span><span><?= date_fmt(array_key_last($points), 'd/m') ?></span></div>
    <?php else: ?><div class="studio-empty"><?= $none ?></div><?php endif; ?></div></section><?php endforeach; ?>
</div>
<div class="loja-cols">
    <?php if ($steps): ?><section class="studio-panel"><header><div><h2><?= $missing ? 'Para a loja vender' : 'A loja está configurada' ?></h2><p><?= $missing ? ($missing === 1 ? 'Falta 1 passo.' : "Faltam {$missing} passos.") : 'Todos os passos básicos estão prontos.' ?></p></div></header>
        <ul class="cms-steps"><?php foreach ($steps as [$done, $title, $hint, $link]): ?><li class="<?= $done ? 'done' : '' ?>"><a href="<?= url($link) ?>"><ion-icon name="<?= $done ? 'checkmark-circle' : 'time-outline' ?>"></ion-icon><span><strong><?= $title ?></strong><small><?= $done ? 'Pronto' : $hint ?></small></span></a></li><?php endforeach; ?></ul></section><?php endif; ?>
    <?php if ($drafts): ?><section class="studio-panel"><header><div><h2>Para terminar</h2><p>Textos que ficaram em rascunho.</p></div></header><ul class="cms-steps"><?php foreach ($drafts as $draft): ?><li><a href="<?= url(($draft->kind === 'page' ? '/painel/page/' : '/painel/blog/post/') . $draft->id) ?>"><ion-icon name="time-outline"></ion-icon><span><strong><?= htmlspecialchars((string)$draft->title) ?></strong><small><?= $draft->kind === 'page' ? 'Página' : 'Artigo' ?> em rascunho</small></span></a></li><?php endforeach; ?></ul></section><?php endif; ?>
    <section class="studio-panel"><header><div><h2>Atalhos</h2></div></header><div class="cms-links"><?php foreach ([['Novo produto', '/painel/loja/produto', 'shop.catalog'], ['Página inicial', '/painel/site/inicio', 'slides.manage'], ['Novo banner', '/painel/slide', 'slides.manage'], ['Nova página', '/painel/page', 'pages.manage'], ['Novo artigo', '/painel/blog/post', 'articles.manage'], ['Novo cupom', '/painel/loja/cupons', 'shop.marketing'], ['Redes e anúncios', '/painel/loja/redes', 'shop.social'], [$shop ? 'Visual da loja' : 'Visual do site', '/painel/site/aparencia', 'settings.manage']] as [$label, $link, $permission]): if ($user->can($permission) && Modules::allows($link, 'painel')): ?><a class="studio-btn" href="<?= url($link) ?>"><?= $label ?></a><?php endif; endforeach; ?></div></section>
</div>
<?php if ($quick): ?><section class="studio-panel cms-quick"><header><h2>Fazer agora</h2></header><div><?php foreach ($quick as [, $label, $link, , $icon]): ?><a class="studio-btn" href="<?= url($link) ?>"><ion-icon name="<?= $icon ?>"></ion-icon><?= $label ?></a><?php endforeach; ?></div></section><?php endif; ?>
