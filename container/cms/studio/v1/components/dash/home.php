<?php
use Source\Services\Shop\Money;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

$this->layout('layouts/studio');
$site = Sites::current();
$missing = array_filter($steps, static fn(array $step): bool => !$step[0]);
$week = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
$peak = $visits ? max(1, max($visits)) : 1;
$kpis = [];
if ($sales) {
    $kpis[] = ['/painel/loja', 'stats-chart-outline', 'Vendas em 30 dias', Money::format(Money::cents($sales->total)), (int)$sales->orders === 1 ? '1 pedido pago' : (int)$sales->orders . ' pedidos pagos'];
    $kpis[] = ['/painel/loja/pedidos?status=paid', 'receipt-outline', 'Para enviar', (string)(int)$sales->to_ship, 'pedidos já pagos'];
}
if ($finance) $kpis[] = ['/painel/negocio', 'wallet-outline', 'Sobrou no mês', Money::format($finance['in'] - $finance['out']), Money::format($finance['in']) . ' entraram'];
if ($visits !== null) $kpis[] = ['/painel/reports', 'eye-outline', 'Páginas vistas', number_format(array_sum($visits), 0, ',', '.'), 'nos últimos 7 dias'];
if (Modules::on('paginas') && $user->can('pages.manage')) $kpis[] = ['/painel/pages', 'documents-outline', 'Páginas no ar', (string)$pagesCount, Modules::on('blog') ? ($postsCount === 1 ? 'e 1 artigo' : "e {$postsCount} artigos") : 'publicadas'];
$quick = [['produtos', 'Novo produto', '/painel/loja/produto', 'shop.catalog', 'shirt-outline'], ['paginas', 'Nova página', '/painel/page', 'pages.manage', 'documents-outline'], ['blog', 'Novo artigo', '/painel/blog/post', 'articles.manage', 'newspaper-outline'], ['destaques', 'Novo destaque', '/painel/slide', 'slides.manage', 'albums-outline'],
    ['cupons', 'Novo cupom', '/painel/loja/cupons', 'shop.marketing', 'ticket-outline'], ['inicial', 'Página inicial', '/painel/site/inicio', 'slides.manage', 'home-outline'], ['aparencia', 'Aparência', '/painel/site/aparencia', 'settings.manage', 'color-palette-outline']];
$quick = array_slice(array_filter($quick, static fn(array $q): bool => Modules::on($q[0]) && $user->can($q[3])), 0, 6);
?>
<section class="studio-page-header"><div><h1 class="studio-page-title"><?= htmlspecialchars($site->name ?? 'Todos os sites juntos') ?></h1><p class="studio-page-description">Olá, <?= htmlspecialchars($user->first_name) ?>. <?= $site ? ($site->enabled ? 'O que importa hoje.' : 'Este site ainda está fora do ar. Só quem entra no painel consegue ver.') : htmlspecialchars(implode(', ', array_column(Sites::all(), 'name'))) . '.' ?></p></div><?php if ($user->can('sites.manage')): ?><a class="studio-btn" href="<?= url('/painel/modulos') ?>"><ion-icon name="apps-outline"></ion-icon>Escolher módulos</a><?php endif; ?></section>
<?php if ($kpis): ?><section class="cms-kpis" aria-label="Números"><?php foreach (array_slice($kpis, 0, 4) as [$link, $icon, $label, $value, $hint]): ?><a href="<?= url($link) ?>"><i><ion-icon name="<?= $icon ?>"></ion-icon></i><span><small><?= $label ?></small><strong><?= $value ?></strong><small><?= $hint ?></small></span></a><?php endforeach; ?></section><?php endif; ?>
<div class="cms-dash">
    <?php if ($visits !== null): ?><section class="studio-panel"><header><h2>Visitas nesta semana</h2><a href="<?= url('/painel/reports') ?>">Ver tudo</a></header>
        <div class="cms-chart" role="img" aria-label="Páginas vistas por dia: <?= implode(', ', array_map(static fn(string $day, int $n): string => $week[(int)date('w', strtotime($day))] . ' ' . $n, array_keys($visits), $visits)) ?>"><?php foreach ($visits as $day => $n): ?><div><b><?= number_format($n, 0, ',', '.') ?></b><i style="height:<?= max(2, (int)round($n / $peak * 150)) ?>px"></i><span><?= $week[(int)date('w', strtotime($day))] ?></span></div><?php endforeach; ?></div></section><?php endif; ?>
    <section class="studio-panel"><header><h2>Precisa de você</h2></header><ul class="cms-todo">
        <?php foreach ($missing as [, $title, $hint, $link]): ?><li><a href="<?= url($link) ?>"><?= $title ?></a><small><?= $hint ?></small></li><?php endforeach; ?>
        <?php foreach ($drafts as $draft): ?><li><a href="<?= url(($draft->kind === 'page' ? '/painel/page/' : '/painel/blog/post/') . $draft->id) ?>"><?= htmlspecialchars($draft->title) ?></a><small><?= $draft->kind === 'page' ? 'Página' : 'Artigo' ?> em rascunho, para terminar e publicar</small></li><?php endforeach; ?>
        <?php if (!$missing && !$drafts): ?><li><small>Tudo em dia.</small></li><?php endif; ?>
    </ul></section>
</div>
<?php if ($quick): ?><section class="studio-panel cms-quick"><header><h2>Fazer agora</h2></header><div><?php foreach ($quick as [, $label, $link, , $icon]): ?><a class="studio-btn" href="<?= url($link) ?>"><ion-icon name="<?= $icon ?>"></ion-icon><?= $label ?></a><?php endforeach; ?></div></section><?php endif; ?>
