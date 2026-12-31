<?php
$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$rows = static function (array $searches, string $empty) use ($e): string {
    $html = $searches ? '' : '<tr><td colspan="3"><div class="studio-empty">' . $empty . '</div></td></tr>';
    foreach ($searches as $row) {
        $html .= '<tr><td><a href="' . url('/loja?q=' . rawurlencode($row->term)) . '" target="_blank" rel="noopener"><strong>' . $e($row->term) . '</strong></a><small>Última em ' . date_fmt($row->last, 'd/m/Y') . '</small></td><td>' . (int)$row->hits . '</td><td>' . ((int)$row->results ?: 'Nenhum') . '</td></tr>';
    }
    return $html;
};
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Análises</p><h1 class="studio-page-title">Buscas</h1><p class="studio-page-description">O que os clientes digitam na busca da loja e o que eles não encontram.</p></div>
    <div class="loja-actions"><?php foreach (\Source\Controllers\Studio\Care::PERIODS as $period): ?><a class="studio-btn<?= $period === $days ? ' primary' : '' ?>" href="<?= url("/painel/loja/buscas?dias={$period}") ?>"<?= $period === $days ? ' aria-current="page"' : '' ?>><?= $period ?> dias</a><?php endforeach; ?></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Buscas sem resultado</h2></header><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Termo</th><th>Buscas</th><th>Produtos</th></tr></thead><tbody><?= $rows($missing, 'Nenhuma busca terminou sem produto neste período.') ?></tbody></table></div>
        <p class="loja-help">Se você vende o que foi procurado, coloque essa palavra no nome ou na descrição do produto. O termo sai desta lista na próxima busca que encontrar algo.</p></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Mais buscados</h2></header><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Termo</th><th>Buscas</th><th>Produtos</th></tr></thead><tbody><?= $rows($top, 'Nenhuma busca neste período.') ?></tbody></table></div>
        <p class="loja-help">A loja guarda só a palavra e a contagem, por 180 dias. Não guarda quem buscou, e ignora e-mails e números longos.</p>
        <?php if ($top): ?><form method="post" action="<?= url('/painel/loja/buscas') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="clear"><button class="studio-btn sm" data-confirm-submit="Apagar todas as buscas guardadas? Não dá para desfazer.">Apagar histórico</button></form><?php endif; ?></section>
</div>
