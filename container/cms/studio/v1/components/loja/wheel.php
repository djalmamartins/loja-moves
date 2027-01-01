<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Wheels;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$s = $wheel->settings;
$draw = $wheel->mode === 'draw';
$self = url("/painel/loja/roleta/{$wheel->id}");
$input = static fn(string $key, string $label, int $max, string $hint = ''): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" name="' . $key . '" maxlength="' . $max . '" value="' . $e($s->$key) . '" placeholder="' . $e($hint) . '"></label>';
$select = static function (string $key, string $label, array $list) use ($s, $e): string {
    $html = '<label class="studio-field studio-label">' . $label . '<select class="studio-select" name="' . $key . '">';
    foreach ($list as $value => $name) {
        $html .= '<option value="' . $value . '"' . ((string)$s->$key === (string)$value ? ' selected' : '') . '>' . $e($name) . '</option>';
    }
    return $html . '</select></label>';
};
$date = static fn(?string $value): string => $value ? date_fmt($value, 'Y-m-d\TH:i') : '';
[$state, $tone] = ['running' => ['No ar', 'active'], 'waiting' => ['Agendada', 'pending'], 'ended' => ['Encerrada', ''], 'off' => ['Desligada', '']][$wheel->state];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Roleta e presentes</p><h1 class="studio-page-title"><?= $e($wheel->name) ?></h1><p class="studio-page-description"><span class="loja-status <?= $tone ?>"><?= $state ?></span></p></div>
    <div class="studio-page-actions"><a class="studio-btn" href="<?= url('/painel/loja/roletas') ?>">Voltar</a><form method="post" action="<?= url('/painel/loja/roletas') ?>"><?= csrf_input() ?><input type="hidden" name="id" value="<?= (int)$wheel->id ?>"><input type="hidden" name="back" value="1"><input type="hidden" name="action" value="<?= $wheel->active ? 'off' : 'on' ?>"><button class="studio-btn"><?= $wheel->active ? 'Desligar' : 'Ligar na loja' ?></button></form><button class="studio-btn primary" form="roleta-editor">Salvar</button></div></section>
<?php if ((int)$results->spins): ?><div class="loja-kpis"><div><span>Participantes</span><strong><?= (int)$results->spins ?></strong></div><div><span>Prêmios entregues</span><strong><?= (int)$results->won ?></strong></div><div><span>Cupons em pedidos pagos</span><strong><?= (int)$results->used ?></strong></div><div><span>Vendas com esses cupons</span><strong><?= Money::format(Money::cents($results->sales)) ?></strong></div></div><?php endif; ?>
<div class="wheel-editor">
<form class="wheel-editor__form" id="roleta-editor" method="post" action="<?= $self ?>" data-wheel-editor><?= csrf_input() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$wheel->id ?>">
    <section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= $draw ? 'Prêmios' : 'Presente' ?></h2><p><?= $draw ? 'Até ' . Wheels::SLICES . ' fatias. A chance de cada uma aparece para o cliente nas regras.' : 'Todos que deixarem o e-mail recebem este cupom.' ?></p></div><?php if ($draw): ?><strong class="wheel-total" data-wheel-total aria-live="polite"></strong><?php endif; ?></header>
        <ul class="cms-rows wheel-prizes<?= $draw ? '' : ' wheel-prizes--one' ?>" data-rows data-limit="<?= Wheels::SLICES ?>"><?php foreach ($prizes as $i => $prize) $this->insert('components/loja/partials/wheel-prize', ['i' => $i, 'prize' => $prize, 'mode' => $wheel->mode, 'variants' => $variants]); ?></ul>
        <?php if ($draw): ?><template><?php $this->insert('components/loja/partials/wheel-prize', ['i' => '__i__', 'prize' => null, 'mode' => 'draw', 'variants' => $variants]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon>Adicionar fatia</button>
        <p class="loja-help">Quando um prêmio acaba, ele sai da roleta e a chance dele passa para as fatias sem prêmio. O brinde sai do estoque quando o pedido é fechado.</p><?php endif; ?></section>
    <section class="studio-panel loja-gap"><header class="studio-panel-header"><h2 class="studio-panel-title">Textos</h2></header>
        <div class="studio-fields-two"><label class="studio-field studio-label">Nome no painel<input class="studio-input" name="name" maxlength="80" value="<?= $e($wheel->name) ?>"></label><?= $input('title', 'Título', 60) ?></div>
        <div class="studio-fields-two"><?= $input('text', 'Texto', 160) ?><?= $input('button', 'Botão', 30) ?></div>
        <?php if ($draw): ?><?= $input('lose', 'Quando não ganha', 120) ?><?php endif; ?>
        <label class="studio-check"><input type="checkbox" name="ask_name" value="1" <?= $s->ask_name ? 'checked' : '' ?>><span>Pedir também o nome<small>Cada campo a mais faz menos gente participar.</small></span></label></section>
    <section class="studio-panel loja-gap"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Onde e quando aparece</h2><p>Nunca aparece no carrinho, no fechamento, nos pedidos nem na conta.</p></div></header>
        <label class="studio-check"><input type="checkbox" name="popup" value="1" <?= $wheel->popup ? 'checked' : '' ?>><span>Mostrar em pop-up<small>Sem isso, ela só aparece nas páginas em que você puser a seção Cadastro de contatos.</small></span></label>
        <div class="studio-fields-two"><?= $select('where', 'Em quais páginas', Wheels::PLACES) ?><?= $select('trigger', 'Quando abre', Wheels::TRIGGERS) ?></div>
        <div class="studio-fields-two"><label class="studio-field studio-label">Segundos de espera<input class="studio-input" type="number" min="5" max="120" name="delay" value="<?= (int)$s->delay ?>"></label><label class="studio-field studio-label">Quem fechou só vê de novo depois de (dias)<input class="studio-input" type="number" min="1" max="90" name="again" value="<?= (int)$s->again ?>"></label></div>
        <div class="studio-fields-two"><label class="studio-field studio-label">Começa (opcional)<input class="studio-input" type="datetime-local" name="starts_at" value="<?= $date($wheel->starts_at) ?>"></label><label class="studio-field studio-label">Acaba (opcional)<input class="studio-input" type="datetime-local" name="ends_at" value="<?= $date($wheel->ends_at) ?>"></label></div></section>
    <section class="studio-panel loja-gap"><header class="studio-panel-header"><h2 class="studio-panel-title">Regras</h2></header>
        <?= $select('repeat', 'Cada pessoa participa', Wheels::REPEATS) ?>
        <label class="studio-field studio-label">Regras a mais (opcional)<textarea class="studio-input" name="rules" rows="3" maxlength="1000"><?= $e($s->rules) ?></textarea><small>Prazo, limite por pessoa, compra mínima e chances já entram sozinhos.</small></label>
        <?php if ($draw): ?><div class="loja-note wheel-law"><strong>Sorteio de prêmios pode precisar de autorização.</strong> A Lei 5.768/71 exige autorização do Ministério da Fazenda para distribuir prêmios por sorteio, com multa de até o valor total dos prêmios e proibição de até dois anos. Desconto igual para todos, sem sorte, em geral não precisa. Confirme com um advogado antes de ligar.</div>
        <?= $input('permit', 'Número da autorização', 60, 'Aparece nas regras') ?>
        <label class="studio-check"><input type="checkbox" name="checked" value="1" <?= $s->checked ? 'checked' : '' ?>><span>Já conferi com um advogado que esta roleta pode funcionar sem esse número<small>A escolha fica registrada.</small></span></label><?php endif; ?></section>
</form>
<aside class="wheel-editor__side">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Prévia</h2></header><iframe class="wheel-preview" title="Prévia da roleta" data-wheel-preview sandbox="allow-same-origin"></iframe></section>
    <section class="studio-panel" data-wheel-notes <?= $problems || $warnings ? '' : 'hidden' ?>><header class="studio-panel-header"><h2 class="studio-panel-title">Antes de ligar</h2></header><ul class="wheel-notes" data-wheel-list><?php foreach ($problems as $problem): ?><li class="is-bad"><?= $e(mb_strtoupper(mb_substr($problem, 0, 1)) . mb_substr($problem, 1)) ?></li><?php endforeach; ?><?php foreach ($warnings as $warning): ?><li><?= $e($warning) ?></li><?php endforeach; ?></ul></section>
</aside>
</div>
