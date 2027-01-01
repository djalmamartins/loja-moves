<?php
/** Modelo de trocas e devoluções. O que é lei vem escrito como direito; o que é regra da loja sai dos ajustes de troca. Recebe $shop, $rules e $e de Policies::html(). */
use Source\Services\Shop\Db;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Store;
use Source\Services\Shop\Wholesale;

$online = Policies::returnsOnline();
['regret' => $regret, 'defect' => $defect, 'size' => $days, 'freight' => $pays, 'credit' => $credit] = Policies::returns();
$methods = implode(' ', array_keys(Payments::options()));
$contact = $rules['email'] ? 'pelo e-mail <a href="mailto:' . $e($rules['email']) . '">' . $e($rules['email']) . '</a>' : 'pelos canais de atendimento';
$gift = (bool)Db::value('SELECT 1 FROM shop_gifts WHERE active=1 LIMIT 1');
$sets = (bool)Db::value('SELECT 1 FROM shop_bundles WHERE active=1 LIMIT 1');
$freight = ['store' => ' O envio de volta é por conta da loja.', 'customer' => ' O envio de volta é por conta do cliente.'][$pays] ?? ' Quem paga o envio é combinado com você antes, para não haver surpresa.';
?>
<?php if ($online): ?><h2>Como pedir</h2>
<p>Abra o seu pedido, pelo link que está no e-mail da compra, por <a href="<?= url('/rastrear') ?>">acompanhar pedido</a> ou pela sua conta, e use “Trocas e devoluções”. Você recebe a confirmação por e-mail na hora. Também dá para pedir <?= $contact ?>. Respondemos em até 5 dias com as instruções de envio.</p>
<?php else: ?><h2>Como pedir</h2>
<p>Fale com a loja <?= $contact ?>, com a data da compra e o que você precisa. Respondemos em até 5 dias.</p>
<?php endif; ?><h2>Desistiu da compra: <?= $regret ?> dias</h2>
<p>Comprou pela internet, pelo telefone ou pelo WhatsApp? Você pode desistir em até <?= $regret ?> dias corridos depois de receber, sem explicar o motivo. Também pode desistir antes de o pedido chegar. <?= $regret > 7 ? 'A lei garante 7 dias, no artigo 49 do Código de Defesa do Consumidor, e a loja dá mais.' : 'É um direito seu, do artigo 49 do Código de Defesa do Consumidor.' ?></p>
<ul>
<li>O envio de volta é por conta da loja. Espere nossas instruções antes de postar.</li>
<li>Devolvendo a compra toda, você recebe de volta tudo o que pagou, incluindo o frete da entrega.</li>
<li>Devolvendo uma parte, você recebe o que pagou por aquelas peças, com os descontos da compra divididos entre todas.</li>
<li>Você pode abrir e provar, com o mesmo cuidado de uma loja física. Embalagem aberta ou etiqueta retirada não tira o seu direito.</li>
<li>Mande a peça com o que veio junto. Isso ajuda a conferir mais rápido.</li>
<?php if ($gift): ?><li>O brinde volta junto quando o que fica com você não alcança o valor que dava direito a ele.</li>
<?php endif; ?>
</ul>
<?php if ($rules['hygiene']): ?><p><strong>Biquínis, maiôs e moda íntima:</strong> o direito de desistir é o mesmo. Por higiene, pedimos que você prove por cima da roupa íntima e mantenha o protetor da peça.</p>
<?php endif; ?><?php if ($sets): ?><p><strong>Conjuntos e kits:</strong> você pode devolver tudo ou só uma parte. O desconto das peças que ficam com você não é cobrado.</p>
<?php endif; ?><h2>Defeito, peça errada ou faltando</h2>
<p>Você tem <?= $defect ?> dias depois de receber para avisar. Se o defeito só aparecer depois, o prazo conta do dia em que ele aparecer.</p>
<p>O envio é por conta da loja. Se o problema não for resolvido em até 30 dias, você escolhe: outro produto igual, o dinheiro de volta ou um desconto no preço. Se o pedido veio errado ou incompleto, mandamos o certo ou devolvemos o dinheiro, como você preferir.</p>
<h2>Troca de tamanho, cor ou modelo</h2>
<?php if ($days === 0): ?><p>Dentro dos <?= $regret ?> dias, você pode devolver e receber o dinheiro de volta para comprar outro. Depois disso, a loja não faz troca por tamanho, cor ou gosto. Defeito tem regra própria, acima.</p>
<?php elseif ($days === null): ?><p>Dentro dos <?= $regret ?> dias, você pode devolver e receber o dinheiro de volta para comprar outro. Depois disso, a troca por tamanho, cor ou gosto é combinada com a loja, conforme o estoque. Fale com a gente antes de enviar a peça.</p>
<?php else: ?><p>Você tem <?= $days ?> dias corridos depois de receber para trocar por outro tamanho, cor ou modelo. É uma facilidade da loja, além do que a lei garante. A peça precisa estar sem uso, sem lavar e com a etiqueta, e a troca depende do estoque.<?= $freight ?></p>
<p>Se não houver a opção que você quer, combinamos outro produto ou <?= $online ? 'um vale com o valor da peça' : 'o valor de volta' ?>. Essas condições valem para a troca por gosto e não mudam o direito de desistir em <?= $regret ?> dias.</p>
<?php endif; ?><h2>Como o dinheiro volta</h2>
<p>Devolvemos de imediato, pelo mesmo meio do pagamento, o valor que você pagou, já com os descontos da compra:</p>
<ul>
<?php if (str_contains($methods, 'pix') || $methods === ''): ?><li><strong>Pix:</strong> volta para a conta de onde saiu ou para uma conta sua, combinada com a loja.</li>
<?php endif; ?><?php if (preg_match('/card|cart|checkout|mercadopago|asaas/', $methods) || $methods === ''): ?><li><strong>Cartão:</strong> pedimos o estorno na hora. O crédito aparece na fatura seguinte ou na outra, conforme a data de fechamento do seu cartão.</li>
<li><strong>Boleto:</strong> transferimos para uma conta em seu nome.</li>
<?php endif; ?><?php if ($online): ?><li><strong>Vale na loja:</strong> só se você preferir. Vale por <?= $credit ?> dias.</li>
<?php endif; ?><?php if (Store::enabled('cashback.enabled')): ?><li><strong>Cashback:</strong> o saldo usado volta para a sua conta na loja. O que a compra devolvida ia render é cancelado.</li>
<?php endif; ?></ul>
<?php if (Wholesale::mode() !== 'off'): ?><h2>Compras no atacado</h2>
<p>As regras desta página valem para quem compra como consumidor. Na compra para revenda, a devolução é combinada com a loja.</p>
<?php endif; ?><p>Se não chegarmos a um acordo, você pode procurar o Procon da sua cidade ou o <a href="https://www.consumidor.gov.br" rel="noopener" target="_blank">consumidor.gov.br</a>.</p>
