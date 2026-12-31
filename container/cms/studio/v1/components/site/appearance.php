<?php
use Source\Services\Shop\Site;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$theme = $brand['theme'];
$path = url("/painel/site/aparencia/{$look->id}");
$files = ['logo' => ['Logo', 'Topo da loja e fundos claros', ''], 'logo_dark' => ['Logo para fundo escuro', 'Rodapé', 'dark'], 'symbol' => ['Símbolo', 'Aba do navegador e compartilhamento', '']];
$colors = ['primary' => ['Cor principal', 'Topo, botões e preços'], 'accent' => ['Cor de destaque', 'Selos e botões de chamada'], 'footer' => ['Fundo do rodapé', 'O texto por cima é branco']];
$fonts = ['display' => 'Letra dos títulos', 'body' => 'Letra dos textos'];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Visual da loja</p><h1 class="studio-page-title"><?= $e($look->name) ?></h1><p class="studio-page-description" data-look-status role="status"><?= $look->is_current ? ($look->pending ? 'Há edições que ainda não foram publicadas.' : 'É o que está na loja agora.') : 'Guardado. Não aparece na loja.' ?></p></div><?php $this->insert('components/site/partials/look-actions', ['look' => $look]) ?></section>
<div class="home-editor" data-look-editor data-view="edit" data-preview="<?= $path ?>/previa">
<div class="home-tabs" role="group" aria-label="Editar ou ver"><button type="button" data-look-view="edit" aria-pressed="true">Editar</button><button type="button" data-look-view="see" aria-pressed="false">Ver a loja</button></div>
<form class="home-editor__panel cms-look-form" method="post" enctype="multipart/form-data" action="<?= $path ?>" autocomplete="off"><?= csrf_input() ?><input type="hidden" name="look" value="<?= (int)$look->id ?>"><input type="hidden" name="revision" value="<?= $look->revision ?>">
    <section class="studio-panel"><header><div><h2>Marca</h2><p>SVG, PNG ou WebP com fundo transparente.</p></div></header><div class="cms-block__body">
        <?php foreach ($files as $name => [$label, $hint, $tone]): ?><div class="cms-brand" data-picture><span class="<?= $tone ?>"><img src="<?= $e(Site::asset($brand[$name] ?? $brand['logo'])) ?>" alt="" data-brand="<?= $name ?>"></span><div><strong><?= $label ?></strong><small><?= $hint ?></small></div><label class="studio-btn sm"><input type="file" name="<?= $name ?>" accept=".svg,image/svg+xml,image/png,image/webp,image/jpeg" data-picture-file>Trocar</label></div><?php endforeach; ?>
        <label class="studio-field studio-label">Frase da marca<input class="studio-input" name="tagline" maxlength="120" value="<?= $e($brand['tagline']) ?>"></label>
    </div></section>
    <section class="studio-panel"><header><div><h2>Cores</h2></div></header><div class="cms-block__body">
        <?php foreach ($colors as $name => [$label, $hint]): ?><div class="cms-color"><input type="color" value="<?= $e($theme[$name]) ?>" aria-label="<?= $label ?>" data-color="<?= $name ?>"><div><strong><?= $label ?></strong><small><?= $hint ?></small></div><input class="studio-input" name="<?= $name ?>" value="<?= $e($theme[$name]) ?>" maxlength="7" aria-label="Código da cor: <?= $label ?>" data-hex="<?= $name ?>"></div><?php endforeach; ?>
    </div></section>
    <section class="studio-panel"><header><div><h2>Letras e cantos</h2></div></header><div class="cms-block__body">
        <?php foreach ($fonts as $place => $label): ?><label class="studio-field studio-label"><?= $label ?><select class="studio-select" name="font_<?= $place ?>"><?php foreach (Site::fonts() as $key => [$name]): ?><option value="<?= $key ?>" <?= Site::font($theme[$place] ?? null) === $key ? 'selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
        <label class="studio-field studio-label">Títulos<select class="studio-select" name="title_case"><option value="uppercase" <?= $theme['display-case'] === 'uppercase' ? 'selected' : '' ?>>EM MAIÚSCULAS</option><option value="none" <?= $theme['display-case'] === 'uppercase' ? '' : 'selected' ?>>Como foram escritos</option></select></label>
        <label class="studio-field studio-label">Cantos dos botões e cartões<input type="range" name="radius" min="0" max="24" value="<?= (int)$theme['radius'] ?>"></label>
    </div></section>
    <section class="studio-panel"><header><div><h2>Este visual</h2></div></header><div class="cms-block__body">
        <label class="studio-field studio-label">Nome, só para você<input class="studio-input" maxlength="60" value="<?= $e($look->name) ?>" data-look-name></label>
        <div class="cms-look__actions"><button class="studio-btn sm" type="button" data-look-action="rename">Salvar o nome</button><button class="studio-btn sm" type="button" data-look-action="default" data-look-confirm="Trazer o padrão da loja para este visual? As edições dele serão trocadas.">Trazer o padrão</button></div>
    </div></section>
</form>
<?php $this->insert('components/site/partials/look-stage', ['preview' => "{$path}/previa", 'title' => 'Prévia da loja']) ?>
</div>
