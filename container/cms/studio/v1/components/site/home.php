<?php
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$text = static fn(string $key, string $label, int $limit, string $hint = ''): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" name="texts[' . $key . ']" maxlength="' . $limit . '" value="' . $e(Store::profile("texts.{$key}")) . '" placeholder="' . $hint . '"></label>';
$notes = [
    'hero' => 'O carrossel grande do topo.', 'benefits' => 'Até quatro frases curtas com ícone.', 'tiles' => 'As quatro primeiras categorias que têm imagem.',
    'featured' => 'Produtos marcados como destaque no cadastro.', 'banners' => 'Imagens grandes que levam para uma categoria ou página.', 'latest' => 'Os últimos produtos publicados.',
    'manifesto' => 'Um parágrafo sobre a marca, com botão para a página Sobre.', 'community' => 'Hashtag da marca ao lado de até seis fotos.',
];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Página inicial</h1><p class="studio-page-description">Escolha o que aparece, em que ordem e com quais textos.</p></div><div class="studio-page-actions"><a class="studio-btn" href="<?= url('/') ?>" target="_blank"><ion-icon name="open-outline"></ion-icon>Ver a loja</a></div></section>
<form class="cms-form" method="post" enctype="multipart/form-data" action="<?= url('/painel/site/inicio') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save">
<p class="cms-hint">Nos títulos, use uma barra entre espaços para quebrar a linha: <code>Do asfalto / para a pista</code>.</p>
<ol class="cms-blocks" data-rows>
<?php foreach ($blocks as $block => $visible): ?>
<li class="studio-panel cms-block <?= $visible ? '' : 'is-off' ?>" data-row>
    <input type="hidden" name="order[]" value="<?= $block ?>">
    <header><div><h2><?= Site::BLOCKS[$block] ?></h2><p><?= $notes[$block] ?></p></div><div class="cms-block__tools"><label class="studio-switch" title="Mostrar na página inicial"><input type="checkbox" name="show[<?= $block ?>]" value="1" aria-label="Mostrar <?= $e(Site::BLOCKS[$block]) ?>" data-block-switch <?= $visible ? 'checked' : '' ?>><span></span></label><?php $this->insert('components/site/partials/controls', ['removable' => false]) ?></div></header>
    <div class="cms-block__body">
    <?php switch ($block): case 'hero': ?>
        <a class="studio-btn" href="<?= url('/painel/slides') ?>"><ion-icon name="albums-outline"></ion-icon>Editar os destaques</a>
    <?php break; case 'benefits': ?>
        <ul class="cms-rows" data-rows data-limit="4"><?php foreach ((array)Store::profile('benefits', []) as $i => $item) $this->insert('components/site/partials/benefit', compact('i', 'item')); ?></ul>
        <template><?php $this->insert('components/site/partials/benefit', ['i' => '__i__', 'item' => []]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon>Adicionar vantagem</button>
    <?php break; case 'tiles': ?>
        <a class="studio-btn" href="<?= url('/painel/loja/categorias') ?>"><ion-icon name="file-tray-stacked-outline"></ion-icon>Editar as categorias</a>
    <?php break; case 'featured': case 'latest': ?>
        <div class="studio-fields-two"><?= $text("{$block}_eyebrow", 'Linha de cima', 40) ?><?= $text($block, 'Título', 80) ?></div>
    <?php break; case 'banners': ?>
        <ul class="cms-cards" data-rows data-limit="6"><?php foreach ((array)Store::profile('banners', []) as $i => $item) $this->insert('components/site/partials/banner', compact('i', 'item')); ?></ul>
        <template><?php $this->insert('components/site/partials/banner', ['i' => '__i__', 'item' => []]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon>Adicionar chamada</button>
    <?php break; case 'manifesto': ?>
        <?= $text('manifesto_title', 'Título', 80) ?><label class="studio-field studio-label">Texto<textarea class="studio-input" name="texts[manifesto]" rows="3" maxlength="600" placeholder="Vazio não mostra o bloco"><?= $e(Store::profile('texts.manifesto')) ?></textarea></label>
    <?php break; case 'community': ?>
        <div class="studio-fields-two"><?= $text('social', 'Hashtag ou perfil', 40, 'Vazio não mostra o bloco') ?><?= $text('social_text', 'Texto', 120) ?></div>
        <p class="cms-label">Fotos quadradas. Sem nenhuma, entram as fotos dos produtos.</p>
        <ul class="cms-cards" data-rows data-limit="6"><?php foreach ((array)Store::profile('gallery', []) as $i => $item) $this->insert('components/site/partials/photo', compact('i', 'item')); ?></ul>
        <template><?php $this->insert('components/site/partials/photo', ['i' => '__i__', 'item' => []]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon>Adicionar foto</button>
    <?php endswitch; ?>
    </div>
</li>
<?php endforeach; ?>
</ol>
<section class="studio-panel"><header><div><h2>Em todas as páginas</h2><p>Textos que acompanham o visitante pela loja.</p></div></header><div class="cms-block__body">
    <div class="studio-fields-three"><?= $text('topbar', 'Faixa do topo', 120) ?><?= $text('search', 'Dica do campo de busca', 60) ?><?= $text('signature', 'Assinatura no rodapé', 40, 'Vazio não mostra') ?></div>
    <div class="studio-fields-two"><?= $text('newsletter', 'Título do cadastro de e-mails', 80, 'Vazio não mostra o cadastro') ?><?= $text('newsletter_text', 'Texto do cadastro de e-mails', 160) ?></div>
    <div><p class="cms-label">Fundo do cadastro de e-mails</p><?php $picture = (string)Store::profile('newsletter_image', ''); $this->insert('components/site/partials/picture', ['id' => 'cadastro-fundo', 'name' => 'newsletter_image', 'file' => 'newsletter_file[0]', 'value' => $picture, 'src' => $picture === '' ? '' : Site::picture($picture, 600, 200)]) ?><?php if ($picture !== ''): ?><label class="studio-check"><input type="checkbox" name="newsletter_remove" value="1">Usar só a cor da loja, sem imagem</label><?php endif; ?></div>
</div></section>
<?php $this->insert('components/site/partials/destinations', ['destinations' => $destinations]) ?>
<div class="cms-save"><?php if ($customized): ?><button class="studio-btn" name="action" value="reset" formnovalidate data-confirm-submit="Voltar a página inicial ao padrão da loja? Os textos e imagens editados aqui serão perdidos.">Voltar ao padrão</button><?php endif; ?><button class="studio-btn primary">Salvar página inicial</button></div>
</form>
