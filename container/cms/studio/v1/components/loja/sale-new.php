<?php
use Source\Services\Shop\Promotions;
use Source\Services\Shop\SaleLinks;

$this->layout('layouts/studio');
$e = static fn(mixed $v): string => htmlspecialchars((string)$v);
$page = url('/painel/loja/venda');
$input = static fn(string $name, string $label, string $value = '', string $extra = ''): string => "<label class=\"studio-field studio-label sale-{$name}\">{$label}<input class=\"studio-input\" name=\"{$name}\" value=\"{$e($value)}\" {$extra}></label>";
$origin = $copy->origin ?? 'whatsapp';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vender pela conversa</p><h1 class="studio-page-title">Novo pedido</h1><p class="studio-page-description">Escolha os produtos, confira o total e gere o link para o cliente pagar.</p></div><a class="studio-btn" href="<?= url('/painel/loja/vendas') ?>">Voltar</a></section>
<form class="loja-cols sale-form" method="post" action="<?= $page ?>" data-sale data-preview="<?= $page ?>/conta.json" data-products="<?= $page ?>/produtos.json" data-customers="<?= $page ?>/clientes.json" data-cep="<?= url('/cep') ?>" data-start="<?= $e(json_encode($start, JSON_UNESCAPED_UNICODE)) ?>" autocomplete="off"><?= csrf_input() ?><input type="hidden" name="form_key" value="<?= $key ?>"><input type="hidden" name="account" value="<?= (int)($copy->user_id ?? 0) ?>">
    <div class="sale-main">
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Produtos</h2></header>
            <div class="sale-search"><label class="studio-field studio-label">Buscar produto ou conjunto<input class="studio-input" type="search" data-find-product placeholder="Nome, SKU ou código de barras"></label><ul data-product-list hidden></ul></div>
            <div class="sale-set" data-set hidden></div>
            <ul class="sale-items" data-items></ul><div class="studio-empty" data-no-items>Busque um produto para começar.</div>
        </section>
        <section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title">Cliente</h2><p class="loja-help" data-for="link">O que você não preencher, o cliente completa no link.</p><p class="loja-help" data-for="paid">Para venda de balcão, pode deixar em branco.</p></div></header><div class="loja-gap">
            <?php if ($finds): ?><div class="sale-search"><label class="studio-field studio-label">Buscar cliente que já comprou<input class="studio-input" type="search" data-find-customer placeholder="Nome, e-mail, telefone ou CPF"></label><ul data-customer-list hidden></ul></div><?php endif; ?>
            <p class="sale-account" data-account <?= empty($copy->user_id) ? 'hidden' : '' ?>><span>O pedido entra na conta deste cliente na loja.</span><button class="studio-btn sm" type="button" data-forget>Trocar cliente</button></p>
            <div class="studio-fields-two"><?= $input('name', 'Nome e sobrenome', $known['name'], 'maxlength="200"') ?><?= $input('phone', 'Celular com DDD', $known['phone'], 'inputmode="tel" maxlength="20"') ?><?= $input('email', 'E-mail', $known['email'], 'inputmode="email" maxlength="190"') ?><?= $input('document', 'CPF ou CNPJ', $known['document'], 'autocapitalize="characters" autocomplete="off" spellcheck="false" maxlength="20"') ?></div>
            <label class="studio-field studio-label sale-origin">De onde veio a venda<select class="studio-select" name="origin"><?php foreach (SaleLinks::ORIGINS as $value => $label): ?><option value="<?= $value ?>" <?= $origin === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        </div></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Entrega</h2></header><div class="loja-gap">
            <div class="sale-choices" role="radiogroup" aria-label="Entrega">
                <label class="studio-check" data-for="link"><input type="radio" name="delivery" value="choose" checked><span>O cliente escolhe no link<small>Ele informa o CEP e vê os prazos e preços da loja.</small></span></label>
                <label class="studio-check" data-for="paid"><input type="radio" name="delivery" value="handed"><span>O cliente já levou<small>O pedido fica como entregue.</small></span></label>
                <label class="studio-check"><input type="radio" name="delivery" value="pickup"><span><?= $e($pickup) ?><small>Sem frete.</small></span></label>
                <label class="studio-check"><input type="radio" name="delivery" value="quoted"><span>Calcular agora pelo CEP<small>Usa as entregas ligadas na loja.</small></span></label>
                <?php if ($free): ?><label class="studio-check"><input type="radio" name="delivery" value="agreed"><span>Valor combinado<small>Motoboy, ônibus ou entrega sua.</small></span></label><?php endif; ?>
            </div>
            <?php if ($free): ?><div class="studio-fields-three" data-when="agreed"><?= $input('agreed_label', 'Nome da entrega', 'Entrega combinada', 'maxlength="120"') ?><?= $input('agreed_price', 'Valor (R$)', '', 'inputmode="decimal" placeholder="0 para grátis"') ?><?= $input('agreed_days', 'Prazo (dias úteis)', '1', 'type="number" min="1" max="90"') ?></div><?php endif; ?>
            <div class="sale-address" data-address><?= $input('zipcode', 'CEP', $known['zipcode'], 'inputmode="numeric" maxlength="9"') ?><?= $input('street', 'Rua', $known['street'], 'maxlength="120"') ?><?= $input('number', 'Número', $known['number'], 'maxlength="30"') ?><?= $input('complement', 'Complemento', $known['complement'], 'maxlength="120"') ?><?= $input('district', 'Bairro', $known['district'], 'maxlength="120"') ?><?= $input('city', 'Cidade', $known['city'], 'maxlength="120"') ?></div>
            <div class="sale-choices" data-quotes data-when="quoted" role="radiogroup" aria-label="Opções de frete"></div>
        </div></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Observações</h2></header><div class="studio-fields-two">
            <label class="studio-field studio-label">Recado para o cliente<textarea class="studio-input" name="message" rows="3" maxlength="500"><?= $e($copy->message ?? '') ?></textarea></label>
            <label class="studio-field studio-label">Anotação que só a equipe vê<textarea class="studio-input" name="internal" rows="3" maxlength="500"><?= $e($copy->note ?? '') ?></textarea></label>
        </div></section>
    </div>
    <aside class="sale-side"><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Pagamento</h2></header><div class="loja-gap">
        <div class="sale-mode" role="radiogroup" aria-label="Como o cliente paga"><label><input type="radio" name="mode" value="link" checked><span>Mandar link</span></label><label><input type="radio" name="mode" value="paid"><span>Já recebi</span></label></div>
        <div class="loja-gap" data-for="link">
            <label class="studio-field studio-label">O link vale por<select class="studio-select" name="hours"><?php foreach (SaleLinks::HOURS as $hours => $label): ?><option value="<?= $hours ?>" <?= $hours === 24 ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
            <label class="studio-check"><input type="checkbox" name="hold" value="1" checked><span>Reservar as peças até lá<small>Elas saem da venda na loja. Se o link vencer ou for cancelado, voltam sozinhas.</small></span></label>
        </div>
        <label class="studio-field studio-label" data-for="paid">Como você recebeu<select class="studio-select" name="received"><?php foreach (SaleLinks::METHODS as $value => $label): ?><option value="<?= $value ?>"><?= $label ?></option><?php endforeach; ?></select></label>
        <div class="sale-discount"><label class="studio-field studio-label">Desconto<input class="studio-input" name="discount" inputmode="decimal" placeholder="0"></label><label class="studio-field studio-label"><span class="visually-hidden">Tipo do desconto</span><select class="studio-select" name="discount_kind" aria-label="Tipo do desconto"><option value="percent">%</option><option value="fixed">R$</option></select></label></div>
        <?php if (!$free): ?><p class="loja-help">Seu limite é de <?= Promotions::percentLabel($limit) ?>. Ele conta depois das promoções da loja.</p><?php endif; ?>
        <dl class="loja-totals" data-sum><dt>Subtotal</dt><dd>R$ 0,00</dd><dt class="total">Total</dt><dd class="total">R$ 0,00</dd></dl>
        <p class="loja-note" data-problem role="status" hidden></p>
        <button class="studio-btn primary" data-go>Gerar link</button>
    </div></section></aside>
</form>
<?php $this->start('scripts') ?><?php include __DIR__ . '/partials/sale-assets.php' ?><?php $this->stop() ?>
