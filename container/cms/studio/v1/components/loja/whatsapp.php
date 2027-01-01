<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Store;
use Source\Services\Shop\WhatsApp\Meta;
use Source\Services\Shop\WhatsApp\Notices;
use Source\Services\Shop\WhatsApp\Senders;
use Source\Services\Shop\WhatsApp\Texts;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/whatsapp');
$many = static fn(int $n): string => number_format($n, 0, ',', '.');
$css = '/assets/css/whatsapp.css';
$phone = static fn(string $p): string => preg_replace('/^55(\d{2})(\d{5})(\d{4})$/', '($1) $2-$3', $p);
$tones = ['queued' => 'pending', 'sending' => 'pending', 'sent' => 'active', 'delivered' => 'active', 'read' => 'active', 'failed' => 'error'];
$bubble = static function (string $moment, string $text) use ($e): string {
    $buttons = [Texts::ALL[$moment][5], ...(Texts::marketing($moment) ? [Texts::STOP] : [])];
    return '<div class="wa-bubble"><p>' . $e($text) . '</p><small>' . Texts::FOOTER . '</small>' . implode('', array_map(static fn(string $b): string => '<span>' . $e($b) . '</span>', $buttons)) . '</div>';
};
$hours = static function (string $name, string $label, int $from, int $to, int $chosen) use ($e): string {
    $html = "<label class=\"studio-field studio-label\">{$label}<select class=\"studio-select\" name=\"{$name}\">";
    foreach (range($from, $to) as $hour) {
        $html .= "<option value=\"{$hour}\"" . ($hour === $chosen ? ' selected' : '') . ">{$hour}h</option>";
    }
    return $html . '</select></label>';
};
$button = static fn(string $action, string $label, string $confirm = '', string $class = '', string $more = ''): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $action . '">' . $more . '<button class="studio-btn ' . $class . '"' . ($confirm ? ' data-confirm-submit="' . $e($confirm) . '"' : '') . '>' . $label . '</button></form>';
$price = require dirname(__DIR__, 6) . '/config/whatsapp.php';
?>
<link rel="stylesheet" href="<?= themeStudio($css, 'default') . '?v=' . filemtime(moves_container_path('studio', 'default') . $css) ?>">
<section class="studio-page-header"><div><p class="studio-eyebrow">Marketing</p><h1 class="studio-page-title">Avisos no WhatsApp</h1><p class="studio-page-description">Mensagens que saem sozinhas, só para quem aceitou receber no fechamento da compra.</p></div></section>
<?php if (!$real): ?><div class="loja-note"><strong>Envio simulado.</strong> Os avisos fazem todo o caminho e aparecem aqui embaixo, mas ninguém recebe.<?= $asking || !array_filter(Notices::SWITCHES, Notices::enabled(...)) ? '' : ' Nesta loja, a opção só aparece para os clientes quando o envio de verdade estiver ligado.' ?></div><?php endif; ?>
<div class="loja-kpis wa-kpis"><div><span><?= $real ? 'Enviados neste mês' : 'Simulados neste mês' ?></span><strong><?= $many($used) ?></strong><small>de até <?= $many($limit) ?></small></div><div><span><?= $real ? 'Custo estimado na Meta' : 'Quanto custaria na Meta' ?></span><strong><?= Money::format($cost) ?></strong><small>Preços de <?= date_fmt($price['checked'], 'd/m/Y') ?>, sem impostos</small></div><div><span>Aceitaram avisos do pedido</span><strong><?= $many((int)$accepted->orders) ?></strong></div><div><span>Aceitaram lembrete do carrinho</span><strong><?= $many((int)$accepted->marketing) ?></strong></div></div>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Quais avisos saem</h2><p>A Meta aprova cada texto antes do uso. Por isso eles são fixos.</p></div></header>
        <form class="wa-list" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="notices">
        <?php foreach (Notices::SWITCHES as $key): [$name, $when, $category] = Texts::ALL[$key]; ?><div class="wa-item"><div><label class="studio-check"><input type="checkbox" name="<?= $key ?>" value="1" <?= Notices::enabled($key) ? 'checked' : '' ?>><strong><?= $name ?></strong></label><p class="loja-help"><?= $when ?></p><p class="loja-help">Cerca de R$ <?= number_format($price['prices'][$category], 2, ',', '') ?> por mensagem<?= $category === 'MARKETING' ? ', porque a Meta conta como oferta' : '' ?>.</p></div><div><?= $bubble($key, Texts::sample($key)) ?></div></div><?php endforeach; ?>
        <p class="loja-help">Quem retira na loja recebe "Pronto para retirar" no lugar do aviso de envio. Venda de marketplace não gera aviso.</p>
        <div><button class="studio-btn primary">Salvar avisos</button></div></form></section>
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Horário e limites</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="rules">
            <div class="studio-fields-two"><?= $hours('from', 'Envia a partir das', 7, 20, Notices::number('whatsapp.from')) ?><?= $hours('until', 'Até as', 8, 22, Notices::number('whatsapp.until')) ?></div>
            <div class="studio-fields-two"><label class="studio-field studio-label">Pix: esperar (minutos)<input class="studio-input" name="pix_minutes" inputmode="numeric" maxlength="4" value="<?= Notices::number('whatsapp.pix.minutes') ?>"></label><label class="studio-field studio-label">Carrinho: esperar (horas)<input class="studio-input" name="cart_hours" inputmode="numeric" maxlength="2" value="<?= Notices::number('whatsapp.cart.hours') ?>"></label></div>
            <label class="studio-field studio-label">Máximo de avisos por mês<input class="studio-input" name="monthly" inputmode="numeric" maxlength="6" value="<?= $limit ?>"></label>
            <label class="studio-check"><input type="checkbox" name="sunday" value="1" <?= Store::enabled('whatsapp.sunday') ? 'checked' : '' ?>>Lembrar do carrinho também aos domingos</label>
            <p class="loja-help">Fora do horário, o aviso espera a próxima abertura. Cada aviso de pedido sai uma vez só. O de carrinho, no máximo um por pessoa a cada <?= Notices::PAUSE_DAYS ?> dias.</p>
            <div><button class="studio-btn primary">Salvar regras</button></div></form></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Envio de verdade</h2><span class="loja-status <?= $real ? 'active' : '' ?>"><?= $real ? 'Ligado' : 'Desligado' ?></span></header>
            <?php if (!$allowed): ?><p class="loja-help wa-flush">Ainda não foi liberado para esta loja. A Moveshop precisa concluir o cadastro dela na Meta. Depois, você conecta aqui o número da loja. As mensagens são cobradas pela Meta, direto de você.</p>
            <?php elseif (!$manages): ?><p class="loja-help wa-flush">Quem cuida das integrações da loja conecta o número e liga o envio.</p>
            <?php else: ?><div class="loja-gap">
                <?php if ($account['connected']): ?><dl class="loja-facts"><dt>Número</dt><dd><?= $e($account['number'] ?: 'Conectado') ?></dd><dt>Nome no WhatsApp</dt><dd><?= $e($account['name'] ?: 'Sem nome') ?></dd><?php foreach (array_keys(Texts::ALL) as $key): $template = $account['templates'][Texts::name($key)] ?? null; ?><dt><?= Texts::ALL[$key][0] ?></dt><dd><?= $e($template ? Meta::SITUATIONS[$template['status']] ?? $template['status'] : 'Falta mandar para aprovação') ?><?= $template && $template['category'] !== Texts::ALL[$key][2] ? '. A Meta mudou a categoria, e o preço pode ser outro' : '' ?></dd><?php endforeach; ?></dl>
                <div class="loja-actions"><?= $real ? $button('real', 'Voltar a simular') : $button('real', 'Ligar envio de verdade', 'Ligar o envio de verdade? Os clientes passam a receber, e a Meta cobra por mensagem entregue.', 'primary', '<input type="hidden" name="on" value="1">') ?><?= $button('submit', 'Mandar textos para aprovação') ?><?= $button('refresh', 'Atualizar situação') ?><?= $button('disconnect', 'Desconectar', 'Desconectar o número? O envio volta a ser simulado.', 'danger') ?></div><?php endif; ?>
                <details class="loja-details" <?= $account['connected'] ? '' : 'open' ?>><summary><?= $account['connected'] ? 'Trocar o número ou o acesso' : 'Conectar o número da loja' ?></summary><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="connect"><?php foreach (Meta::FIELDS as $field => $label): ?><label class="studio-field studio-label"><?= $label ?><input class="studio-input" type="<?= in_array($field, ['token', 'app_secret'], true) ? 'password' : 'text' ?>" name="<?= $field ?>" autocomplete="off" placeholder="<?= $account['connected'] ? 'Salvo. Preencha só para trocar' : '' ?>"></label><?php endforeach; ?><p class="loja-help">Os acessos ficam cifrados e não voltam para esta tela.</p><div><button class="studio-btn">Conectar</button></div></form></details></div><?php endif; ?></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Um cliente pediu para parar</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><label class="studio-field studio-label">Celular com DDD<input class="studio-input" name="phone" inputmode="tel" maxlength="20" placeholder="(31) 90000-0000" required></label>
            <p class="loja-help">Quem responde SAIR já sai sozinho. Apagar tira também o histórico, para pedidos sobre dados pessoais.</p>
            <div class="loja-actions"><button class="studio-btn" name="action" value="leave">Parar avisos</button><button class="studio-btn danger" name="action" value="erase" data-confirm-submit="Apagar o número, as autorizações e as mensagens dele?">Apagar</button></div></form></section>
    </div>
</div>
<section class="studio-panel" id="mensagens"><header class="studio-panel-header"><h2 class="studio-panel-title">Mensagens</h2></header>
    <form class="wa-filters" method="get" action="<?= $post ?>#mensagens"><label class="studio-field studio-label">Aviso<select class="studio-select" name="aviso"><option value="">Todos</option><?php foreach (Texts::ALL as $key => $text): ?><option value="<?= $key ?>" <?= $moment === $key ? 'selected' : '' ?>><?= $text[0] ?></option><?php endforeach; ?></select></label><label class="studio-field studio-label">Situação<select class="studio-select" name="situacao"><option value="">Todas</option><?php foreach (Notices::LABELS as $key => $label): ?><option value="<?= $key ?>" <?= $status === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label><button class="studio-btn">Filtrar</button></form>
    <div class="studio-table-wrap"><table class="studio-table wa-table"><thead><tr><th>Cliente</th><th>Aviso</th><th>Mensagem</th><th>Situação</th></tr></thead><tbody>
    <?php if (!$notices): ?><tr><td colspan="4"><div class="studio-empty"><?= $moment || $status ? 'Nenhuma mensagem com esse filtro.' : 'Nenhuma mensagem ainda. Ligue um aviso e faça uma compra de teste marcando a opção do WhatsApp.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($notices as $n): $sent = in_array($n->status, ['sent', 'delivered', 'read'], true); ?><tr><td><strong><?= $e($n->customer_name ?? 'Visitante') ?></strong><small><?= $phone($n->phone) ?></small></td><td><?= Texts::ALL[$n->moment][0] ?? '' ?><?php if ($n->order_id && $user->can('shop.orders')): ?><small><a href="<?= url("/painel/loja/pedido/{$n->order_id}") ?>">Pedido <?= $e($n->number) ?></a></small><?php endif; ?></td><td><?= $n->body !== '' ? $e($n->body) : '<small>O texto é montado na hora do envio.</small>' ?></td><td><span class="loja-status <?= $tones[$n->status] ?? '' ?>"><?= $n->simulated && $sent ? 'Simulado' : Notices::LABELS[$n->status] ?></span><small><?= $n->status === 'queued' ? 'Sai em ' . date_fmt($n->due_at, 'd/m \à\s H:i') : date_fmt($n->sent_at ?? $n->updated_at, 'd/m \à\s H:i') ?></small><?php if ($n->reason !== ''): ?><small><?= $e($n->reason) ?></small><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?= $paginator ?></section>
