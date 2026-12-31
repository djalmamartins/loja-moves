<?php
use Source\Services\Shop\CartReminders;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Money;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Vendas</p><h1 class="studio-page-title">Carrinhos e avisos</h1><p class="studio-page-description">Compras que pararam no meio e clientes esperando um produto voltar.</p></div></section>
<div class="loja-kpis"><div><span>Lembretes enviados em 30 dias</span><strong><?= $reminded ?></strong></div><div><span>Compras pagas vindas do lembrete</span><strong><?= (int)$recovered->orders ?></strong></div><div><span>Valor dessas compras</span><strong><?= Money::format(Money::cents($recovered->total)) ?></strong></div></div>
<div class="loja-cols">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Carrinhos parados há mais de uma hora</h2></header><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Cliente</th><th>Itens</th><th>Valor</th><th>Lembrete</th></tr></thead><tbody>
        <?php if (!$carts): ?><tr><td colspan="4"><div class="studio-empty">Nenhum carrinho parado.</div></td></tr><?php endif; ?>
        <?php foreach ($carts as $cart): ?><tr><td><strong><?= $e($cart->email ?: 'Visitante sem e-mail') ?></strong><small><?= date_fmt($cart->updated_at, 'd/m/Y H:i') ?></small></td><td><?= (int)$cart->quantity ?><small><?= $e(str_limit_words($cart->names, 12)) ?></small></td><td><?= Money::format(Money::cents($cart->total)) ?></td><td><?= $cart->reminded_at ? 'Enviado em ' . date_fmt($cart->reminded_at, 'd/m H:i') : ($cart->email ? 'Não enviado' : '') ?></td></tr><?php endforeach; ?></tbody></table></div></section>
    <div><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Lembrete por e-mail</h2></header><form class="loja-gap" method="post" action="<?= url('/painel/loja/carrinhos') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="settings">
        <label class="studio-check"><input type="checkbox" name="enabled" value="1" <?= CartReminders::enabled() ? 'checked' : '' ?>>Lembrar quem deixou e-mail e não terminou</label>
        <div class="studio-fields-two"><label class="studio-field studio-label">Horas de espera<input class="studio-input" type="number" name="hours" min="1" max="72" value="<?= CartReminders::hours() ?>"></label><label class="studio-field studio-label">Cupom no e-mail (opcional)<input class="studio-input" name="coupon" maxlength="40" value="<?= $e(Store::setting('cart.reminder.coupon')) ?>"></label></div>
        <p class="loja-help">No máximo um por pessoa a cada sete dias. Quem comprou nesse prazo não recebe. O fechamento avisa o cliente, e o e-mail tem um link para parar de receber.</p><div><button class="studio-btn primary">Salvar</button></div></form></section>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Esperando chegar</h2></header><ul class="loja-list"><?php if (!$waiting): ?><li>Ninguém pediu aviso de chegada.</li><?php endif; ?><?php foreach ($waiting as $item): ?><li><span><a href="<?= url("/painel/loja/produto/{$item->id}") ?>"><?= $e($item->name) ?></a><small><?= $e(trim(Catalog::optionsLabel($item->options_json) . ' · ' . $item->sku, ' ·')) ?></small></span><strong><?= (int)$item->people ?></strong></li><?php endforeach; ?></ul><p class="loja-help">O e-mail sai sozinho quando você repõe o estoque.</p></section></div>
</div>
