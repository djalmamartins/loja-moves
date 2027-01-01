<?php
use Source\Platform\Console;
use Source\Platform\Models;

$link = static fn(int $to): string => '/interessados?' . http_build_query(array_filter(['tipo' => $kind, 'situacao' => $status, 'pagina' => $to > 1 ? $to : '']));
?>
<header class="page__head"><div><h1>Interessados</h1><p>Quem deixou contato no site de vendas.</p></div><?php if ($site_url): ?><a class="button" href="<?= $e($site_url) ?>/comecar" target="_blank" rel="noopener noreferrer">Ver o formulário</a><?php endif; ?></header>
<dl class="numbers numbers--four"><?php foreach (Console::LEADS as $key => [$label]): ?><div><dt><?= $label ?></dt><dd><?= (int)($counts[$key] ?? 0) ?></dd></div><?php endforeach; ?></dl>
<section class="card">
    <form class="filters filters--two" method="get" action="/interessados">
        <label>Assunto<select name="tipo"><option value="">Todos</option><?php foreach (Console::KINDS as $key => $label): ?><option value="<?= $key ?>" <?= $kind === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label>Situação<select name="situacao"><option value="">Todas</option><?php foreach (Console::LEADS as $key => [$label]): ?><option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <div class="filters__go"><button class="button">Filtrar</button><?php if ($status . $kind !== ''): ?><a class="button" href="/interessados">Limpar</a><?php endif; ?></div>
    </form>
    <?php if (!$leads): ?><p class="empty"><?= $status . $kind !== '' ? 'Nenhum contato com esse filtro.' : 'Nenhum contato ainda. Quem preencher o formulário do site aparece aqui.' ?></p><?php else: ?>
    <ul class="leads"><?php foreach ($leads as $lead): [$label, $tone] = Console::LEADS[$lead->status]; $digits = preg_replace('/\D/', '', (string)$lead->phone); ?>
        <li><details <?= $lead->status === 'new' && $total === 1 ? 'open' : '' ?>><summary><span><strong><?= $e($lead->name) ?></strong><small><?= $soft($lead->email) ?></small></span><span><?= Console::KINDS[$lead->kind] ?><small><?= $e(implode(', ', array_filter([$lead->model ? Models::name($lead->model) : '', $lead->plan]))) ?></small></span><span class="nowrap"><?= $date($lead->created_at, 'd/m/Y H:i') ?></span><span class="status <?= $tone ?>"><?= $label ?></span></summary>
            <div class="leads__body"><?php if ($lead->message): ?><p><?= nl2br($e($lead->message)) ?></p><?php endif; ?>
                <div class="actions"><?php if ($digits): ?><a class="button" href="https://wa.me/55<?= $digits ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a><?php endif; ?><a class="button" href="mailto:<?= $e($lead->email) ?>">E-mail</a><?php if ($lead->kind !== 'partner'): ?><a class="button" href="/nova?interessado=<?= (int)$lead->id ?>">Criar a loja</a><?php endif; ?></div>
                <form class="leads__form" method="post" action="<?= $e($here) ?>"><?= $csrf ?><input type="hidden" name="lead" value="<?= (int)$lead->id ?>">
                    <label>Situação<select name="status"><?php foreach (Console::LEADS as $key => [$text]): ?><option value="<?= $key ?>" <?= $lead->status === $key ? 'selected' : '' ?>><?= $text ?></option><?php endforeach; ?></select></label>
                    <label>Anotação da equipe<input name="note" value="<?= $e($lead->note) ?>" maxlength="1000"></label>
                    <button class="button primary">Salvar</button><button class="button danger" name="action" value="delete" data-ask="Apagar o contato de <?= $e($lead->name) ?>? Não dá para desfazer.">Apagar</button></form>
                <?php if ($lead->actor): ?><small>Mudado por <?= $e($lead->actor) ?> em <?= $date($lead->updated_at, 'd/m/Y H:i') ?></small><?php endif; ?></div></details></li><?php endforeach; ?></ul>
    <footer class="card__foot"><p><?= $total === 1 ? '1 contato' : "{$total} contatos" ?></p><?php if ($pages > 1): ?><nav aria-label="Páginas"><?php if ($page > 1): ?><a class="button" href="<?= $e($link($page - 1)) ?>">Anterior</a><?php endif; ?><span>Página <?= $page ?> de <?= $pages ?></span><?php if ($page < $pages): ?><a class="button" href="<?= $e($link($page + 1)) ?>">Próxima</a><?php endif; ?></nav><?php endif; ?></footer>
    <?php endif; ?>
</section>
