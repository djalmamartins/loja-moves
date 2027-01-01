<?php
/** Aviso de cookies. Recusar e aceitar têm o mesmo botão, e nada vem marcado. */
use Source\Services\Shop\Consents;
use Source\Services\Shop\Policies;

$purposes = Consents::purposes($tracking);
$goals = implode(' e ', array_map(static fn(string $purpose): string => ['analytics' => 'medir visitas', 'ads' => 'mostrar anúncios'][$purpose], array_keys($purposes)));
$pages = Policies::addresses();
$more = $pages['cookies'] ?? $pages['privacidade'] ?? '';
?>
<section class="consent" aria-labelledby="aviso-cookies" tabindex="-1" hidden><div class="consent__text"><h2 id="aviso-cookies">Cookies</h2><p>Usamos cookies para <?= $goals ?>, só se você aceitar. A loja funciona igual se você recusar.<?php if ($more !== ''): ?> <a href="<?= $e($more) ?>">Saiba mais</a><?php endif; ?></p></div>
    <form class="consent__options" hidden><label><input type="checkbox" checked disabled><span><strong>Necessários</strong>Carrinho, conta e segurança. Sempre ligados.</span></label><?php foreach ($purposes as $purpose => $names): ?><label><input type="checkbox" name="<?= $purpose ?>"><span><strong><?= Consents::PURPOSES[$purpose][0] ?></strong><?= Consents::PURPOSES[$purpose][1] ?> <?= $e(implode(', ', $names)) ?>.</span></label><?php endforeach; ?><p class="hint" data-consent-proof hidden></p></form>
    <div class="consent__buttons"><button class="button" type="button" data-consent="none">Recusar</button><button class="button" type="button" data-consent="all">Aceitar</button><button class="button button--line" type="button" data-consent="some" aria-expanded="false">Escolher</button></div></section>
<script type="application/json" id="medicao"><?= json_encode($tracking + ['events' => array_values($events), 'consent' => Consents::version($tracking), 'purposes' => array_keys($purposes), 'months' => Consents::MONTHS], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
