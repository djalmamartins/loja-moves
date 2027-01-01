<?php
use Source\Services\Shop\Consents;
use Source\Services\Shop\Policies;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/politicas');
$act = static fn(string $action, string $template, string $label, string $confirm = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="template" value="' . $template . '"><button class="studio-btn sm"' . ($confirm !== '' ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Políticas</h1><p class="studio-page-description">As páginas que a lei pede, preenchidas com os dados da loja e com os serviços que ela usa.</p></div></section>
<p class="loja-note">Os textos são modelos feitos a partir da lei. Peça para um advogado revisar antes de publicar a loja.</p>
<?php if ($missing): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Falta preencher</h2></header><ul class="loja-list loja-missing"><?php foreach ($missing as [$name, $why, $link]): ?><li><span><strong><?= $e($name) ?></strong><small><?= $e($why) ?></small></span><a class="studio-btn sm" href="<?= url($link) ?>">Preencher</a></li><?php endforeach; ?></ul></section><?php endif; ?>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Páginas</h2></header><div class="studio-table-wrap"><table class="studio-table loja-policies"><thead><tr><th>Página</th><th>Texto</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
        <?php foreach (Policies::TEMPLATES as $key => [$title]): $page = $pages[$key]; $lost = $page && !$page->template ? Policies::unmentioned($key, $page) : []; ?><tr><td><strong><?= $e($page->title ?? $title) ?></strong><small><?= !$page ? 'Ainda não existe' : ($page->status === 'post' ? '/p/' . $e($page->uri) : 'Não publicada') ?></small></td>
            <td><span class="loja-status <?= !$page || $page->status !== 'post' ? 'pending' : 'active' ?>"><?= !$page ? 'Falta criar' : ($page->template ? 'Segue o modelo' : 'Texto da loja') ?></span><?php if ($lost): ?><small>Não cita: <?= $e(implode(', ', $lost)) ?></small><?php endif; ?></td>
            <td class="studio-table-action"><div class="loja-actions"><?php if (!$page) echo $act('adopt', $key, 'Criar'); else { ?><?php if ($page->status === 'post'): ?><a class="studio-btn sm" href="<?= url("/p/{$page->uri}") ?>" target="_blank">Ver</a><?php endif; ?><a class="studio-btn sm" href="<?= url("/painel/page/{$page->id}") ?>">Editar</a><?php if (!$page->template) echo $act('adopt', $key, 'Usar o modelo', 'Trocar o texto desta página pelo modelo? O seu texto fica guardado e pode voltar.'); elseif ($page->own_content !== null) echo $act('back', $key, 'Voltar ao meu texto', 'Voltar ao texto que a loja tinha antes do modelo?'); } ?></div></td></tr><?php endforeach; ?></tbody></table></div>
        <p class="loja-help">A página que segue o modelo muda sozinha quando você troca os dados da loja, liga um meio de pagamento ou um serviço de anúncio. Se você editar o texto, ela passa a ser sua e a loja não mexe mais.</p></section>
    <div><section class="studio-panel" id="regras"><header class="studio-panel-header"><h2 class="studio-panel-title">Dados dos textos</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
        <label class="studio-field studio-label">E-mail para assuntos de privacidade<input class="studio-input" type="email" name="email" maxlength="190" value="<?= $e($stored) ?>" placeholder="<?= $e(CONF_MAIL_SUPPORT ?: 'privacidade@sualoja.com.br') ?>"></label>
        <label class="studio-field studio-label">Responsável pelos dados pessoais (opcional)<input class="studio-input" name="officer" maxlength="120" value="<?= $e($rules['officer']) ?>"></label>
        <p class="loja-help">É o “encarregado” da LGPD. Empresa pequena pode não ter um, mas precisa de um contato para o cliente.</p>
        <label class="studio-check"><input type="checkbox" name="hygiene" value="1" <?= $rules['hygiene'] ? 'checked' : '' ?>><span>A loja vende moda praia ou íntima</span></label>
        <p class="loja-help">Inclui o pedido de provar por cima da roupa íntima. Lacre ou etiqueta fora não impede a desistência em 7 dias.</p>
        <?php if (Policies::returnsOnline()): ?><p class="loja-help">Os prazos e custos de troca ficam em <a href="<?= url('/painel/loja/trocas/regras') ?>">Regras de troca</a>.</p><?php endif; ?>
        <div><button class="studio-btn primary">Salvar</button></div></form></section>
    <section class="studio-panel" id="cookies"><header class="studio-panel-header"><h2 class="studio-panel-title">Aviso de cookies</h2></header><div class="loja-gap">
        <?php if (!$services): ?><p class="loja-help">A loja não usa serviços de medição nem de anúncios, então o aviso não aparece. Ele entra sozinho quando você liga um em <a href="<?= url('/painel/loja/redes') ?>">Redes e anúncios</a>.</p>
        <?php else: ?><dl class="loja-facts"><dt>Serviços</dt><dd><?= $e(implode(', ', array_map(static fn(string $key): string => Consents::SERVICES[$key][0], $services))) ?></dd><dt>Escolhas em 30 dias</dt><dd><?= (int)$totals->total ?></dd><dt>Aceitaram tudo</dt><dd><?= (int)$totals->every ?></dd><dt>Recusaram tudo</dt><dd><?= (int)$totals->none ?></dd></dl><?php endif; ?>
        <form class="loja-actions ajax_off" method="get" action="<?= $post ?>#cookies"><label class="studio-field studio-label" style="flex:1">Conferir um registro<input class="studio-input" name="registro" maxlength="32" value="<?= $e($record) ?>" placeholder="Código do visitante"></label><button class="studio-btn">Conferir</button></form>
        <?php if ($record !== ''): ?><ul class="loja-list"><?php if (!$history): ?><li>Nenhuma escolha com este código.</li><?php endif; ?><?php foreach ($history as $row): ?><li><span><?= date_fmt($row->created_at, 'd/m/Y H:i') ?><small>Medição: <?= $row->analytics ? 'aceita' : 'recusada' ?>. Anúncios: <?= $row->ads ? 'aceitos' : 'recusados' ?>.</small></span></li><?php endforeach; ?></ul><?php endif; ?>
        <p class="loja-help">O visitante vê o código dele em “Escolher cookies”, no pé da loja. O registro não guarda nome nem IP.</p></div></section></div>
</div>
