<?php
/** Indique e ganhe: o link de quem indica, as regras e o andamento. */
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\ReturnRules;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$gift = Referrals::label($rules->friend_type, $rules->friend);
$reward = Referrals::label($rules->reward_type, $rules->reward);
$text = 'Oi! Compre na ' . CONF_SITE_NAME . " pelo meu link e ganhe {$gift} de desconto na primeira compra: {$link}";
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/indique.css') ?>">
<div class="wrap page"><h1>Indique e ganhe</h1>
<ul class="refer__sides"><li><span>Seu amigo ganha</span><strong><?= $gift ?></strong><small>de desconto na primeira compra<?= $rules->minimum ? ', a partir de ' . Money::format($rules->minimum) : '' ?></small></li><li><span>Você ganha</span><strong><?= $reward ?></strong><small><?= $rules->reward_type === 'percent' ? 'do que ele pagar, em crédito para comprar aqui' : 'de crédito para comprar aqui' ?></small></li></ul>
<div class="split"><div class="steps">
    <section><?php if ($link): ?><h2>Seu link</h2><div class="refer__link"><input readonly value="<?= $e($link) ?>" aria-label="Seu link de indicação" data-copy-source><button class="button" type="button" data-copy="Link copiado">Copiar link</button><a class="button button--line" href="https://wa.me/?text=<?= rawurlencode($text) ?>" target="_blank" rel="noopener">Mandar no WhatsApp</a></div><p class="hint">Nada é enviado sem você. Quem abrir o link vê o seu primeiro nome.</p>
        <?php elseif (!$customer): ?><h2>Pegue o seu link</h2><p>O link fica na sua conta da loja.</p><p><a class="button" href="<?= url('/conta/entrar?ir=indique') ?>">Entrar ou criar conta</a></p>
        <?php elseif ($wholesale): ?><h2>Só para o varejo</h2><p>O indique e ganhe não vale para contas de atacado.</p>
        <?php else: ?><h2>Falta a sua primeira compra</h2><p>Seu link aparece aqui depois que você faz uma compra com a conta aberta e o pagamento é confirmado.</p><p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></p><?php endif; ?></section>
    <?php if ($referrals): ?><section><h2>Suas indicações</h2><ul class="mini"><?php foreach ($referrals as $referral): ?><li><span>Compra de <?= date_fmt($referral->created_at, 'd/m/Y') ?><small><?= Referrals::state($referral) ?></small></span><span><?= $referral->status === 'cancelled' ? 'Sem crédito' : Money::format(Money::cents($referral->reward)) ?></span></li><?php endforeach; ?></ul><p class="hint">O crédito liberado aparece em <a href="<?= url('/conta') ?>">Minha conta</a> e é usado no carrinho.</p></section><?php endif; ?>
</div>
<aside class="summary refer__rules"><h2>Como funciona</h2><ol><li>Você manda o seu link para quem ainda não comprou na loja.</li><li>A pessoa abre o link, e o desconto entra no carrinho dela.</li><li>Seu crédito sai depois que a compra é paga, entregue e passa o prazo de <?= ReturnRules::regretDays() ?> dias para desistir.</li></ol><p class="hint">Cada pessoa pode ser indicada uma vez. Compra cancelada ou devolvida não gera crédito. O crédito vale por <?= $rules->days ?> dias e não vira dinheiro. Alguns produtos podem ficar fora da promoção.</p></aside>
</div></div>
