<?php
/** Modelo da política de privacidade. Recebe $shop, $rules e $e de Policies::html(). Dado que a loja não preencheu não aparece: o painel avisa o que falta. */
use Source\Services\Shop\Ai\Attendant;
use Source\Services\Shop\CartReminders;
use Source\Services\Shop\Consents;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\SizeGuide;
use Source\Services\Shop\Vouchers;
use Source\Services\Shop\Store;
use Source\Services\Shop\WhatsApp\Contacts as WhatsAppContacts;
use Source\Services\Shop\Wholesale;

$services = array_unique(array_map(static fn(string $key): string => Consents::SERVICES[$key][0], Consents::services()));
$partners = Policies::partners();
$ai = Policies::ai();
$addresses = Policies::addresses();
$whatsapp = WhatsAppContacts::questions();
$who = $e($shop['company'] ?: $shop['name']);
?>
<p>Esta página explica, sem rodeios, quais dados a loja usa, para quê, com quem divide e como você decide sobre eles. Segue a Lei Geral de Proteção de Dados (LGPD, Lei 13.709/2018).</p>
<h2>Quem cuida dos seus dados</h2>
<p><?= $who ?><?= $shop['document'] ? ', ' . $e($shop['document']) : '' ?><?= $shop['address'] ? ', ' . $e($shop['address']) : '' ?>. É a loja que decide como seus dados são usados.<?php if ($rules['email']): ?> Para falar sobre privacidade: <a href="mailto:<?= $e($rules['email']) ?>"><?= $e($rules['email']) ?></a><?= $rules['officer'] ? ', com ' . $e($rules['officer']) . ', responsável pelos dados pessoais na loja' : '' ?>.<?php endif; ?></p>
<h2>Quais dados usamos e para quê</h2>
<ul>
<li><strong>Para vender e entregar:</strong> nome, e-mail, CPF ou CNPJ, celular, endereço e itens do pedido. Sem eles não dá para cobrar, entregar nem avisar sobre a compra. Base na lei: cumprir o contrato de compra.</li>
<li><strong>Para emitir nota e guardar registros:</strong> dados do pedido e do pagamento. Base na lei: obrigação legal.</li>
<li><strong>Para sua conta:</strong> nome, e-mail, documento, celular e senha. A senha é guardada em código e ninguém da loja consegue ler. Base na lei: cumprir o contrato.</li>
<li><strong>Para responder você:</strong> o que você escreve em solicitações, avaliações e avisos de chegada de produto. Base na lei: atender um pedido seu.</li>
<?php if (Policies::returnsOnline()): ?><li><strong>Para trocar ou devolver:</strong> o recado, as fotos e a chave Pix que você mandar no pedido de troca. Guardamos a foto sem o lugar onde ela foi tirada e apagamos a chave Pix quando a devolução termina. Base na lei: cumprir o contrato e a lei do consumidor.</li>
<?php endif; ?><li><strong>Para enviar ofertas:</strong> nome e e-mail de quem se cadastrou para receber. Todo e-mail de oferta tem um link para sair da lista. Base na lei: sua autorização.</li>
<?php if ($ai): ?><li><strong>Para responder pelo atendente virtual:</strong> o atendente do site usa inteligência artificial e pode errar. Usamos o que você escreve na conversa e, se pedir uma pessoa, o nome e o contato que deixar, que não vão para a IA. CPF, telefone, endereço, cartão, senha e e-mail digitados na conversa são apagados antes de guardar e de enviar, nos formatos mais comuns. Mesmo assim, não escreva esses dados. Base na lei: atender um pedido seu.</li>
<?php endif; ?><?php if (CartReminders::enabled()): ?><li><strong>Para lembrar do carrinho:</strong> se você deixar o e-mail no fechamento e não terminar a compra, podemos mandar um lembrete, com link para não receber mais. Base na lei: interesse legítimo da loja.</li>
<?php endif; ?><?php if ($whatsapp): ?><li><strong>Para avisar pelo WhatsApp:</strong> <?= $e(implode(' e ', array_filter([isset($whatsapp['orders']) ? 'o andamento do pedido' : '', isset($whatsapp['marketing']) ? 'o lembrete do carrinho' : '']))) ?>, só se você marcar que quer no fechamento. Para parar, responda SAIR. Base na lei: sua autorização.</li>
<?php endif; ?><?php if (Store::enabled('reviews.ask.enabled')): ?><li><strong>Para pedir sua opinião:</strong> depois da entrega, podemos mandar um e-mail pedindo uma avaliação, com link para não receber mais. Base na lei: interesse legítimo da loja.</li>
<?php endif; ?><?php if (Vouchers::selling()): ?><li><strong>Para o vale-presente:</strong> quem compra informa o nome, o e-mail e um recado para quem vai ganhar. Usamos isso só para entregar e mostrar o vale, e não para propaganda. Base na lei: cumprir o contrato.</li>
<?php endif; ?><?php if (Referrals::active()): ?><li><strong>Para o indique e ganhe:</strong> quem cria um link de indicação mostra o primeiro nome a quem abrir o link. Comparamos e-mail, documento e celular de quem compra com os de quem indicou, para dar o desconto uma vez só por pessoa. Quem indicou vê a situação da compra, sem saber quem comprou nem o quê. Base na lei: cumprir as regras da promoção de que você participa.</li>
<?php endif; ?><?php if (Wholesale::mode() !== 'off'): ?><li><strong>Para vender no atacado:</strong> nome, CNPJ e inscrição estadual da empresa de quem pede cadastro de revendedor. Base na lei: preparar o contrato.</li>
<?php endif; ?><?php if (SizeGuide::on()): ?><li><strong>Para sugerir seu tamanho:</strong> as medidas que você digita na página do produto são comparadas com a tabela no seu próprio aparelho. A loja não recebe essas medidas, e elas só ficam guardadas nele se você marcar essa opção.</li>
<?php endif; ?><li><strong>Para segurança:</strong> endereço de IP e dados técnicos do acesso, para impedir fraude, excesso de tentativas e participação repetida em promoções, e para corrigir erros da loja. Base na lei: interesse legítimo da loja.</li>
<?php if ($services): ?><li><strong>Para medir visitas e anúncios:</strong> só se você aceitar no aviso de cookies. Base na lei: sua autorização.</li>
<?php endif; ?></ul>
<p>Não pedimos dados sensíveis, como religião ou saúde, e não vendemos seus dados. O número do cartão é digitado no ambiente do meio de pagamento e não fica na loja.</p>
<h2>Com quem dividimos</h2>
<p>Só com quem precisa para a compra acontecer, e só o necessário:</p>
<ul>
<?php foreach ($partners as $name => $does): ?><li><strong><?= $e($name) ?>:</strong> <?= $e($does) ?>.</li>
<?php endforeach; ?><li><strong>Transportadora ou Correios:</strong> recebe nome, endereço e contato para entregar.</li>
<li><strong>Empresas de tecnologia:</strong> as que hospedam a loja, enviam os e-mails e dão suporte, seguindo as instruções da loja.</li>
<?php if ($services): ?><li><strong>Medição e anúncios:</strong> <?= $e(implode(', ', $services)) ?>, só se você aceitar.</li>
<?php endif; ?><li><strong>Autoridades:</strong> quando a lei ou uma ordem judicial obriga.</li>
</ul>
<?php if ($services || $ai || isset($partners['WhatsApp (Meta)'])): ?><p>Algumas dessas empresas guardam dados fora do Brasil. Nesse caso, valem as regras da LGPD para envio de dados a outros países.</p>
<?php endif; ?><h2>Por quanto tempo guardamos</h2>
<ul>
<li><strong>Pedidos, notas e solicitações:</strong> pelo menos cinco anos, por causa das regras fiscais e do prazo de defesa do consumidor.</li>
<li><strong>Conta:</strong> enquanto ela existir. Você pode pedir para apagar.</li>
<li><strong>Carrinho não terminado:</strong> até 40 dias sem uso.</li>
<?php if ($ai): ?><li><strong>Conversas com o atendente virtual:</strong> <?= Attendant::DAYS ?> dias na loja, contados da última mensagem.</li>
<?php endif; ?><li><strong>Cadastro de ofertas:</strong> até você sair da lista ou pedir para apagar.</li>
<?php if ($whatsapp): ?><li><strong>Avisos pelo WhatsApp:</strong> as mensagens, por seis meses. O registro da sua autorização, até você pedir para apagar.</li>
<?php endif; ?><li><strong>Registros técnicos de erro, com IP:</strong> até 180 dias.</li>
<?php if ($services): ?><li><strong>Sua escolha de cookies:</strong> dois anos, sem seu nome, como prova do que você escolheu.</li>
<?php endif; ?></ul>
<h2>Seus direitos</h2>
<p>Você pode pedir para saber se temos dados seus, ver, corrigir, apagar, receber uma cópia, parar um uso, saber com quem dividimos e retirar uma autorização. É de graça. Alguns registros precisam ser mantidos mesmo depois do pedido, como os da nota fiscal, e nesse caso explicamos o motivo.</p>
<p><a href="<?= url('/meus-dados') ?>">Faça seu pedido aqui</a><?= $rules['email'] ? ' ou escreva para ' . $e($rules['email']) : '' ?>. Respondemos em até 15 dias e podemos pedir uma confirmação de que é você mesmo. Se não ficar satisfeito, você pode reclamar na Agência Nacional de Proteção de Dados (<a href="https://www.gov.br/anpd" rel="noopener" target="_blank">ANPD</a>) e no Procon.</p>
<h2>Segurança</h2>
<p>A loja usa conexão protegida, guarda senhas em código e limita quem da equipe vê cada informação. Se acontecer um problema de segurança que possa trazer risco a você, avisamos você e a ANPD.</p>
<h2>Crianças e adolescentes</h2>
<p>A loja não é feita para menores de idade comprarem sozinhos. Se um menor mandou dados sem a autorização de um responsável, fale com a gente e apagamos.</p>
<?php if (isset($addresses['cookies'])): ?><h2>Cookies</h2>
<p>A lista completa e o jeito de mudar sua escolha estão na <a href="<?= $e($addresses['cookies']) ?>">política de cookies</a>.</p>
<?php endif; ?><h2>Mudanças nesta página</h2>
<p>Quando algo mudar, atualizamos este texto e a data. Mudança que dependa da sua autorização só vale depois que você aceitar.</p>
