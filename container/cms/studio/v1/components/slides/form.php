<?php
use Source\Services\Shop\Banners;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$at = static fn(?string $date): string => $date ? date_fmt($date, 'Y-m-d\TH:i') : '';
$position = $banner->position ?? 'left';
$measures = [];
foreach (array_keys(Banners::PLACES) as $key) {
    $measures[$key] = [Banners::measure($key), Banners::measure($key, true)];
}
$sizes = static fn(int $which): string => implode('', array_map(static fn(string $key, array $info): string => "<span data-place=\"{$key}\">{$info[$which][0]} × {$info[$which][1]} pixels</span>", array_keys($measures), $measures));
$both = static fn(string $key): string => "{$measures[$key][0][0]} × {$measures[$key][0][1]} no computador" . ($key === 'menu' ? '' : ", {$measures[$key][1][0]} × {$measures[$key][1][1]} no celular");
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title"><?= $banner ? 'Editar banner' : 'Novo banner' ?></h1></div><a class="studio-btn" href="<?= url('/painel/slides') ?>">Voltar</a></section>
<form class="cms-banner cms-look-form" data-measures="<?= $e(json_encode($measures)) ?>" data-free="<?= $e(json_encode(Banners::free())) ?>"<?= Banners::height() === 'image' ? '' : ' data-staged' ?> action="<?= url('/painel/slide' . ($banner ? "/{$banner->id}" : '')) ?>" method="post" enctype="multipart/form-data"><?= csrf_input() ?><input type="hidden" name="action" value="save">
    <div>
        <section class="studio-panel"><header><div><h2>Onde aparece</h2></div></header><div class="cms-block__body">
            <?php foreach (Banners::PLACES as $key => [$name, $hint]): ?><label class="studio-check"><input type="radio" name="place" value="<?= $key ?>" <?= $place === $key ? 'checked' : '' ?>><span><strong><?= $name ?></strong><small><?= $hint ?></small><small><?= $both($key) ?></small></span></label><?php endforeach; ?>
            <label class="studio-field studio-label" data-place="category menu">Categoria<select class="studio-select" name="category_id"><option value="0">Todas as categorias</option><?php foreach ($categories as $category): ?><option value="<?= $category->id ?>" <?= (int)($banner->category_id ?? 0) === (int)$category->id ? 'selected' : '' ?>><?= $e($category->name) ?></option><?php endforeach; ?></select></label>
        </div></section>
        <section class="studio-panel"><header><div><h2>Conteúdo</h2></div></header><div class="cms-block__body">
            <label class="studio-field studio-label">Título<input class="studio-input" name="title" maxlength="120" value="<?= $e($banner->title ?? '') ?>" required><small data-place="home">Use uma barra entre espaços para quebrar a linha. A primeira linha ganha destaque.</small><small data-place="strip category menu">Não aparece na imagem. É lido para quem não enxerga.</small></label>
            <label class="studio-check" data-place="home"><input type="checkbox" name="show_text" value="1" <?= ($banner->show_text ?? 1) ? 'checked' : '' ?>><span>Escrever o título e o botão sobre a imagem<small>Desmarque se a arte já vem com o texto. A imagem inteira vira o link.</small></span></label>
            <div class="cms-banner__text" data-place="home">
                <label class="studio-field studio-label">Subtítulo<input class="studio-input" name="subtitle" maxlength="300" value="<?= $e($banner->subtitle ?? '') ?>"></label>
                <div class="studio-fields-two"><label class="studio-field studio-label">Texto do botão<input class="studio-input" name="button" maxlength="60" value="<?= $e($banner->button ?? '') ?>" placeholder="Ver produtos"></label><label class="studio-field studio-label">Lado do texto<select class="studio-select" name="position"><?php foreach (['left' => 'Esquerda', 'center' => 'Centro', 'right' => 'Direita'] as $key => $name): ?><option value="<?= $key ?>" <?= $position === $key ? 'selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></label></div>
            </div>
            <label class="studio-field studio-label" data-place="home">Como a arte ocupa o topo<select class="studio-select" name="fit"><?php foreach (Banners::FITS as $key => $name): ?><option value="<?= $key ?>" <?= ($banner->fit ?? 'auto') === $key ? 'selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select><small>Vale quando a loja tem uma altura escolhida para o topo. No automático, a arte que já traz texto aparece inteira, com o fundo dela em volta, e a foto com texto da loja preenche o espaço. Abaixo do menu serve para a foto em que o rosto fica rente ao alto, nos modelos em que o menu passa por cima. Acima do texto, para o título não cobrir a peça no celular.</small></label>
            <label class="studio-field studio-label">Leva para<input class="studio-input" name="link" list="site-destinos" placeholder="/categoria/camisetas" value="<?= $e($banner->link ?? '') ?>"></label>
        </div></section>
        <section class="studio-panel"><header><div><h2>Publicação</h2></div></header><div class="cms-block__body">
            <?php $this->insert('components/sites/pick', ['siteIds' => $siteIds]) ?>
            <label class="studio-field studio-label">Situação<select class="studio-select" name="status"><option value="draft">Rascunho</option><option value="post" <?= ($banner->status ?? '') === 'post' ? 'selected' : '' ?>>Publicado</option></select></label>
            <div class="studio-fields-two"><label class="studio-field studio-label">Entra em (opcional)<input class="studio-input" type="datetime-local" name="starts_at" value="<?= $at($banner->starts_at ?? null) ?>"></label><label class="studio-field studio-label">Sai em (opcional)<input class="studio-input" type="datetime-local" name="ends_at" value="<?= $at($banner->ends_at ?? null) ?>"></label></div>
            <p class="cms-hint">Sem data, o banner fica na loja enquanto estiver publicado.</p>
        </div></section>
    </div>
    <div>
        <section class="studio-panel"><header><div><h2>Imagem no computador</h2><p><?= $sizes(0) ?></p></div></header><div class="cms-block__body"><?php $this->insert('components/site/partials/picture', ['id' => 'banner-computador', 'name' => 'library_cover', 'file' => 'cover', 'value' => '', 'src' => !empty($banner->cover) ? image($banner->cover, 900) : '']) ?><div data-place="home"><input type="hidden" name="focus" value="<?= $e($banner->focus ?? '') ?>" data-focus-for="banner-computador-foto"><p class="cms-hint">Clique na parte da foto que não pode ser cortada, como o rosto ou a peça.</p></div><p class="cms-banner__cut" data-cut="0" role="status" hidden></p></div></section>
        <section class="studio-panel" data-place="home strip category"><header><div><h2>Imagem no celular</h2><p><?= $sizes(1) ?></p></div></header><div class="cms-block__body"><?php $this->insert('components/site/partials/picture', ['id' => 'banner-celular', 'name' => 'library_cover_mobile', 'file' => 'cover_mobile', 'value' => '', 'src' => !empty($banner->cover_mobile) ? image($banner->cover_mobile, 600) : '']) ?><div data-place="home"><input type="hidden" name="focus_mobile" value="<?= $e($banner->focus_mobile ?? '') ?>" data-focus-for="banner-celular-foto"><p class="cms-hint">Clique aqui também: no celular o corte é dos lados.</p></div><p class="cms-banner__cut" data-cut="1" role="status" hidden></p>
            <?php if (!empty($banner->cover_mobile)): ?><label class="studio-check"><input type="checkbox" name="remove_mobile" value="1">Remover a imagem do celular</label><?php endif; ?><p class="cms-hint">Sem ela, a loja recorta a do computador.<span data-place="home"> Com texto sobre a imagem, deixe livre a metade de cima.</span></p></div></section>
        <div class="loja-actions"><button class="studio-btn primary">Salvar banner</button><?php if ($banner): ?><button class="studio-btn danger" name="action" value="delete" formnovalidate data-confirm-submit="Excluir este banner?">Excluir</button><?php endif; ?></div>
    </div>
</form>
<?php $this->insert('components/site/partials/destinations', ['destinations' => $destinations]) ?>
