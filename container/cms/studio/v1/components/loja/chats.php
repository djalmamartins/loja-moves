<?php
$this->layout('layouts/studio');
$e = static fn($value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/conversas');
$labels = ['open' => 'Respondida pela IA', 'waiting' => 'Esperando a loja', 'done' => 'Atendida'];
$dots = ['open' => '', 'waiting' => 'pending', 'done' => 'paid'];
$hidden = csrf_input();
$reach = static function (object $chat): string {
    if (str_contains((string)$chat->contact, '@')) {
        return 'mailto:' . rawurlencode($chat->contact) . '?subject=' . rawurlencode('Seu atendimento na ' . CONF_SITE_NAME);
    }
    return 'https://wa.me/' . (strlen((string)$chat->contact) > 11 ? '' : '55') . $chat->contact . '?text=' . rawurlencode("Olá, {$chat->name}! Aqui é da " . CONF_SITE_NAME . '. Vi a sua mensagem no site.');
};
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Clientes</p><h1 class="studio-page-title">Conversas do site</h1><p class="studio-page-description">O atendente com IA responde na loja, e quem pede uma pessoa aparece primeiro aqui.</p></div>
    <div class="loja-actions"><a class="studio-btn<?= $waiting ? '' : ' primary' ?>" href="<?= $page ?>"<?= $waiting ? '' : ' aria-current="page"' ?>>Todas</a><a class="studio-btn<?= $waiting ? ' primary' : '' ?>" href="<?= $page ?>?ver=espera"<?= $waiting ? ' aria-current="page"' : '' ?>>Esperando a loja<?= $queue ? " ({$queue})" : '' ?></a></div></section>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Conversas</h2></header>
        <?php if (!$chats): ?><div class="studio-empty"><?= $waiting ? 'Ninguém está esperando resposta.' : 'Nenhuma conversa ainda.' ?></div><?php else: ?>
        <ul class="loja-list loja-chats"><?php foreach ($chats as $chat): ?><li<?= $chosen && $chosen->id === $chat->id ? ' class="is-open"' : '' ?>><span><a href="<?= $page ?>?<?= $waiting ? 'ver=espera&amp;' : '' ?>conversa=<?= (int)$chat->id ?>#conversa"><?= $e($chat->name ?: mb_strimwidth((string)$chat->question, 0, 90, '…') ?: 'Sem mensagem') ?></a><small><?= date_fmt($chat->updated_at, 'd/m/Y H:i') ?> · <?= (int)$chat->messages === 1 ? '1 pergunta' : (int)$chat->messages . ' perguntas' ?></small></span><span class="loja-status <?= $dots[$chat->status] ?>"><?= $labels[$chat->status] ?></span></li><?php endforeach; ?></ul>
        <?= $pager->render() ?><?php endif; ?>
        <p class="loja-help">As conversas ficam guardadas por <?= \Source\Services\Shop\Ai\Attendant::DAYS ?> dias. CPF, telefone, endereço, cartão e e-mail digitados na conversa são apagados antes de gravar, nos formatos mais comuns.</p>
    </section>
    <div>
        <?php if ($chosen): ?><section class="studio-panel" id="conversa"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $e($chosen->name ?: 'Conversa') ?></h2><span class="loja-status <?= $dots[$chosen->status] ?>"><?= $labels[$chosen->status] ?></span></header>
            <?php if ($chosen->reason): ?><p class="loja-note"><?= $e($chosen->reason) ?></p><?php endif; ?>
            <div class="loja-talk"><?php foreach ($messages as $message): ?><p class="<?= $message['author'] === 'customer' ? 'is-customer' : '' ?>"><b><?= $message['author'] === 'customer' ? 'Cliente' : 'Atendente com IA' ?></b><?= nl2br($e($message['text'])) ?></p><?php endforeach; ?></div>
            <div class="loja-actions loja-ai__actions"><?php if ($chosen->contact): ?><a class="studio-btn primary" href="<?= $e($reach($chosen)) ?>" target="_blank" rel="noopener"><?= str_contains($chosen->contact, '@') ? 'Responder por e-mail' : 'Responder no WhatsApp' ?></a><?php endif; ?>
                <?php if ($chosen->status === 'waiting'): ?><form method="post" action="<?= $page ?>"><?= $hidden ?><input type="hidden" name="action" value="done"><input type="hidden" name="chat" value="<?= (int)$chosen->id ?>"><button class="studio-btn">Marcar como atendida</button></form><?php endif; ?>
                <form method="post" action="<?= $page ?>"><?= $hidden ?><input type="hidden" name="action" value="delete"><input type="hidden" name="chat" value="<?= (int)$chosen->id ?>"><button class="studio-btn danger" data-confirm-submit="Apagar esta conversa? Não dá para desfazer.">Apagar</button></form></div>
            <?php if ($chosen->contact): ?><p class="loja-help loja-chats__contact"><?= $e($chosen->contact) ?></p><?php endif; ?></section><?php endif; ?>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Atendente com IA</h2><span class="loja-status <?= $on ? 'active' : '' ?>"><?= $on ? 'Ligado' : 'Desligado' ?></span></header>
            <?php if (!$limit): ?><p class="loja-help">O seu plano não tem o atendente com IA.</p><?php else: ?>
            <?php if (!$real): ?><p class="loja-note">Demonstração: a IA ainda não está ligada. Com o atendente ligado, só quem entrou no painel vê a janela na loja, com respostas de exemplo.</p><?php endif; ?>
            <p class="loja-help">Restam <b><?= $left ?></b> de <?= $limit ?> conversas neste mês. Quando acabam, o atendente passa direto para uma pessoa.</p>
            <p class="loja-help">Ele responde com os produtos, o estoque, o frete, as perguntas frequentes e as páginas da loja. Quanto mais completos estiverem, melhor ele responde. Não dá desconto nem cancela pedido.</p>
            <?php if ($canSwitch): ?><form class="loja-ai__actions" method="post" action="<?= $page ?>"><?= $hidden ?><input type="hidden" name="action" value="switch"><input type="hidden" name="on" value="<?= $on ? '' : '1' ?>"><button class="studio-btn<?= $on ? '' : ' primary' ?>"><?= $on ? 'Desligar atendente' : 'Ligar atendente' ?></button></form><?php endif; ?><?php endif; ?>
        </section>
    </div>
</div>
