<?php
use Source\Services\Shop\Channels;
use Source\Services\Shop\Money;
use Source\Services\Shop\SalesReport;

$this->layout('layouts/studio');
$e = static fn(?string $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/relatorios');
$query = http_build_query($report->query());
$points = $series['points'];
$max = max(1, ...array_values($points));
$peak = array_search($max, $points, true);
$months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$slot = static fn(string $key): string => strlen($key) === 7 ? $months[(int)substr($key, 5) - 1] . '/' . substr($key, 0, 4) : date_fmt($key, 'd/m');
$compare = static function (int $now, int $then): string {
    if (!$then) {
        return $now ? 'Sem vendas no período anterior' : 'Igual ao período anterior';
    }
    $change = (int)round(($now - $then) / $then * 100);
    return $change ? abs($change) . '% ' . ($change > 0 ? 'a mais' : 'a menos') . ' que no período anterior' : 'Igual ao período anterior';
};
$cards = [
    'Vendas pagas' => ['sales', Money::format($totals['sales'])], 'Pedidos pagos' => ['orders', (string)$totals['orders']],
    'Valor médio por pedido' => ['average', Money::format($totals['average'])], 'Peças vendidas' => ['pieces', (string)$totals['pieces']],
];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Análises</p><h1 class="studio-page-title">Relatórios</h1><p class="studio-page-description">Quanto vendeu, o que mais saiu, para onde e como pagaram.</p></div></section>
<form class="studio-panel loja-gap ajax_off" method="get" action="<?= $page ?>">
    <div class="loja-filters loja-period">
        <label>Período<select class="studio-select" name="periodo"><?php foreach (SalesReport::PERIODS as $key => $label): ?><option value="<?= $key ?>" <?= $report->period === (string)$key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label class="for-dates">De<input class="studio-input" type="date" name="de" value="<?= $report->from->format('Y-m-d') ?>"></label><label class="for-dates">Até<input class="studio-input" type="date" name="ate" value="<?= $report->to->format('Y-m-d') ?>"></label>
        <label>Canal<select class="studio-select" name="canal"><option value="">Todos</option><?php foreach (Channels::LABELS as $key => $label): ?><option value="<?= $key ?>" <?= $report->channel === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <div class="loja-actions"><button class="studio-btn primary">Ver</button></div>
    </div>
    <p class="loja-help">De <?= $report->from->format('d/m/Y') ?> a <?= $report->to->format('d/m/Y') ?>, pela data do pagamento. O valor inclui frete e já desconta promoções e cupons. Cancelados e reembolsados ficam de fora.</p>
</form>
<section class="loja-kpis">
    <?php foreach ($cards as $label => [$key, $value]): ?><div><span><?= $label ?></span><strong><?= $value ?></strong><small><?= $compare($totals[$key], $before[$key]) ?></small></div><?php endforeach; ?>
    <?php if ($projection !== null): ?><div><span>Previsão para o mês</span><strong><?= Money::format($projection) ?></strong><small>O que já vendeu, mais o ritmo até ontem</small></div><?php endif; ?>
    <?php if ($returned): ?><div><span>Devolvido em trocas e devoluções</span><strong><?= Money::format($returned) ?></strong><small>Não está descontado das vendas</small></div><?php endif; ?>
</section>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Vendas pagas por <?= $series['unit'] ?></h2></header>
    <?php if (array_sum($points)): ?>
        <div class="loja-chart <?= count($points) > 45 ? 'dense' : '' ?>"><?php $at = 0; foreach ($points as $key => $value): ?><button type="button" class="<?= $key === $peak ? 'peak' : '' ?>" style="--v:<?= round($value / $max * 100, 1) ?>%;--x:<?= round(($at++ + .5) / count($points), 4) ?>" aria-label="<?= $slot($key) ?>: <?= Money::format($value) ?>"><i></i><b><?= $slot($key) ?> · <?= Money::format($value) ?></b></button><?php endforeach; ?></div>
        <div class="loja-axis"><span><?= $slot(array_key_first($points)) ?></span><span><?= $slot(array_key_last($points)) ?></span></div>
        <details class="loja-details"><summary>Ver os números</summary><div class="studio-table-wrap"><table class="studio-table loja-rank"><tbody><?php foreach (array_filter($points) as $key => $value): ?><tr><td><?= $slot($key) ?></td><td><?= Money::format($value) ?></td></tr><?php endforeach; ?></tbody></table></div></details>
    <?php else: ?><div class="studio-empty">Nenhuma venda paga neste período.</div><?php endif; ?>
</section>
<div class="loja-reports">
<?php foreach (SalesReport::TABLES as $name => $title): $pieces = in_array($name, ['produtos', 'cancelados'], true); ?>
<section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= $title ?></h2><?php if ($pieces): ?><p class="loja-help"><?= $name === 'produtos' ? 'Valor dos itens, antes de descontos e frete.' : 'Cancelados e reembolsados, pela data do pedido.' ?></p><?php endif; ?></div><?php if ($tables[$name]): ?><a class="studio-btn sm" href="<?= $e("{$page}/{$name}.csv?{$query}") ?>" download aria-label="Baixar planilha: <?= $title ?>"><ion-icon name="download-outline"></ion-icon>Planilha</a><?php endif; ?></header>
    <?php if (!$tables[$name]): ?><div class="studio-empty">Nada neste período.</div><?php else: ?>
    <div class="studio-table-wrap"><table class="studio-table loja-rank"><thead><tr><th><?= $pieces ? 'Produto' : 'Nome' ?></th><th><?= $pieces ? 'Peças' : 'Pedidos' ?></th><th>Valor</th></tr></thead><tbody>
    <?php foreach ($tables[$name] as $row): ?><tr><td><?= $e($row->label) ?><?php if ($row->detail): ?><small><?= $e($row->detail) ?></small><?php endif; ?></td><td><?= $pieces ? $row->quantity : $row->orders ?></td><td><strong><?= Money::format($row->total) ?></strong></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?></section>
<?php endforeach; ?>
</div>
