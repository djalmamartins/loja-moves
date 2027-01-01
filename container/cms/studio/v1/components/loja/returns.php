<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Returns;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/trocas');
$open = array_sum(array_intersect_key($counts, array_flip(Returns::OPEN)));
$tabs = ['' => ['Em andamento', $open], 'requested' => ['Pedidas', $counts['requested'] ?? 0], 'approved' => ['Aprovadas', $counts['approved'] ?? 0], 'posted' => ['A caminho', $counts['posted'] ?? 0], 'received' => ['Chegaram', $counts['received'] ?? 0], 'done' => ['Concluídas', $counts['done'] ?? 0], 'todas' => ['Todas', array_sum($counts)]];
$todo = ['requested' => 'Responder ao cliente', 'approved' => 'Cliente vai enviar', 'posted' => 'Registrar a chegada', 'received' => 'Conferir e concluir'];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vendas</p><h1 class="studio-page-title">Trocas e devoluções</h1><p class="studio-page-description">O cliente pede na página do pedido. Aqui você aprova, acompanha e conclui.</p></div><?php if ($user->can('shop.marketing')): ?><a class="studio-btn" href="<?= $page ?>/regras"><ion-icon name="options-outline"></ion-icon>Prazos e regras</a><?php endif; ?></section>
<nav class="studio-tabs" aria-label="Situação"><?php foreach ($tabs as $key => [$label, $count]): ?><a class="<?= $tab === $key ? 'active' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= $e($page . '?' . http_build_query(array_filter(['aba' => $key, 'q' => $search]))) ?>"><?= $label ?><small><?= $count ?></small></a><?php endforeach; ?></nav>
<section class="studio-panel"><form class="loja-actions loja-returns-search ajax_off" method="get" action="<?= $page ?>"><?php if ($tab): ?><input type="hidden" name="aba" value="<?= $tab ?>"><?php endif; ?><input class="studio-input" type="search" name="q" value="<?= $e($search) ?>" aria-label="Buscar" placeholder="Número, cliente ou e-mail"><button class="studio-btn">Buscar</button><?php if ($search !== ''): ?><a class="studio-btn" href="<?= $page . ($tab ? "?aba={$tab}" : '') ?>">Limpar</a><?php endif; ?></form>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Devolução</th><th>Cliente</th><th>Motivo</th><th>Prefere</th><th>Situação</th><th>Valor</th></tr></thead><tbody>
    <?php if (!$returns): ?><tr><td colspan="6"><div class="studio-empty"><?= $search !== '' ? 'Nada encontrado com essa busca.' : 'Nenhuma troca ou devolução nesta situação.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($returns as $return): $days = (int)$return->days; ?><tr>
        <td><a href="<?= url("/painel/loja/troca/{$return->id}") ?>"><strong><?= $e($return->number) ?></strong></a><small><?= date_fmt($return->created_at, 'd/m/Y H:i') ?></small></td>
        <td><?= $e($return->customer_name) ?><small><?= (int)$return->pieces === 1 ? '1 peça' : (int)$return->pieces . ' peças' ?></small></td>
        <td><?= Returns::REASONS[$return->reason] ?></td><td><?= Returns::RESOLUTIONS[$return->resolution] ?></td>
        <td><span class="loja-status <?= $return->status ?>"><?= Returns::LABELS[$return->status] ?></span><small><?= isset($todo[$return->status]) ? ($return->unsent ? 'Não enviar o pedido' : $todo[$return->status]) . ($days > 0 ? ', há ' . ($days === 1 ? '1 dia' : "{$days} dias") : '') : date_fmt($return->moved_at, 'd/m/Y') ?></small></td>
        <td><strong><?= $return->resolution === 'exchange' ? 'Troca' : Money::format(Returns::total($return)) ?></strong></td></tr><?php endforeach; ?>
    </tbody></table></div><?= $paginator ?></section>
