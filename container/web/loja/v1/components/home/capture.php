<?php
/** Cadastro de contatos: com a roleta escolhida no editor ou só com o e-mail. */
use Source\Services\Shop\Contacts;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Site;
use Source\Services\Shop\WheelSpin;

$spin = $s['wheel'] ? WheelSpin::mine((int)$s['wheel']->id) : null;
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/roleta.css') ?>"><script type="module" src="<?= Layouts::asset('js/roleta.js') ?>"></script>
<section class="capture" data-capture><div class="wrap<?= !$s['wheel'] && $s['image'] === '' ? ' capture__only' : '' ?>">
    <?php if ($s['wheel'] && !$spin): ?><?php if ($s['image'] !== ''): ?><img class="capture__top" src="<?= $e(Site::picture($s['image'], 1200, 400)) ?>" alt="" width="1200" height="400"><?php endif; ?><?php $this->insert('components/wheel/box', ['wheel' => $s['wheel'], 'odds' => $s['odds']]) ?>
    <?php elseif ($spin): ?><div class="capture__text"><h2>Você já participou</h2><p><?= $spin->coupon_code ? 'Seu prêmio foi ' . $e($spin->label) . '. O cupom é ' . $e($spin->coupon_code) . ' e vale na compra feita com o mesmo e-mail.' : 'Obrigado por participar!' ?></p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></div>
    <?php else: ?><?php if ($s['image'] !== ''): ?><img src="<?= $e(Site::picture($s['image'], 900, 900)) ?>" alt="" width="900" height="900"><?php endif; ?>
    <div class="capture__text"><div data-capture-ask><h2><?= $lines($s['title']) ?></h2><?php if ($s['text'] !== ''): ?><p><?= $e($s['text']) ?></p><?php endif; ?>
        <form method="post" action="<?= url('/contato') ?>" data-capture-form novalidate><?= csrf_input() ?><input type="hidden" name="page" value="<?= (int)($s['landing'] ?? 0) ?>">
            <?php if ($s['ask_name']): ?><label class="field">Seu nome<input name="name" maxlength="80" autocomplete="name"></label><?php endif; ?><label class="field">Seu e-mail<input type="email" name="email" maxlength="190" autocomplete="email" inputmode="email" required></label>
            <label class="wheel__consent"><input type="checkbox" name="marketing" value="1"><span><?= $e(Contacts::notice()) ?></span></label>
            <button class="button button--big"><?= $e($s['button'] !== '' ? $s['button'] : 'Quero participar') ?></button><p class="field-error" data-wheel-error role="alert"></p></form>
        <p class="wheel__small"><a href="<?= url('/p/privacidade') ?>" target="_blank">Como cuidamos dos seus dados</a></p></div>
        <div data-capture-done tabindex="-1" hidden><h2>Cadastro feito</h2><p><?= $e($s['done'] !== '' ? $s['done'] : 'Obrigado! As novidades chegam no seu e-mail.') ?></p><a class="button" href="<?= url('/loja') ?>">Ver produtos</a></div></div><?php endif; ?>
</div></section>
