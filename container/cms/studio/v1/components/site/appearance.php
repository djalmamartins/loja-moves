<?php
use Source\Services\Shop\Site;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$theme = $brand['theme'];
$files = ['logo' => ['Logo', 'Usado no topo da loja, no acesso ao painel e nos fundos claros.', ''], 'logo_dark' => ['Logo para fundo escuro', 'Usado no rodapé.', 'dark'], 'symbol' => ['Símbolo', 'Ícone da aba do navegador e imagem de compartilhamento.', '']];
$colors = ['primary' => ['Cor principal', 'Topo, botões e preços'], 'accent' => ['Cor de destaque', 'Selos e botões de chamada'], 'footer' => ['Fundo do rodapé', 'O texto por cima é branco']];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Aparência da loja</h1><p class="studio-page-description">A marca de <?= $e(CONF_SITE_NAME) ?>. O painel continua com a identidade do <?= $e(cms('name')) ?>.</p></div><div class="studio-page-actions"><a class="studio-btn" href="<?= url('/') ?>" target="_blank"><ion-icon name="open-outline"></ion-icon>Ver a loja</a></div></section>
<form class="cms-form" method="post" enctype="multipart/form-data" action="<?= url('/painel/site/aparencia') ?>" data-appearance><?= csrf_input() ?><input type="hidden" name="action" value="save">
<div class="cms-split">
    <div>
        <section class="studio-panel"><header><div><h2>Marca</h2><p>SVG, PNG ou WebP com fundo transparente.</p></div></header><div class="cms-block__body">
            <?php foreach ($files as $name => [$label, $hint, $tone]): ?><div class="cms-brand" data-picture><span class="<?= $tone ?>"><img src="<?= $e(Site::asset($brand[$name] ?? $brand['logo'])) ?>" alt="" data-brand="<?= $name ?>"></span><div><strong><?= $label ?></strong><small><?= $hint ?></small></div><label class="studio-btn sm"><input type="file" name="<?= $name ?>" accept=".svg,image/svg+xml,image/png,image/webp,image/jpeg" data-picture-file><ion-icon name="cloud-upload-outline"></ion-icon>Trocar</label></div><?php endforeach; ?>
            <label class="studio-field studio-label">Frase da marca<input class="studio-input" name="tagline" maxlength="120" value="<?= $e($brand['tagline']) ?>"></label>
        </div></section>
        <section class="studio-panel"><header><div><h2>Cores e cantos</h2></div></header><div class="cms-block__body">
            <?php foreach ($colors as $name => [$label, $hint]): ?><div class="cms-color"><input type="color" value="<?= $e($theme[$name]) ?>" aria-label="<?= $label ?>" data-color="<?= $name ?>"><div><strong><?= $label ?></strong><small><?= $hint ?></small></div><input class="studio-input" name="<?= $name ?>" value="<?= $e($theme[$name]) ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7" aria-label="Código da cor: <?= $label ?>" data-hex="<?= $name ?>" required></div><?php endforeach; ?>
            <label class="studio-field studio-label">Cantos dos botões e cartões<input type="range" name="radius" min="0" max="24" value="<?= (int)$theme['radius'] ?>" data-radius></label>
            <p class="cms-hint" data-contrast hidden>A cor principal é clara demais para textos sobre fundo branco. Os botões continuam legíveis, mas títulos e links podem ficar apagados.</p>
        </div></section>
    </div>
    <aside class="cms-preview" aria-label="Prévia" style="--p:<?= $e($theme['primary']) ?>;--a:<?= $e($theme['accent']) ?>;--f:<?= $e($theme['footer']) ?>;--r:<?= (int)$theme['radius'] ?>px;--op:<?= $e($theme['on-primary']) ?>;--oa:<?= $e($theme['on-accent']) ?>">
        <p>Prévia</p>
        <div class="cms-preview__page"><div class="bar"><?= $e(\Source\Services\Shop\Store::profile('texts.topbar')) ?></div><div class="head"><img src="<?= $e(Site::asset($brand['logo'])) ?>" alt="" data-brand-preview="logo"></div>
            <div class="body"><div class="item"><b>Novo</b><i></i><span>Produto da loja</span><strong>R$ 129,90</strong></div><div><span class="button main">Comprar</span><span class="button accent">Ver coleção</span></div></div>
            <div class="foot"><img src="<?= $e(Site::asset($brand['logo_dark'] ?? $brand['logo'])) ?>" alt="" data-brand-preview="logo_dark"><small>© <?= date('Y') ?> <?= $e(CONF_SITE_NAME) ?></small></div></div>
    </aside>
</div>
<div class="cms-save"><?php if ($customized): ?><button class="studio-btn" name="action" value="reset" formnovalidate data-confirm-submit="Voltar o logo e as cores ao padrão da loja?">Voltar ao padrão</button><?php endif; ?><button class="studio-btn primary">Salvar aparência</button></div>
</form>
