<?php
use Source\Services\Shop\Channel\MercadoLivre;
use Source\Services\Shop\Money;
use Source\Services\Shop\Payment\AsaasGateway;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\Shipping\MelhorEnvio;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url("/painel/loja/{$screen}");
$about = [
    'pagamentos' => ['Pagamentos', 'Pix, Mercado Pago, Asaas, parcelas e desconto. As credenciais ficam cifradas e não voltam para a tela.'],
    'entregas' => ['Entregas', 'Transportadoras, frete grátis, tabela própria e retirada. As credenciais ficam cifradas e não voltam para a tela.'],
][$screen] ?? ['Integrações', 'Bling e conta do Mercado Livre. As credenciais ficam cifradas e não voltam para a tela. Instagram, pixels e Google ficam em Marketing, Redes e anúncios.'];
$chosen = array_filter(explode(',', (string)Store::setting('shipping.melhorenvio.services')));
$services = MelhorEnvio::services();
foreach (array_diff($chosen, array_keys($services)) as $id) $services[(int)$id] = "Serviço {$id}";
$check = static fn(string $name, string $label): string => '<label class="studio-check"><input type="checkbox" name="' . str_replace('.', '_', $name) . '" value="1" ' . (Store::enabled($name) ? 'checked' : '') . '>' . $label . '</label>';
$text = static fn(string $name, string $label, string $hint = ''): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" name="' . str_replace('.', '_', $name) . '" value="' . htmlspecialchars((string)Store::setting($name)) . '" placeholder="' . $hint . '"></label>';
$secret = static fn(string $name, string $label): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" type="password" autocomplete="off" name="' . $name . '" placeholder="' . ($stored[$name] ? 'Salvo. Preencha só para trocar' : 'Ainda não configurado') . '"></label>';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Geral</p><h1 class="studio-page-title"><?= $about[0] ?></h1><p class="studio-page-description"><?= $about[1] ?></p></div></section>
<?php if ($screen === 'pagamentos'): ?><section class="studio-panel" id="pagamento"><header class="studio-panel-header"><h2 class="studio-panel-title">Pagamento</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="pagamento">
    <?= $check('payment.mercadopago.enabled', 'Mercado Pago: Pix com confirmação automática, cartão e boleto') ?>
    <div class="studio-fields-three"><?= $secret('mercadopago_access_token', 'Access token') ?><?= $secret('mercadopago_webhook_secret', 'Assinatura secreta do webhook') ?><?= $text('payment.installments', 'Máximo de parcelas') ?></div>
    <div class="studio-fields-three"><?= $text('payment.installments_free', 'Parcelas sem juros', 'Vazio desliga') ?><?= $text('payment.installment_min', 'Parcela mínima (R$)', '5,00') ?></div>
    <p class="loja-help">O parcelamento sem juros aparece ao lado do preço. O custo dessas parcelas sai do valor que você recebe. No Asaas, só há parcelas sem juros para o cliente.</p>
    <p class="loja-help">No Mercado Pago, em Suas integrações, cadastre o webhook do evento Order com o endereço <code><?= url('/webhooks/mercadopago') ?></code></p>
    <?= $check('payment.asaas.enabled', 'Asaas: Pix com confirmação automática, cartão e boleto') ?>
    <div class="studio-fields-three"><?= $secret('asaas_api_key', 'Chave de API do Asaas') ?></div>
    <p class="loja-help">A conta é aberta por você no Asaas. No site dele, gere a chave em Integrações. Uma chave do ambiente de testes faz a loja cobrar só de mentira. Os avisos de pagamento são ligados ao salvar<?php if (!empty(Secrets::get('asaas')['listening'])): ?>. <strong>Avisos ligados<?= AsaasGateway::sandbox() ? ', no ambiente de testes' : '' ?></strong><?php endif; ?>.</p>
    <?= $check('payment.pix.enabled', 'Pix direto na sua chave, sem intermediário (você confirma o recebimento)') ?>
    <div class="studio-fields-three"><?= $text('payment.pix.key', 'Chave Pix') ?><?= $text('payment.pix.name', 'Nome de quem recebe') ?><?= $text('payment.pix.city', 'Cidade') ?></div>
    <?php if (CONF_APP_ENV !== 'production') echo $check('payment.demo.enabled', 'Pagamento de demonstração (nunca aparece em produção)'); ?>
    <div class="studio-fields-three"><?= $text('payment.pix.discount', 'Desconto no Pix (%)', 'Vazio desliga') ?><?= $text('order.pending_hours', 'Horas para pagar antes de cancelar') ?></div>
    <?= $check('payment.pix.promo_only.enabled', 'Tirar o desconto no Pix das categorias e dos produtos que não participam de promoções') ?>
    <p class="loja-help">O desconto no Pix vale sobre os produtos, depois das promoções e do cupom. O frete não entra. Por ser do meio de pagamento, ele vale também para o que está fora das promoções, a não ser que você marque a opção acima.</p><div><button class="studio-btn primary">Salvar pagamento</button></div></form></section>
<?php elseif ($screen === 'entregas'): ?><section class="studio-panel" id="entrega"><header class="studio-panel-header"><h2 class="studio-panel-title">Entrega</h2></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="entrega">
    <?= $check('shipping.melhorenvio.enabled', 'Melhor Envio: Jadlog, Correios e outras transportadoras') ?>
    <div class="studio-fields-three"><?= $secret('melhorenvio_token', 'Token') ?><?= $text('shipping.origin_zipcode', 'CEP de origem') ?><?= $text('store.document', 'CNPJ ou CPF do remetente') ?></div>
    <fieldset class="loja-carriers"><legend class="studio-label">Transportadoras oferecidas ao cliente</legend><?php foreach ($services as $id => $name): ?><label class="studio-check"><input type="checkbox" name="carriers[]" value="<?= (int)$id ?>" <?= in_array((string)$id, $chosen, true) ? 'checked' : '' ?>><span><?= $e($name) ?><?php if (!MelhorEnvio::sellsLabel((string)$id)): ?><small>Etiqueta só no site do Melhor Envio</small><?php endif; ?></span></label><?php endforeach; ?></fieldset>
    <p class="loja-help">Sem nenhuma marcada, a loja oferece todas. Ao salvar com o token preenchido, a lista é atualizada.</p>
    <?= $check('shipping.melhorenvio.sandbox', 'Usar o ambiente de testes do Melhor Envio') ?>
    <div class="studio-fields-three"><?= $text('store.state_register', 'Inscrição estadual', 'Só para envio com nota fiscal') ?><?= $text('shipping.handling_days', 'Dias para separar o pedido') ?><?= $text('shipping.free_over', 'Frete grátis a partir de (R$)', 'Vazio desliga') ?></div>
    <?= $check('shipping.table.enabled', 'Tabela própria, cadastrada abaixo') ?><?= $check('shipping.pickup.enabled', 'Retirada no local') ?>
    <div class="studio-fields-three"><?= $text('shipping.pickup.label', 'Texto da retirada', 'Retirar na loja') ?></div><div><button class="studio-btn primary">Salvar entrega</button></div></form></section>
<section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Tabela própria de frete</h2></header>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Nome</th><th>Estados</th><th>Preço</th><th>Kg extra</th><th>Prazo</th><th>Peso máximo</th><th></th></tr></thead><tbody><?php if (!$rates): ?><tr><td colspan="7"><div class="studio-empty">Nenhuma faixa cadastrada.</div></td></tr><?php endif; ?><?php foreach ($rates as $rate): ?><tr><td><strong><?= $e($rate->name) ?></strong></td><td><?= $e($rate->states ? str_replace(',', ', ', $rate->states) : 'Todo o Brasil') ?></td><td><?= Money::format(Money::cents($rate->price)) ?></td><td><?= Money::format(Money::cents($rate->price_per_kg)) ?></td><td><?= (int)$rate->days ?> dias úteis</td><td><?= $rate->max_weight_g / 1000 ?> kg</td><td class="studio-table-action"><form method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="tarifa"><input type="hidden" name="remove" value="1"><input type="hidden" name="rate_id" value="<?= $rate->id ?>"><button class="studio-btn sm" data-confirm-submit="Remover esta faixa?">Remover</button></form></td></tr><?php endforeach; ?></tbody></table></div>
    <form class="loja-actions" method="post" action="<?= $post ?>" style="margin-top:14px"><?= csrf_input() ?><input type="hidden" name="action" value="tarifa"><label class="studio-field studio-label">Nome<input class="studio-input" name="name" required></label><label class="studio-field studio-label">Estados<input class="studio-input" name="states" placeholder="MG, SP (vazio: todos)"></label><label class="studio-field studio-label">Preço (R$)<input class="studio-input" name="price" required></label><label class="studio-field studio-label">Por kg extra (R$)<input class="studio-input" name="price_per_kg"></label><label class="studio-field studio-label">Dias úteis<input class="studio-input" type="number" min="1" name="days" value="5"></label><label class="studio-field studio-label">Peso máximo (kg)<input class="studio-input" type="number" min="1" name="max_weight_kg" value="30"></label><button class="studio-btn">Adicionar faixa</button></form></section>
<?php else: ?><?php $this->insert('components/loja/partials/erp-card') ?><section class="studio-panel" id="mercadolivre"><header class="studio-panel-header"><h2 class="studio-panel-title">Mercado Livre</h2><?php if ($mlConnected): ?><span class="loja-status active">Conectado<?= $mlNickname ? ' como ' . $e($mlNickname) : '' ?></span><?php endif; ?></header><form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="mercadolivre">
    <div class="studio-fields-two"><?= $secret('mercadolivre_client_id', 'ID do aplicativo') ?><?= $secret('mercadolivre_client_secret', 'Chave secreta do aplicativo') ?></div>
    <div class="studio-fields-two"><?= $text('channel.mercadolivre.fee_percent', 'Comissão do anúncio (%)', '14') ?><?= $text('channel.mercadolivre.fee_fixed', 'Custo fixo por venda (R$)', '6,00') ?></div>
    <p class="loja-help">A comissão entra na sugestão de preço, para o valor líquido ser o mesmo da loja. No aplicativo do Mercado Livre, use <code><?= $e(MercadoLivre::redirectUri()) ?></code> como endereço de retorno e <code><?= url('/webhooks/mercadolivre') ?></code> para notificações de pedidos.</p>
    <div class="loja-actions"><button class="studio-btn primary">Salvar Mercado Livre</button><?php if ($stored['mercadolivre_client_id'] && $stored['mercadolivre_client_secret']): ?><a class="studio-btn" href="<?= url('/painel/loja/canais/mercadolivre/conectar') ?>"><?= $mlConnected ? 'Reconectar conta' : 'Conectar conta' ?></a><?php endif; ?></div></form></section>
<?php endif; ?>
