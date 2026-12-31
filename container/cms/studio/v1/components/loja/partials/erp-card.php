<?php
/** Chamada para o ERP, em Integrações. */
use Source\Services\Shop\Erp\Sync;
use Source\Services\Shop\Store;

$connected = Sync::client()->connected();
?>
<section class="studio-panel" id="erp"><header class="studio-panel-header"><h2 class="studio-panel-title">Bling</h2><?php if ($connected): ?><span class="loja-status <?= Store::enabled('erp.enabled') ? 'active' : 'pending' ?>"><?= Store::enabled('erp.enabled') ? 'Conectado' : 'Conectado, sincronização desligada' ?></span><?php endif; ?></header><div class="loja-gap">
    <p class="loja-help" style="margin:0">Sistema de gestão que emite a nota fiscal do pedido e mantém o estoque igual ao da loja. É opcional: a conta é contratada por você, direto no Bling.</p>
    <div class="loja-actions"><a class="studio-btn <?= $connected ? '' : 'primary' ?>" href="<?= url('/painel/loja/integracoes/bling') ?>"><?= $connected ? 'Abrir' : 'Conectar o Bling' ?></a></div>
</div></section>
