<?php
use Source\Services\Shop\CustomerList;
use Source\Services\Shop\Money;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/clientes');
$used = array_filter(['q' => $filters['q'], 'filtro' => $filters['filtro']]);
$options = static function (array $list, string $chosen) use ($e): string {
    $html = '';
    foreach ($list as $value => $label) {
        $html .= "<option value=\"{$value}\"" . ($chosen === $value ? ' selected' : '') . ">{$e($label)}</option>";
    }
    return $html;
};
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Clientes</p><h1 class="studio-page-title">Clientes</h1><p class="studio-page-description">Quem criou conta e quem comprou sem conta. A equipe do painel fica em <a href="<?= url('/painel/users') ?>">Usuários</a>.</p></div></section>
<form class="studio-panel loja-gap ajax_off" method="get" action="<?= $page ?>">
    <div class="loja-filters">
        <label>Buscar<input class="studio-input" type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="Nome, e-mail, CPF ou telefone"></label>
        <label>Mostrar<select class="studio-select" name="filtro"><option value="">Todos</option><?= $options(CustomerList::FILTERS, $filters['filtro']) ?></select></label>
        <label>Ordem<select class="studio-select" name="ordem"><?= $options(CustomerList::ORDERS, $filters['ordem']) ?></select></label>
    </div>
    <div class="loja-actions"><button class="studio-btn primary">Filtrar</button><?php if ($used): ?><a class="studio-btn" href="<?= $page ?>">Limpar</a><?php endif; ?></div>
</form>
<section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= (int)$totals->customers ?> cliente(s)</h2><p class="loja-help"><?= (int)$totals->buyers ?> já compraram: <?= (int)$totals->paid ?> pedido(s) pago(s), <?= Money::format(Money::cents($totals->spent)) ?>.</p></div>
    <?php if ($totals->customers): ?><div class="loja-actions"><a class="studio-btn" href="<?= $e(url('/painel/loja/clientes/planilha.csv') . '?' . http_build_query($filters)) ?>" download><ion-icon name="download-outline"></ion-icon>Planilha</a></div><?php endif; ?></header>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Cliente</th><th>Contato</th><th>Compras</th><th>Total gasto</th><th>Última compra</th><th>Desde</th></tr></thead><tbody>
    <?php if (!$customers): ?><tr><td colspan="6"><div class="studio-empty"><?= $used ? 'Nenhum cliente com esse filtro.' : 'Os clientes aparecem aqui quando criam conta ou compram.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($customers as $c): $tags = array_filter([$c->account ? '' : 'Sem conta', $c->reseller === 'approved' ? 'Revendedor' : '', trim("{$c->ship_city} {$c->ship_state}")]); ?><tr><td><a href="<?= url("/painel/loja/cliente/{$c->ref}") ?>"><strong><?= $e($c->name) ?></strong></a><small><?= $e(implode(' · ', $tags)) ?></small></td><td><?= $e($c->email) ?><small><?= $e(CustomerList::phone($c->phone)) ?></small></td><td><?= (int)$c->paid ?></td><td><strong><?= Money::format(Money::cents($c->spent)) ?></strong></td><td><?= $c->last_paid ? date_fmt($c->last_paid, 'd/m/Y') : 'Ainda não comprou' ?></td><td><?= date_fmt($c->since, 'd/m/Y') ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?>
    <p class="loja-help">Contam os pedidos pagos, sem os cancelados e reembolsados. Pedido de marketplace que chega sem e-mail aparece só em Pedidos.</p></section>
