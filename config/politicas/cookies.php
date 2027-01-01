<?php
/** Modelo da política de cookies. A lista sai do que a loja usa de verdade. Recebe $shop, $rules e $e de Policies::html(). */
use Source\Services\Shop\Consents;
use Source\Services\Shop\Db;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\SizeGuide;

$services = Consents::services();
$purposes = Consents::purposes();
$addresses = Policies::addresses();
$wheel = (bool)Db::value('SELECT 1 FROM shop_wheels WHERE active=1 LIMIT 1');
$kept = array_keys(array_filter(['seus favoritos' => true, 'sua escolha de cookies' => $services, 'suas medidas (se você marcar essa opção)' => SizeGuide::on(), 'quando a roleta apareceu' => $wheel]));
?>
<p>Cookies são pequenos arquivos que o site guarda no seu navegador. Aqui está o que a loja guarda, para quê e por quanto tempo.</p>
<?php if ($services): ?><p>Você pode aceitar tudo, recusar tudo ou escolher por finalidade. A loja funciona igual nos três casos, e nenhum cookie que depende da sua autorização é usado antes da sua escolha.</p>
<p><button class="button" type="button" data-consent-open>Escolher cookies</button></p>
<?php else: ?><p>Hoje a loja usa só o necessário para funcionar. Não usamos cookies de anúncios nem de outras empresas, e por isso não há aviso para aceitar.</p>
<?php endif; ?><h2>Necessários</h2>
<p>Fazem a loja funcionar e por isso não podem ser desligados aqui.</p>
<ul>
<li><strong>Sessão:</strong> mantém sua conta aberta e protege os formulários. Dura até você fechar o navegador.</li>
<li><strong>cart:</strong> lembra o que está no carrinho. Dura 30 dias.</li>
<?php if (Referrals::active()): ?><li><strong>indicacao:</strong> só para quem abre o link de um amigo. Lembra quem indicou, para dar o desconto. Dura 30 dias.</li>
<?php endif; ?><li><strong>access:</strong> conta quantas pessoas visitaram a loja no dia. Guarda só o número 1, igual para todos, e não identifica você. Dura 1 dia.</li>
<?php if ($wheel): ?><li><strong>roleta:</strong> evita mostrar a roleta de novo para quem já participou. Dura até 1 ano.</li>
<?php endif; ?><li><strong>Memória do navegador:</strong> guarda <?= count($kept) > 1 ? implode(', ', array_slice($kept, 0, -1)) . ' e ' . end($kept) : $kept[0] ?> no seu próprio aparelho, até você limpar.</li>
</ul>
<?php foreach ($purposes as $purpose => $_): ?><h2><?= Consents::PURPOSES[$purpose][0] ?></h2>
<p><?= Consents::PURPOSES[$purpose][1] ?> Só funciona se você aceitar.</p>
<ul>
<?php foreach ($services as $key): [$name, $uses, $cookies, $policy] = Consents::SERVICES[$key]; if (!in_array($purpose, $uses, true)) continue; ?><li><strong><?= $e($name) ?>:</strong> <?= $e($cookies) ?>. <a href="<?= $e($policy) ?>" rel="noopener" target="_blank">Política da empresa</a></li>
<?php endforeach; ?></ul>
<?php endforeach; ?><?php if ($services): ?><p>Os prazos dos cookies dessas empresas são definidos por elas e podem mudar.</p>
<h2>Como mudar de ideia</h2>
<p>Use o botão desta página ou o “Escolher cookies” no pé da loja, quando quiser. Ao recusar, a loja apaga os cookies de medição e de anúncios que ela consegue apagar. Você também pode limpar tudo nas configurações do navegador.</p>
<p>Sua escolha vale por <?= Consents::MONTHS ?> meses, ou até a loja passar a usar outro serviço. Guardamos o registro dela com um código sorteado, sem seu nome e sem seu IP.</p>
<?php endif; ?><h2>Vídeos e links de outros sites</h2>
<p>Vídeos do YouTube e do Vimeo só carregam quando você toca neles. Ao tocar ou abrir um link para outro site, valem as regras desse site.</p>
<p>Dúvidas ou pedidos sobre seus dados: <a href="<?= url('/meus-dados') ?>">fale com a loja por aqui</a><?php if (isset($addresses['privacidade'])): ?>. Veja também a <a href="<?= $e($addresses['privacidade']) ?>">política de privacidade</a><?php endif; ?>.</p>
