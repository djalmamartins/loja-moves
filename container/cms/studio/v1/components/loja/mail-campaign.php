<?php
use Source\Services\Shop\MailCampaigns;
use Source\Services\Shop\Money;
use Source\Services\Shop\Site;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$c = $campaign->content;
$self = url("/painel/loja/campanha/{$campaign->id}");
$many = static fn(int $n): string => number_format($n, 0, ',', '.');
$tone = ['done' => 'active', 'sending' => 'active', 'scheduled' => 'pending', 'paused' => 'pending'][$campaign->status] ?? '';
$button = static fn(string $action, string $label, string $confirm = ''): string => '<form method="post" action="' . $self . '">' . csrf_input() . '<input type="hidden" name="id" value="' . (int)$campaign->id . '"><input type="hidden" name="action" value="' . $action . '"><button class="studio-btn"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
$input = static fn(string $key, string $label, int $max, string $value, string $hint = '', string $more = ''): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" name="' . $key . '" maxlength="' . $max . '" value="' . $e($value) . '" placeholder="' . $e($hint) . '"' . $more . '></label>';
$select = static function (string $key, string $label, array $list, string $chosen) use ($e): string {
    $html = '<label class="studio-field studio-label">' . $label . '<select class="studio-select" name="' . $key . '">';
    foreach ($list as $value => $name) {
        $html .= '<option value="' . $e($value) . '"' . ($chosen === (string)$value ? ' selected' : '') . '>' . $e($name) . '</option>';
    }
    return $html . '</select></label>';
};
$share = static fn(int $part, int $of): string => $of ? number_format($part / $of * 100, 1, ',', '') . '%' : '0%';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Campanhas de e-mail</p><h1 class="studio-page-title"><?= $e($campaign->name) ?></h1><p class="studio-page-description"><span class="loja-status <?= $tone ?>"><?= MailCampaigns::LABELS[$campaign->status] ?></span><?php if ($campaign->status === 'scheduled'): ?> para <?= date_fmt($campaign->send_at, 'd/m/Y H:i') ?><?php endif; ?></p></div>
    <div class="studio-page-actions"><a class="studio-btn" href="<?= url('/painel/loja/campanhas') ?>">Voltar</a><?php if ($draft): ?><?= $button('delete', 'Excluir', 'Excluir este rascunho?') ?><button class="studio-btn" form="campanha" name="action" value="test">Enviar teste</button><button class="studio-btn primary" form="campanha">Salvar</button>
    <?php else: ?><?= $button('copy', 'Duplicar') ?><?= $campaign->status === 'sending' ? $button('pause', 'Pausar') : '' ?><?= $campaign->status === 'paused' ? $button('resume', 'Retomar') : '' ?><?= in_array($campaign->status, ['scheduled', 'sending', 'paused'], true) ? $button('cancel', $campaign->status === 'scheduled' ? 'Cancelar agendamento' : 'Cancelar envio', $campaign->status === 'scheduled' ? 'Cancelar o agendamento?' : 'Parar de vez? Quem ainda não recebeu não vai receber.') : '' ?><?php endif; ?></div></section>
<?php if ($campaign->note !== ''): ?><div class="loja-note"><?= $e($campaign->note) ?></div><?php endif; ?>
<?php if ($results): ?><?php if ($campaign->simulated): ?><div class="loja-note"><strong>Envio simulado.</strong> Estes números mostram o caminho da campanha. Ninguém recebeu.</div><?php endif; ?>
<div class="loja-kpis"><div><span><?= $campaign->simulated ? 'Envios simulados' : 'Enviados' ?></span><strong><?= $many((int)$results->sent) ?></strong><small>de <?= $many((int)$results->total) ?><?= $results->waiting ? ', faltam ' . $many((int)$results->waiting) : '' ?></small></div><div><span>Clicaram</span><strong><?= $many((int)$results->clicked) ?></strong><small><?= $share((int)$results->clicked, (int)$results->sent) ?></small></div><div><span>Saíram da lista</span><strong><?= $many((int)$results->gone) ?></strong><small><?= $share((int)$results->gone, (int)$results->sent) ?></small></div><div><span>Vendas com o cupom</span><strong><?= $results->sales ? Money::format(Money::cents($results->sales->total)) : 'Sem cupom' ?></strong><small><?= $results->sales ? ((int)$results->sales->orders === 1 ? '1 pedido pago' : (int)$results->sales->orders . ' pedidos pagos') : 'Use um cupom para medir' ?></small></div></div>
<?php if ($results->reasons): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Não receberam</h2></header><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Motivo</th><th>Pessoas</th></tr></thead><tbody><?php foreach ($results->reasons as $reason): ?><tr><td><?= $e($reason->reason) ?></td><td><?= $many((int)$reason->many) ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?><?php endif; ?>
<?php if ($draft): ?><div class="wheel-editor">
<form class="wheel-editor__form mail-editor" id="campanha" method="post" enctype="multipart/form-data" action="<?= $self ?>" data-wheel-editor><?= csrf_input() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$campaign->id ?>">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Mensagem</h2></header>
        <div class="studio-fields-two"><?= $input('name', 'Nome no painel', 80, $campaign->name) ?><?= $input('subject', 'Assunto', 150, $campaign->subject, 'Chegou a coleção nova') ?></div>
        <?= $input('preheader', 'Resumo que aparece ao lado do assunto (opcional)', 120, $c->preheader) ?>
        <?= $input('title', 'Título', 120, $c->title) ?>
        <label class="studio-field studio-label">Texto<textarea class="studio-input" name="text" rows="5" maxlength="3000"><?= $e($c->text) ?></textarea></label>
        <div class="studio-fields-two"><?= $input('button', 'Botão', 40, $c->button, 'Ver a coleção') ?><?= $input('link', 'Botão leva para', 255, $c->link, '/loja', ' list="campanha-destinos"') ?></div><datalist id="campanha-destinos"><?php foreach ($destinations as $path => $name): ?><option value="<?= $e($path) ?>"><?= $e($name) ?></option><?php endforeach; ?></datalist></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Imagem, produtos e cupom</h2></header>
        <div><p class="cms-label">Imagem, 1200 × 600 pixels (opcional)</p><?php $this->insert('components/site/partials/picture', ['id' => 'campanha-imagem', 'name' => 'image', 'file' => 'image_file', 'value' => $c->image, 'src' => $c->image === '' ? '' : Site::picture($c->image, 600, 300)]) ?><p class="loja-help">Uma imagem enviada do computador entra na prévia depois de salvar.</p></div>
        <div class="studio-fields-two"><?= $select('products', 'Produtos, até quatro', MailCampaigns::SOURCES, $c->products) ?><?php $list = array_column($coupons, 'code', 'code'); echo $select('coupon', 'Cupom', ['' => 'Nenhum'] + $list + ($c->coupon !== '' ? [$c->coupon => $c->coupon] : []), $c->coupon); ?></div>
        <p class="loja-help">Preços e estoque são os da hora do envio. Crie o cupom em <a href="<?= url('/painel/loja/cupons') ?>">Cupons</a>.</p></section>
    <section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Público e envio</h2><p>Cada pessoa recebe no máximo <?= MailCampaigns::WEEKLY ?> campanhas em sete dias.</p></div></header>
        <div class="studio-fields-two"><?= $select('audience', 'Quem recebe', array_combine(array_keys(MailCampaigns::AUDIENCES), array_map(static fn(string $key, string $name): string => $name . ' (' . $many($counts[$key]) . ')', array_keys(MailCampaigns::AUDIENCES), MailCampaigns::AUDIENCES)), $campaign->audience) ?><label class="studio-field studio-label">Quando (vazio envia agora)<input class="studio-input" type="datetime-local" name="send_at"></label></div>
        <p class="loja-help">Para quem ganhou cupom e não usou, o e-mail mostra o cupom da própria pessoa.</p>
        <div class="loja-actions"><button class="studio-btn primary" name="action" value="send" data-confirm-submit="<?= $real ? 'Enviar esta campanha para o público escolhido? Depois que um e-mail sai, não dá para desfazer.' : 'Simular o envio desta campanha? Ninguém vai receber.' ?>"><?= $real ? 'Enviar campanha' : 'Simular envio' ?></button></div></section>
</form>
<aside class="wheel-editor__side">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Prévia</h2></header><iframe class="wheel-preview" title="Prévia do e-mail" data-wheel-preview sandbox="allow-same-origin"></iframe></section>
    <section class="studio-panel" data-wheel-notes <?= $problems || $warnings ? '' : 'hidden' ?>><header class="studio-panel-header"><h2 class="studio-panel-title">Antes de enviar</h2></header><ul class="wheel-notes" data-wheel-list><?php foreach ($problems as $problem): ?><li class="is-bad"><?= $e($problem) ?></li><?php endforeach; ?><?php foreach ($warnings as $warning): ?><li><?= $e($warning) ?></li><?php endforeach; ?></ul></section>
</aside></div>
<?php else: ?><section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= $e($campaign->subject) ?></h2><p><?= MailCampaigns::AUDIENCES[$campaign->audience] ?? '' ?></p></div></header><iframe class="wheel-preview mail-preview" title="E-mail da campanha" srcdoc="<?= $e($html) ?>" sandbox></iframe></section><?php endif; ?>
