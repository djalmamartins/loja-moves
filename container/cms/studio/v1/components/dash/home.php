<?php
use Source\Services\Shop\Money;

$this->layout('layouts/studio');
$missing = count(array_filter($steps, static fn(array $step): bool => !$step[0]));
?>
<section class="studio-page-header"><div><h1 class="studio-page-title">Olá, <?= htmlspecialchars((string)$user->first_name) ?></h1><p class="studio-page-description"><?= htmlspecialchars(CONF_SITE_NAME) ?>, <?= date('d/m/Y') ?></p></div><div class="studio-page-actions"><a class="studio-btn" href="<?= url('/') ?>" target="_blank"><ion-icon name="open-outline"></ion-icon>Ver a loja</a></div></section>
<section class="studio-dashboard-kpis">
<?php if ($sales): ?>
    <a href="<?= url('/painel/loja') ?>"><i><ion-icon name="stats-chart-outline"></ion-icon></i><div><span>Vendas em 30 dias</span><strong><?= Money::format(Money::cents($sales->total)) ?></strong><small><?= (int)$sales->orders ?> pedido(s) pago(s)</small></div></a>
    <a href="<?= url('/painel/loja/pedidos?status=paid') ?>"><i><ion-icon name="receipt-outline"></ion-icon></i><div><span>Para enviar</span><strong><?= (int)$sales->to_ship ?></strong><small>pedidos pagos</small></div></a>
<?php endif; ?>
    <a href="<?= url($user->can('reports.view') ? '/painel/reports' : '/painel/dash') ?>"><i><ion-icon name="eye-outline"></ion-icon></i><div><span>Páginas vistas</span><strong><?= number_format($views, 0, ',', '.') ?></strong><small>nos últimos 7 dias</small></div></a>
    <a href="<?= url($user->can('pages.manage') ? '/painel/pages' : '/painel/dash') ?>"><i><ion-icon name="documents-outline"></ion-icon></i><div><span>Conteúdo no ar</span><strong><?= $pagesCount ?></strong><small>páginas, e <?= $postsCount ?> artigo(s)</small></div></a>
</section>
<div class="loja-cols">
    <?php if ($steps): ?><section class="studio-panel"><header><div><h2><?= $missing ? 'Para a loja vender' : 'A loja está configurada' ?></h2><p><?= $missing ? ($missing === 1 ? 'Falta 1 passo.' : "Faltam {$missing} passos.") : 'Todos os passos básicos estão prontos.' ?></p></div></header>
        <ul class="cms-steps"><?php foreach ($steps as [$done, $title, $hint, $link]): ?><li class="<?= $done ? 'done' : '' ?>"><a href="<?= url($link) ?>"><ion-icon name="<?= $done ? 'checkmark-circle' : 'time-outline' ?>"></ion-icon><span><strong><?= $title ?></strong><small><?= $done ? 'Pronto' : $hint ?></small></span></a></li><?php endforeach; ?></ul></section><?php endif; ?>
    <section class="studio-panel"><header><div><h2>Atalhos</h2></div></header><div class="cms-links"><?php foreach ([['Novo produto', '/painel/loja/produto', 'shop.catalog'], ['Página inicial', '/painel/site/inicio', 'slides.manage'], ['Novo destaque', '/painel/slide', 'slides.manage'], ['Nova página', '/painel/page', 'pages.manage'], ['Novo artigo', '/painel/blog/post', 'articles.manage'], ['Novo cupom', '/painel/loja/cupons', 'shop.marketing'], ['Visual da loja', '/painel/site/aparencia', 'settings.manage']] as [$label, $link, $permission]): if ($user->can($permission)): ?><a class="studio-btn" href="<?= url($link) ?>"><?= $label ?></a><?php endif; endforeach; ?></div></section>
</div>
