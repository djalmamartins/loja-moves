<?php
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Vouchers;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$number = static fn(int $cents): string => preg_replace('/,00$/', '', number_format($cents / 100, 2, ',', ''));
$on = Vouchers::selling();
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vales-presente</p><h1 class="studio-page-title">Valores e validade</h1><p class="studio-page-description">O que mudar aqui vale para os próximos vales. Os já vendidos não mudam.</p></div><a class="studio-btn" href="<?= url('/painel/loja/vales') ?>">Voltar</a></section>
<form class="loja-cols loja-hints" method="post" action="<?= url('/painel/loja/vales/regras') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
    <div><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Venda</h2><span class="loja-status <?= $on ? 'active' : '' ?>"><?= $on ? 'Ligada' : 'Desligada' ?></span></header><div class="loja-gap">
        <label class="studio-check"><input type="checkbox" name="enabled" value="1" <?= $on ? 'checked' : '' ?>>Vender vale-presente na loja</label>
        <?php if (Layouts::quotes()): ?><p class="loja-help" style="margin:0">O layout da loja trabalha só com orçamento. Com ele, o vale-presente não aparece.</p><?php endif; ?>
        <label class="studio-field studio-label">Valores prontos (R$)<input class="studio-input" name="values" value="<?= $e(implode('; ', array_map($number, $rules->values))) ?>" placeholder="50; 100; 200"><span class="loja-help">Até 8, separados por ponto e vírgula.</span></label>
        <label class="studio-check"><input type="checkbox" name="free" value="1" <?= $rules->free ? 'checked' : '' ?>>O cliente pode escrever outro valor</label>
        <div class="studio-fields-two"><label class="studio-field studio-label">Menor valor (R$)<input class="studio-input" name="min" inputmode="decimal" required value="<?= $number($rules->min) ?>"></label><label class="studio-field studio-label">Maior valor (R$)<input class="studio-input" name="max" inputmode="decimal" required value="<?= $number($rules->max) ?>"></label></div>
        <label class="studio-field studio-label">Validade, em meses<input class="studio-input" name="months" inputmode="numeric" value="<?= $rules->months ?: '' ?>" placeholder="Sem prazo"><span class="loja-help">Vazio: o vale não vence, que é o mais seguro para a loja. Com prazo, de <?= Vouchers::LEAST_MONTHS ?> a <?= Vouchers::MOST_MONTHS ?> meses. Ele aparece antes da compra, no e-mail e no vale.</span></label>
        <div><button class="studio-btn primary">Salvar</button></div></div></section></div>
    <div><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Como funciona</h2></header><ul class="loja-list">
        <li><span><strong>É pagamento, não desconto</strong><small>Não muda metas, brindes, frete grátis nem as regras de quem não participa de promoções.</small></span></li>
        <li><span><strong>O código</strong><small>Nasce quando o pagamento é aprovado. Aqui só aparece o final dele.</small></span></li>
        <li><span><strong>Uso aos poucos</strong><small>Paga produtos e entrega. O que sobra continua no vale.</small></span></li>
        <li><span><strong>Devolução</strong><small>A parte paga com vale volta para o vale, mesmo que ele já tenha vencido.</small></span></li>
        <li><span><strong>Desistência</strong><small>Quem comprou e ainda não usou recebe o dinheiro de volta no prazo de arrependimento.</small></span></li>
        <li><span><strong>Nota fiscal</strong><small>Confirme com o seu contador como emitir na venda do vale e na venda dos produtos.</small></span></li></ul></section></div>
</form>
