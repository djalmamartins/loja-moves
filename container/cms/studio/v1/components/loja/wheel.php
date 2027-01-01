<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Site;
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
<section class="studio-page-header"><div><p class="studio-eyebrow">Roleta de descontos</p><h1 class="studio-page-title"><?= $e($wheel->name) ?></h1><p class="studio-page-description"><span class="loja-status <?= $tone ?>"><?= $state ?></span></p></div>
    <div class="studio-page-actions"><a class="studio-btn" href="<?= url('/painel/loja/roletas') ?>">Voltar</a><form method="post" action="<?= url('/painel/loja/roletas') ?>"><?= csrf_input() ?><input type="hidden" name="id" value="<?= (int)$wheel->id ?>"><input type="hidden" name="back" value="1"><input type="hidden" name="action" value="<?= $wheel->active ? 'off' : 'on' ?>"><button class="studio-btn"><?= $wheel->active ? 'Desligar' : 'Ligar na loja' ?></button></form><button class="studio-btn primary" form="roleta-editor">Salvar</button></div></section>
<?php if ((int)$results->spins): ?><div class="loja-kpis"><div><span>Participantes</span><strong><?= (int)$results->spins ?></strong></div><div><span>Cupons entregues</span><strong><?= (int)$results->won ?></strong></div><div><span>Cupons em pedidos pagos</span><strong><?= (int)$results->used ?></strong></div><div><span>Vendas com esses cupons</span><strong><?= Money::format(Money::cents($results->sales)) ?></strong></div></div><?php endif; ?>
<div class="wheel-editor">
<form class="wheel-editor__form" id="roleta-editor" method="post" enctype="multipart/form-data" action="<?= $self ?>" data-wheel-editor><?= csrf_input() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$wheel->id ?>">
    <section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= $draw ? 'Cupons' : 'Cupom' ?></h2><p><?= $draw ? 'Até ' . Wheels::SLICES . ' fatias. A chance de cada uma aparece para o cliente nas regras.' : 'Todos que deixarem o e-mail recebem este cupom.' ?></p></div><?php if ($draw): ?><strong class="wheel-total" data-wheel-total aria-live="polite"></strong><?php endif; ?></header>
        <ul class="cms-rows wheel-prizes<?= $draw ? '' : ' wheel-prizes--one' ?>" data-rows data-limit="<?= Wheels::SLICES ?>"><?php foreach ($prizes as $i => $prize) $this->insert('components/loja/partials/wheel-prize', ['i' => $i, 'prize' => $prize, 'mode' => $wheel->mode, 'variants' => $variants]); ?></ul>
        <?php if ($draw): ?><template><?php $this->insert('components/loja/partials/wheel-prize', ['i' => '__i__', 'prize' => null, 'mode' => 'draw', 'variants' => $variants]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon>Adicionar fatia</button>
        <p class="loja-help">Quando um cupom acaba, ele sai da roleta e a chance dele se divide entre os outros.</p><?php endif; ?></section>
    <section class="studio-panel loja-gap"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Cores e visual</h2><p>Campo vazio combina sozinho com a loja e com as outras cores.<?= $draw ? ' A cor de cada fatia fica na própria fatia.' : '' ?></p></div><button class="studio-btn sm" type="button" data-wheel-plain>Voltar às cores da loja</button></header>
        <div class="wheel-colors"><?php foreach (Wheels::COLORS as $key => [$label, $hint]): if (!$draw && in_array($key, ['rim', 'hub', 'seam'], true)) continue; ?><div class="cms-color"><input type="color" value="<?= $e($look[$key]) ?>" aria-label="<?= $label ?>" data-wheel-color="<?= $key ?>"><div><strong><?= $label ?></strong><small><?= $hint ?></small></div><input class="studio-input" name="colors[<?= $key ?>]" value="<?= $e($s->colors[$key] ?? '') ?>" maxlength="7" placeholder="Automática" aria-label="Código da cor: <?= $label ?>" data-wheel-hex="<?= $key ?>"></div><?php endforeach; ?></div>
        <div class="studio-fields-two"><?= $draw ? $select('side', 'Posição da roleta', Wheels::SIDES) : $select('side', 'Posição da imagem', Wheels::SIDES) ?><?= $select('corners', 'Cantos', Wheels::CORNERS) ?></div>
        <div><p class="cms-label">Imagem <?= $draw ? 'atrás da roleta' : 'ao lado do texto' ?>, 1000 × 1000 pixels (opcional)</p><?php $this->insert('components/site/partials/picture', ['id' => 'roleta-imagem', 'name' => 'image', 'file' => 'image_file', 'value' => $s->image, 'src' => $s->image === '' ? '' : Site::picture($s->image, 300, 300)]) ?><div class="wheel-picture-note"><p class="loja-help">Uma imagem enviada do computador entra na prévia depois de salvar.</p><button class="studio-btn sm" type="button" data-wheel-nopicture <?= $s->image === '' ? 'hidden' : '' ?>>Tirar imagem</button></div></div></section>
    <section class="studio-panel loja-gap"><header class="studio-panel-header"><h2 class="studio-panel-title">Textos</h2></header>
        <div class="studio-fields-two"><label class="studio-field studio-label">Nome no painel<input class="studio-input" name="name" maxlength="80" value="<?= $e($wheel->name) ?>"></label><?= $input('title', 'Título', 60) ?></div>
        <div class="studio-fields-two"><?= $input('text', 'Texto', 160) ?><?= $input('button', 'Botão', 30) ?></div>
        <div class="studio-fields-two"><?= $input('won', 'Aviso de quem ganhou', 60) ?><?= $draw ? $input('lose', 'Quando a fatia não dá desconto', 120) : '' ?></div>
        <div class="studio-fields-two"><?= $input('go', 'Botão depois de participar', 30) ?><label class="studio-field studio-label">Esse botão leva para<input class="studio-input" name="go_link" maxlength="255" value="<?= $e($s->go_link) ?>" list="roleta-destinos"></label></div><datalist id="roleta-destinos"><?php foreach ($destinations as $to => $label): ?><option value="<?= $e($to) ?>"><?= $e($label) ?></option><?php endforeach; ?></datalist>
        <label class="studio-check"><input type="checkbox" name="ask_name" value="1" <?= $s->ask_name ? 'checked' : '' ?>><span>Pedir também o nome<small>Cada campo a mais faz menos gente participar.</small></span></label></section>
    <section class="studio-panel loja-gap"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Onde e quando aparece</h2><p>Nunca aparece no carrinho, no fechamento, nos pedidos nem na conta.</p></div></header>
        <label class="studio-check"><input type="checkbox" name="popup" value="1" <?= $wheel->popup ? 'checked' : '' ?>><span>Mostrar em pop-up<small>Sem isso, ela só aparece nas páginas em que você puser a seção Cadastro de contatos.</small></span></label>
        <div class="studio-fields-two"><?= $select('where', 'Em quais páginas', Wheels::PLACES) ?><?= $select('trigger', 'Quando abre', Wheels::TRIGGERS) ?></div>
        <div class="studio-fields-two"><label class="studio-field studio-label">Segundos de espera<input class="studio-input" type="number" min="5" max="120" name="delay" value="<?= (int)$s->delay ?>"></label><?= $input('tab', 'Texto do botão no canto', 30, 'Igual ao título') ?></div>
        <div class="studio-fields-two"><?= $select('again', 'Para quem ainda não participou, aparece', Wheels::AGAIN) ?><?= $select('repeat', 'Depois que a pessoa participa', Wheels::AFTER) ?></div>
        <div class="studio-fields-two"><label class="studio-field studio-label">Começa (opcional)<input class="studio-input" type="datetime-local" name="starts_at" value="<?= $date($wheel->starts_at) ?>"></label><label class="studio-field studio-label">Acaba (opcional)<input class="studio-input" type="datetime-local" name="ends_at" value="<?= $date($wheel->ends_at) ?>"></label></div></section>
    <section class="studio-panel loja-gap"><header class="studio-panel-header"><h2 class="studio-panel-title">Regras</h2></header>
        <label class="studio-field studio-label">Regras a mais (opcional)<textarea class="studio-input" name="rules" rows="3" maxlength="1000"><?= $e($s->rules) ?></textarea><small>Prazo, limite por pessoa, compra mínima e chances já entram sozinhos.</small></label>
        <div><p class="cms-label">Fora desta e de todas as promoções</p><p class="loja-help"><?= $out['names'] ? 'Categorias: <strong>' . $e(implode(', ', $out['names'])) . '</strong>.' : ($out['products'] ? '' : 'Nada está de fora.') ?><?= $out['products'] ? ' Há produtos marcados um a um.' : '' ?><?= $out['names'] || $out['products'] ? ' O cupom não dá desconto nesses produtos, e isso aparece nas regras.' : '' ?> Para mudar, abra <a href="<?= url('/painel/loja/categorias') ?>">Categorias</a>.</p></div>
        <?php if ($draw): ?><div class="loja-note wheel-law"><strong>Um ponto para confirmar antes de usar numa loja publicada.</strong> A roleta dá cupom de desconto, e não prêmio. Mas o valor sai ao acaso, e a Lei 5.768/71 regula a distribuição de prêmios por sorte. Peça a um advogado para confirmar que a sua roleta pode funcionar assim.</div>
        <label class="studio-check"><input type="checkbox" name="checked" value="1" <?= $s->checked ? 'checked' : '' ?>><span>Um advogado já conferiu<small>A confirmação fica registrada.</small></span></label>
        <?= $input('permit', 'Número da autorização, se houver', 60, 'Aparece nas regras') ?><?php endif; ?></section>
</form>
<aside class="wheel-editor__side">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Prévia</h2><div class="loja-actions"><button class="studio-btn sm" type="button" data-wheel-try><?= $draw ? 'Girar de teste' : 'Ver o resultado' ?></button></div></header><iframe class="wheel-preview" title="Prévia da roleta" data-wheel-preview sandbox="allow-same-origin"></iframe><p class="loja-help">O teste não cria cupom nem conta como participação. Dá para repetir à vontade.</p></section>
    <section class="studio-panel" data-wheel-notes <?= $problems || $warnings ? '' : 'hidden' ?>><header class="studio-panel-header"><h2 class="studio-panel-title">Antes de ligar</h2></header><ul class="wheel-notes" data-wheel-list><?php foreach ($problems as $problem): ?><li class="is-bad"><?= $e(mb_strtoupper(mb_substr($problem, 0, 1)) . mb_substr($problem, 1)) ?></li><?php endforeach; ?><?php foreach ($warnings as $warning): ?><li><?= $e($warning) ?></li><?php endforeach; ?></ul></section>
</aside>
</div>
