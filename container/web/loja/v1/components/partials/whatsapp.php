<?php
/** Aceites do fechamento. Recebe $questions, de WhatsApp\Contacts::questions(), e $cart, se o lembrete já foi aceito neste carrinho. Nada vem marcado. */
if (!$questions) return;
$e = static fn($v): string => htmlspecialchars((string)$v);
?>
<fieldset class="accept"><legend>Avisos no WhatsApp (opcional)</legend><?php if (isset($questions['orders'])): ?><label><input type="checkbox" name="whatsapp_orders" value="1"><span><?= $e($questions['orders']) ?></span></label><?php endif; ?><?php if (isset($questions['marketing'])): ?><label><input type="checkbox" name="whatsapp_cart" value="1" <?= $cart ? 'checked' : '' ?>><span><?= $e($questions['marketing']) ?></span></label><?php endif; ?><p class="hint">Usamos o celular informado acima. Para parar, é só responder SAIR.</p></fieldset>
