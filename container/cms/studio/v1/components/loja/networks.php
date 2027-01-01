<?php
use Source\Controllers\Studio\Networks as Screen;
use Source\Services\Shop\Networks;
use Source\Services\Shop\Tracking;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$field = static function (string $input, array $about, string $value, array $state, bool $locked = false, string $more = '') use ($e): string {
    $id = "campo-{$input}";
    return '<div class="loja-code"><div class="loja-code__top"><label class="studio-label" for="' . $id . '">' . $e($about[0]) . '</label><span class="loja-status ' . $state[0] . '">' . $state[1] . '</span></div>'
        . '<input class="studio-input" id="' . $id . '" name="' . $input . '" value="' . $e($value) . '" placeholder="' . $e($about[1]) . '" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="' . $id . '-ajuda"' . ($locked ? ' disabled' : '') . '>'
        . '<p class="loja-help" id="' . $id . '-ajuda">' . $e($about[2]) . $more . '</p></div>';
};
$links = Networks::links();
$network = static function (string $name) use ($field, $e, $links): string {
    $value = Networks::value($name);
    $fine = $value !== '' && Networks::normalize($name, $value) !== null;
    // Na tela, o arroba é mais fácil de conferir do que o endereço inteiro.
    $shown = $fine && in_array($name, ['instagram', 'tiktok'], true) ? '@' . ltrim(basename(Networks::normalize($name, $value)), '@') : $value;
    return $field("rede_{$name}", Networks::FIELDS[$name], $shown, $value === '' ? ['', 'Falta preencher'] : ($fine ? ['active', 'Ativo'] : ['pending', 'Confira o endereço']), false,
        isset($links[$name]) ? ' <a href="' . $e($links[$name]) . '" target="_blank" rel="noopener">Abrir para conferir</a>' : '');
};
$code = static fn(string $name, bool $locked = false, string $more = ''): string => $field(str_replace('.', '_', $name), Tracking::FIELDS[$name], (string)\Source\Services\Shop\Store::setting($name), Tracking::state($name), $locked, $more);
$locked = !$manages;
?>
<section class="studio-page-header"><div><h1 class="studio-page-title">Redes e anúncios</h1><p class="studio-page-description">Preencha o que a loja usa. Cada item entra sozinho no lugar certo, em qualquer layout. O que ficar vazio não aparece.</p></div><div class="studio-page-actions"><a class="studio-btn" href="<?= url('/') ?>" target="_blank"><ion-icon name="open-outline"></ion-icon>Ver a loja</a></div></section>
<form class="loja-networks" method="post" action="<?= url('/painel/loja/redes') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
    <section class="studio-panel" id="redes"><header class="studio-panel-header"><h2 class="studio-panel-title">Redes sociais</h2></header><div class="loja-codes"><?php foreach (array_keys(Networks::FIELDS) as $name) echo $network($name); ?></div></section>
    <section class="studio-panel" id="medicao"><header class="studio-panel-header"><h2 class="studio-panel-title">Medição e anúncios</h2></header>
        <p class="loja-help">Cole só o código de cada serviço, não o programa inteiro. A loja avisa quando alguém vê um produto, põe no carrinho, começa a fechar e compra. A compra conta uma vez, com o pagamento confirmado e o pedido aberto pelo cliente. Só é medido quem aceita os cookies.</p>
        <div class="loja-codes"><?= $code('analytics.ga4') ?><?= $code('analytics.meta_pixel') ?><?= $code('ads.google') ?><?= $code('ads.google_label') ?><?= $code('ads.tiktok') ?><?= $code('ads.pinterest') ?><?= $code('analytics.gtm', $locked, $locked ? ' Só quem administra a loja troca este campo.' : '') ?></div>
        <p class="loja-note">No Tag Manager, não repita os serviços preenchidos aqui: a visita e o carrinho contariam duas vezes. Ele não entra no fechamento, na conta nem no pedido, onde há dados do cliente. No Google Ads, use a conversão deste campo ou a importada do Analytics, não as duas.</p></section>
    <section class="studio-panel" id="dominio"><header class="studio-panel-header"><h2 class="studio-panel-title">Verificação do domínio</h2></header><div class="loja-codes"><?= $code('verify.google') ?><?= $code('verify.meta') ?></div></section>
    <div class="loja-networks__save"><p class="loja-help">“Ativo” quer dizer que o código tem o formato certo e já está na loja. Para ver os dados chegando, confira no painel de cada serviço. As páginas de privacidade e de cookies que seguem o modelo passam a citar o serviço sozinhas.</p><button class="studio-btn primary">Salvar redes e anúncios</button></div>
</form>
<?php $this->insert('components/loja/partials/instagram', ['instagram' => $instagram, 'e' => $e]) ?>
