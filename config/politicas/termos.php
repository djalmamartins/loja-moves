<?php
/** Modelo dos termos de compra. Recebe $shop, $rules e $e de Policies::html(). */
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\Store;
use Source\Services\Shop\Vouchers;

$addresses = Policies::addresses();
$contact = implode(', ', array_filter([$rules['email'] ? 'e-mail ' . $rules['email'] : '', CONF_SITE_PHONE ? 'telefone ' . CONF_SITE_PHONE : '', CONF_SITE_WHATSAPP ? 'WhatsApp ' . CONF_SITE_WHATSAPP : '']));
?>
<h2>Quem vende</h2>
<p><?= $e($shop['company'] ?: $shop['name']) ?><?= $shop['document'] ? ', ' . $e($shop['document']) : '' ?><?= $shop['address'] ? ', ' . $e($shop['address']) : '' ?>.<?= $contact !== '' ? ' Contato: ' . $e($contact) . '. Respondemos em até 5 dias.' : '' ?></p>
<h2>Produtos e preços</h2>
<p>A página do produto mostra as características, as opções e o preço. O frete e os descontos aparecem antes de você confirmar. O preço e as condições que valem são os mostrados no momento da compra.</p>
<?php if (Layouts::quotes()): ?><h2>Pedido e pagamento</h2>
<p>Você escolhe os produtos e combina o pedido, o pagamento e o prazo com a loja. Peça a confirmação por escrito e guarde a conversa.</p>
<?php else: ?><h2>Pedido e pagamento</h2>
<p>Antes de confirmar, você vê o resumo com itens, entrega e total, e pode corrigir qualquer dado. Depois, recebe um e-mail com o número do pedido e um link para acompanhar tudo. Guarde esse e-mail.</p>
<p>O pedido é confirmado quando o pagamento é aprovado. As peças ficam reservadas até o prazo de pagamento mostrado no pedido. Sem pagamento até lá, o pedido é cancelado sozinho e nada é cobrado.</p>
<h2>Entrega</h2>
<p>O prazo e o valor aparecem no fechamento, conforme o seu CEP, e contam a partir do pagamento aprovado. Se o prazo passar, fale com a gente: você pode exigir a entrega, aceitar outro produto ou cancelar e receber o dinheiro de volta.</p>
<p>Confira o endereço com atenção. Se a embalagem chegar aberta ou danificada, você pode recusar e avisar a loja.</p>
<?php endif; ?><?php if (Store::enabled('cashback.enabled')): ?><h2>Cashback</h2>
<p>O cashback é um saldo para a próxima compra, com a validade mostrada na sua conta. Não pode ser trocado por dinheiro.</p>
<?php endif; ?><?php if (Referrals::active()): $refer = Referrals::rules(); ?><h2>Indique e ganhe</h2>
<p>Quem compra pela primeira vez pelo link de um cliente ganha <?= Referrals::label($refer->friend_type, $refer->friend) ?> de desconto<?= $refer->minimum ? ', em compras a partir de ' . Money::format($refer->minimum) : '' ?>. Quem indicou ganha <?= Referrals::label($refer->reward_type, $refer->reward) ?><?= $refer->reward_type === 'percent' ? ' do que a pessoa pagar pelos produtos da promoção' : '' ?> de crédito, liberado depois que passa o prazo de desistência da compra. Cada pessoa pode ser indicada uma vez, e ninguém pode indicar a si mesmo. Compra cancelada ou devolvida não gera crédito. O crédito vale por <?= $refer->days ?> dias e não pode ser trocado por dinheiro. A loja pode recusar indicações feitas só para burlar estas regras.</p>
<?php endif; ?><?php if (Vouchers::selling()): ?><h2>Vale-presente</h2>
<p>O vale-presente é um valor pago agora para alguém gastar depois neste site. O código chega por e-mail quando o pagamento é aprovado. <?= $e(Vouchers::term(Vouchers::rules()->months)) ?><?= Vouchers::rules()->months ? ' O prazo aparece antes da compra e no próprio vale.' : '' ?></p>
<p>Ele paga produtos e entrega, pode ser usado aos poucos e o que sobrar continua no vale. Não vira dinheiro. Se a compra paga com ele for devolvida, o valor volta para o vale. Quem comprou pode desistir em até <?= Policies::returns()['regret'] ?> dias, se o vale ainda não foi usado, e recebe tudo de volta.</p>
<p>Quem tem o código pode gastar o vale: guarde como dinheiro. Se ele se perdeu ou foi para o e-mail errado, fale com a loja.</p>
<?php endif; ?><h2>Cupons e promoções</h2>
<p>Cada promoção vale pelo prazo e nas condições anunciados. Cupons não viram dinheiro e podem ter limite de uso.</p>
<?php if (isset($addresses['trocas'])): ?><h2>Desistência, troca e defeito</h2>
<p>Você pode desistir em até 7 dias corridos depois de receber. As regras completas e o passo a passo estão em <a href="<?= $e($addresses['trocas']) ?>">trocas e devoluções</a>.</p>
<?php endif; ?><?php if (isset($addresses['privacidade'])): ?><h2>Seus dados</h2>
<p>Como usamos e protegemos seus dados está na <a href="<?= $e($addresses['privacidade']) ?>">política de privacidade</a>.</p>
<?php endif; ?><h2>Lei e conflitos</h2>
<p>Valem as leis brasileiras, principalmente o Código de Defesa do Consumidor. Nada nesta página diminui um direito seu. Se houver um problema, fale primeiro com a loja. Você também pode procurar o Procon, o <a href="https://www.consumidor.gov.br" rel="noopener" target="_blank">consumidor.gov.br</a> ou a Justiça da sua cidade.</p>
