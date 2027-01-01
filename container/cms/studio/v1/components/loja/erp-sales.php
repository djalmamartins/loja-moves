<?php
/** Shopee e TikTok Shop pelo Bling do lojista. */
use Source\Services\Shop\Channels;
use Source\Services\Shop\Erp\Sales;
use Source\Services\Shop\Erp\Sync;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$post = url('/painel/loja/canais/bling');
$bling = url('/painel/loja/integracoes/bling');
$stock = $connected && Sync::active() && Sync::fromErp();
$on = Sales::active();
$missing = max(0, $sync['variants'] - $sync['linked']);
$help = static fn(string $path, string $label): string => '<a href="https://ajuda.bling.com.br/hc/pt-br/articles/' . $path . '" target="_blank" rel="noopener">' . $label . '</a>';
$button = static fn(string $action, string $label): string => '<form method="post" action="' . $post . '">' . csrf_input() . '<input type="hidden" name="action" value="' . $action . '"><button class="studio-btn">' . $label . '</button></form>';
$choice = static function (string $place) use ($e, $channels): string {
    $current = (string)Store::setting("erp.sales.{$place}") ?: (Store::enabled('erp.sales.enabled') ? '' : Sales::guess($place));
    $html = '<label class="studio-field studio-label">' . Channels::LABELS[$place] . '<select class="studio-select" name="' . $place . '"><option value="">Não receber</option>';
    foreach ($channels as $id => $label) $html .= '<option value="' . $e($id) . '"' . ((string)$id === $current ? ' selected' : '') . '>' . $e($label) . '</option>';
    return $html . '</select></label>';
};
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Marketplaces</p><h1 class="studio-page-title">Shopee e TikTok Shop</h1><p class="studio-page-description">Você vende nos dois pelo seu Bling. As vendas entram na lista de pedidos da loja, e o estoque é um só.</p></div></section>
<?php if ($connected && $sync['problem']): ?><p class="loja-note"><?= $e($sync['problem']) ?></p><?php endif; ?>
<div class="loja-cols">
    <div>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Receber vendas</h2><span class="loja-status <?= $on ? 'active' : 'pending' ?>"><?= $on ? 'Ligado' : 'Desligado' ?></span></header><div class="loja-gap">
            <?php if (!$connected): ?>
                <p class="loja-help" style="margin:0">A loja conversa com a Shopee e com o TikTok Shop por meio do Bling. A conta do Bling é sua, contratada direto com eles.</p>
                <div><a class="studio-btn primary" href="<?= $bling ?>">Conectar o Bling</a></div>
            <?php elseif (!$stock): ?>
                <p class="loja-help" style="margin:0">O Bling está conectado. Falta ligar a sincronização e escolher <strong>No Bling</strong> em Onde o estoque é controlado. É o que impede a mesma peça de ser vendida duas vezes.</p>
                <div><a class="studio-btn primary" href="<?= $bling ?>">Ajustar a sincronização</a></div>
            <?php else: ?>
                <form class="loja-gap" method="post" action="<?= $post ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
                    <label class="studio-check"><input type="checkbox" name="enabled" value="1" <?= Store::enabled('erp.sales.enabled') ? 'checked' : '' ?>><span>Trazer para a loja as vendas pagas destes canais</span></label>
                    <div class="studio-fields-two"><?= $choice('shopee') ?><?= $choice('tiktokshop') ?></div>
                    <label class="studio-check"><input type="checkbox" name="ship" value="1" <?= Store::enabled('erp.sales.ship') ? 'checked' : '' ?>><span>Marcar como enviado quando o pedido ficar Atendido no Bling<small class="loja-help" style="display:block;margin:2px 0 0">Deixe desmarcado se o Bling emite a nota sozinho: ele muda para Atendido na hora da nota, antes de o pacote sair.</small></span></label>
                    <div><button class="studio-btn primary">Salvar</button></div></form>
            <?php endif; ?>
        </div></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Como deixar pronto</h2></header>
            <ol class="loja-steps">
                <li><strong>Conecte os canais no Bling.</strong> Na Central de Extensões, instale a Shopee e o TikTok Shop e entre com as suas contas. Ajuda do Bling: <?= $help('4414396074007-Configura%C3%A7%C3%A3o-da-Shopee', 'Shopee') ?> e <?= $help('31322407326103-Configura%C3%A7%C3%A3o-do-TikTok-Shop', 'TikTok Shop') ?>.</li>
                <li><strong>Ligue o estoque do canal.</strong> Na configuração de cada um, ative a atualização de estoque e escolha o mesmo depósito da loja. No TikTok Shop, escolha também o depósito padrão.</li>
                <li><strong>Ligue a importação automática de pedidos.</strong> Use <strong>Em andamento</strong> para a venda paga e <strong>Cancelado</strong> para a cancelada. O que ficar <strong>Em aberto</strong> a loja entende como ainda não pago.</li>
                <li><strong>Reserve a peça na hora da venda.</strong> Em Configurações, Suprimentos, Estoque, ative a <?= $help('360036512833-Como-dar-baixa-no-estoque-no-momento-que-o-pedido-for-feito-Reserva-de-estoque', 'reserva de estoque') ?> para Em aberto e Em andamento.</li>
                <li><strong>Dê a baixa quando o pedido for atendido.</strong> No <?= $help('360039070654-Gerenciador-de-transi%C3%A7%C3%B5es-para-situa%C3%A7%C3%B5es-de-pedidos-de-venda', 'Gerenciador de Transições') ?>, marque Lançar estoque na passagem para Atendido. Sem isso, a peça vendida volta a aparecer como livre.</li>
                <li><strong>Confira o SKU dos anúncios.</strong> Ele precisa ser igual ao da loja, em cada cor e tamanho.</li>
                <li><strong>Escolha os canais aqui em cima e ligue.</strong> Faça uma venda de teste antes de anunciar tudo.</li>
            </ol></section>
    </div>
    <div>
        <?php if ($connected): ?><section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Situação</h2></header><dl class="loja-facts"><?php foreach ($sales['counts'] as $place => $count): ?><dt>Vendas <?= Sales::FROM[$place] ?></dt><dd><?php if ($count): ?><a href="<?= url("/painel/loja/pedidos?canal={$place}") ?>"><?= $count ?></a><?php else: ?>0<?php endif; ?></dd><?php endforeach; ?><dt>Esperando pagamento</dt><dd><?= $on ? $sales['waiting'] : 0 ?></dd><dt>Última conferência</dt><dd><?= $sales['last'] ? date_fmt($sales['last'], 'd/m \à\s H:i') : 'Ainda não houve' ?></dd></dl><?php if ($on && $sales['waiting']): ?><p class="loja-help">Se alguma dessas já foi paga, ela está Em aberto no Bling. Veja o passo 3.</p><?php endif; ?></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Precisa de você</h2></header><?php if (!$sales['attention']): ?><p class="loja-help" style="margin:0">Nada pendente nos últimos sete dias.</p><?php else: ?><ul class="loja-list"><?php foreach ($sales['attention'] as $row): ?><li><span><a href="<?= url("/painel/loja/pedido/{$row->id}") ?>">Pedido <?= $e($row->number) ?></a><small><?= $e($row->message) ?></small></span></li><?php endforeach; ?></ul><?php endif; ?></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Produtos no Bling</h2></header><div class="loja-gap"><dl class="loja-facts"><dt>Já estão lá</dt><dd><?= $sync['linked'] ?> de <?= $sync['variants'] ?></dd></dl><p class="loja-help" style="margin:0">Cada cor e tamanho vai como um produto, com nome, SKU, preço, peso e o estoque de agora. Fotos, descrição e o anúncio são feitos no Bling ou no canal.</p><?php if ($stock && $missing): ?><div><?= $button('export', 'Levar os que faltam') ?></div><?php endif; ?></div></section>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Lista de canais</h2></header><div class="loja-gap"><p class="loja-help" style="margin:0">Instalou um canal novo no Bling? Atualize para ele aparecer nas escolhas.</p><div><?= $button('lists', 'Atualizar canais') ?></div></div></section><?php endif; ?>
        <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Onde cada coisa é feita</h2></header><ul class="loja-list"><li><span><strong>Na loja</strong><small>Ver a venda, separar, conferir e acompanhar nos relatórios.</small></span></li><li><span><strong>No Bling</strong><small>Estoque, nota fiscal, anúncio e preço do canal.</small></span></li><li><span><strong>Na Shopee ou no TikTok Shop</strong><small>Conversa com o cliente, cancelamento e dinheiro da venda. A loja não cobra nem manda e-mail a quem comprou lá.</small></span></li></ul></section>
    </div>
</div>
