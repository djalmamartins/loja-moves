<?php
/** O presente aberto. Quem tem este endereço tem o código, então a página não fica em cache nem em buscador. */
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Vouchers;

$this->layout('layouts/loja');
$e = static fn($v): string => htmlspecialchars((string)$v);
$code = Vouchers::code($voucher);
$total = Money::cents($voucher->amount);
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/vale.css') ?>">
<div class="wrap page gift-open"><h1><?= $e(explode(' ', $voucher->to_name)[0]) ?>, você ganhou um presente</h1>
<?php $this->insert('components/partials/voucher-card', ['amount' => Money::format($total), 'to' => $voucher->to_name, 'from' => $voucher->from_name, 'message' => $voucher->message, 'code' => $code, 'note' => Vouchers::until($voucher->expires_at)]) ?>
<?php if ($mine !== null): ?><p class="notice"><?= $e($mine) ?></p>
<?php else: ?><?php if ($left < $total): ?><p class="notice">Ainda restam <strong><?= Money::format($left) ?></strong> neste vale.</p><?php endif; ?>
<div class="gift-open__actions"><form action="<?= url('/carrinho/vale') ?>" method="post" data-ajax><?= csrf_input() ?><input type="hidden" name="from" value="gift"><input type="hidden" name="voucher" value="<?= $e($code) ?>"><button class="button">Usar agora</button></form>
    <input class="visually-hidden" readonly value="<?= $e($code) ?>" data-copy-source tabindex="-1" aria-hidden="true"><button class="button button--line" type="button" data-copy>Copiar código</button><button class="button button--line" type="button" onclick="print()">Imprimir</button></div>
<ol class="gift-open__how"><li>Escolha o que quiser na loja.</li><li>No carrinho, digite o código no campo do vale-presente.</li><li>O que sobrar continua no vale, para outra compra.</li></ol>
<p class="hint">Quem tem este código pode gastar o vale. Guarde como dinheiro.</p><?php endif; ?></div>
