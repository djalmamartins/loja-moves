<?php
use Source\Platform\Console;
use Source\Platform\Disk;
use Source\Platform\Models;

$used = $search !== '' || $status !== '' || $plan !== '';
$link = static fn(int $to): string => '/?' . http_build_query(array_filter(['q' => $search, 'situacao' => $status, 'plano' => $plan, 'pagina' => $to > 1 ? $to : '']));
?>
<header class="page__head"><div><h1>Lojas</h1><p>Todos os clientes da plataforma.</p></div><a class="button primary" href="/nova">Nova loja</a></header>
<dl class="numbers numbers--six">
    <div><dt>No ar</dt><dd><?= (int)($counts['active'] ?? 0) ?></dd></div>
    <div><dt>Em teste</dt><dd><?= (int)$trials ?></dd></div>
    <div><dt>Suspensas</dt><dd><?= (int)($counts['suspended'] ?? 0) ?></dd></div>
    <div><dt>Incompletas</dt><dd><?= (int)($counts['creating'] ?? 0) ?></dd></div>
    <div><dt>Espaço no servidor</dt><dd><?= Disk::size($disk) ?></dd></div>
    <div><dt>Mensalidades, sem os testes</dt><dd><?= $money($monthly) ?></dd></div>
</dl>
<?php require __DIR__ . '/waiting.php'; ?>
<section class="card">
    <form class="filters" method="get" action="/">
        <label>Buscar<input type="search" name="q" value="<?= $e($search) ?>" placeholder="Nome, endereço ou e-mail"></label>
        <label>Situação<select name="situacao"><option value="">Todas</option><?php foreach (Console::STATUS as $key => [$label]): ?><option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?><option value="teste" <?= $status === 'teste' ? 'selected' : '' ?>>Em teste</option><option value="atraso" <?= $status === 'atraso' ? 'selected' : '' ?>>Em atraso</option><option value="espaco" <?= $status === 'espaco' ? 'selected' : '' ?>>Espaço no fim</option></select></label>
        <label>Plano<select name="plano"><option value="">Todos</option><option value="sem" <?= $plan === 'sem' ? 'selected' : '' ?>>Sem plano</option><?php foreach ($plans as $item): ?><option value="<?= (int)$item->id ?>" <?= $plan === (string)$item->id ? 'selected' : '' ?>><?= $e($item->name) ?></option><?php endforeach; ?></select></label>
        <div class="filters__go"><button class="button">Filtrar</button><?php if ($used): ?><a class="button" href="/">Limpar</a><?php endif; ?></div>
    </form>
    <?php if (!$shops): ?>
    <p class="empty"><?= $used ? 'Nenhuma loja com esse filtro.' : 'Nenhuma loja ainda. A primeira aparece aqui assim que for criada.' ?></p>
    <?php else: ?>
    <table class="table table--wide">
        <thead><tr><th>Loja</th><th>Lojista</th><th class="table__extra">Layout</th><th>Plano</th><th class="table__extra">Desde</th><th>Situação</th><th>Abrir</th></tr></thead>
        <tbody>
        <?php foreach ($shops as $item): [$label, $tone] = Console::STATUS[$item->status]; ?>
        <tr><td><a href="/loja/<?= $e($item->slug) ?>"><strong><?= $e($item->name) ?></strong></a><small><?= $soft($item->host) ?></small></td><td data-label="Lojista"><?= $soft($item->owner_email) ?></td><td class="table__extra" data-label="Layout"><?= $e(Models::name($item->model)) ?></td><td data-label="Plano"><div><?= $e($item->plan ?? 'Sem plano') ?><?php if ($item->space_used !== null): $limit = Disk::limit($item->max_space, $item->extra_space, $item->gift_space); ?><small class="nowrap<?= $limit !== null && Disk::percent((int)$item->space_used, $limit * Disk::MB) >= Disk::NEAR ? ' no' : '' ?>"><?= Disk::size((int)$item->space_used) ?><?= $limit === null ? '' : ' de ' . Disk::space($limit) ?></small><?php endif; ?></div></td><td class="nowrap table__extra" data-label="Desde"><?= $date($item->created_at) ?></td><td data-label="Situação"><div><span class="status <?= $tone ?>"><?= $label ?></span><?php if ($item->trial_ends_on): ?><small>Teste até <?= $date($item->trial_ends_on) ?></small><?php elseif ($item->paid_until): ?><small><?= $item->paid_until < date('Y-m-d') ? 'Em atraso desde' : 'Em dia até' ?> <?= $date($item->paid_until) ?></small><?php endif; ?></div></td><td data-label="Abrir"><?php if ($item->status === 'active'): $at = $e("{$scheme}://{$item->host}"); ?><div class="opens"><a class="button" href="<?= $at ?>/painel" target="_blank" rel="noopener noreferrer" aria-label="Painel de <?= $e($item->name) ?>">Painel</a><a class="button" href="<?= $at ?>" target="_blank" rel="noopener noreferrer" aria-label="Loja <?= $e($item->name) ?>">Loja</a></div><?php else: ?>Fechada<?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <footer class="card__foot"><p><?= $total === 1 ? '1 loja' : "{$total} lojas" ?></p><?php if ($pages > 1): ?><nav aria-label="Páginas"><?php if ($page > 1): ?><a class="button" href="<?= $e($link($page - 1)) ?>">Anterior</a><?php endif; ?><span>Página <?= $page ?> de <?= $pages ?></span><?php if ($page < $pages): ?><a class="button" href="<?= $e($link($page + 1)) ?>">Próxima</a><?php endif; ?></nav><?php endif; ?></footer>
    <?php endif; ?>
</section>
