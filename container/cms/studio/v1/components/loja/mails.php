<?php
use Source\Services\Shop\MailTexts;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/emails');
[$label, , , , $fields] = MailTexts::TYPES[$type];
$meaning = ['nome' => 'primeiro nome do cliente', 'pedido' => 'número do pedido', 'prazo' => 'até quando dá para pagar', 'produto' => 'nome do produto', 'devolucao' => 'número da troca ou devolução', 'empresa' => 'nome da empresa', 'loja' => 'nome da loja'];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Configurações</p><h1 class="studio-page-title">Textos dos e-mails</h1><p class="studio-page-description">Escreva do seu jeito os avisos que a loja manda. Itens, valores, rastreio e botão entram sozinhos.</p></div></section>
<div class="loja-cols loja-mails">
    <div>
        <section class="studio-panel"><form class="ajax_off" method="get" action="<?= $post ?>"><label class="studio-field studio-label">E-mail<select class="studio-select" name="email" onchange="this.form.submit()"><?php foreach (MailTexts::TYPES as $key => $item): ?><option value="<?= $key ?>" <?= $key === $type ? 'selected' : '' ?>><?= $item[0] ?><?= MailTexts::edited($key) ? ' (mudado)' : '' ?></option><?php endforeach; ?></select></label><noscript><button class="studio-btn">Abrir</button></noscript></form></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title"><?= $label ?></h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save"><input type="hidden" name="type" value="<?= $type ?>">
            <label class="studio-field studio-label">Assunto<input class="studio-input" name="subject" maxlength="<?= MailTexts::LIMITS['subject'] ?>" value="<?= $e($texts['subject']) ?>"></label>
            <label class="studio-field studio-label">Título<input class="studio-input" name="title" maxlength="<?= MailTexts::LIMITS['title'] ?>" value="<?= $e($texts['title']) ?>"></label>
            <label class="studio-field studio-label">Texto<textarea class="studio-input" name="text" rows="6" maxlength="<?= MailTexts::LIMITS['text'] ?>"><?= $e($texts['text']) ?></textarea></label>
            <p class="loja-help">Campos que a loja troca na hora do envio: <?php foreach ($fields as $i => $field): ?><?= $i ? ', ' : '' ?><code>{<?= $field ?>}</code> <?= $meaning[$field] ?><?php endforeach; ?>. Um campo apagado volta ao texto original.<?php if ($type === 'reminder'): ?> O cupom do lembrete, quando existe, entra no fim do texto.<?php endif; ?></p>
            <div class="loja-actions"><button class="studio-btn primary">Salvar texto</button></div></form>
            <?php if (MailTexts::edited($type)): ?><form method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="type" value="<?= $type ?>"><button class="studio-btn sm" data-confirm-submit="Voltar ao texto original deste e-mail?">Voltar ao original</button></form><?php endif; ?></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Rodapé de todos</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="footer"><input type="hidden" name="type" value="<?= $type ?>">
            <label class="studio-field studio-label">Texto do rodapé (opcional)<textarea class="studio-input" name="footer" rows="3" maxlength="600" placeholder="Dúvidas? Responda este e-mail."><?= $e($footer) ?></textarea></label><div><button class="studio-btn">Salvar rodapé</button></div></form></section>
    </div>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Como o cliente recebe</h2></header><iframe class="loja-mail-preview" title="Prévia do e-mail" src="<?= url("/painel/loja/emails/previa/{$type}") ?>"></iframe><p class="loja-help">A prévia usa um pedido de exemplo e mostra o texto salvo.</p></section>
</div>
