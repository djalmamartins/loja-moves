<?php
$this->layout('layouts/studio');
$e = static fn($value): string => htmlspecialchars((string)$value);
$money = static fn($value): string => $value === null || $value === '' ? '' : number_format((float)$value, 2, ',', '.');
$chosen = array_map(static fn(object $c): int => (int)$c->id, $product->categories ?? []);
$chart = implode("\n", array_map(static fn(array $row): string => implode('; ', $row), $product->size_chart ?? []));
$group = $set || $starting;
$apart = !$set || $set->apart;
$match = $set ? (string)$set->match_option : (isset($options['Cor']) ? 'Cor' : '');
// O conjunto novo nasce embaixo da primeira parte; o que já existe abre com o nome dele no alto.
ob_start(); ?>
    <section class="studio-panel set-only" data-set><header class="studio-panel-header"><h2 class="studio-panel-title">Conjunto</h2><?php if (!$set): ?><button class="studio-btn" type="button" data-cancel-set><ion-icon name="close-outline"></ion-icon>Desistir do conjunto</button><?php endif; ?></header>
        <input type="hidden" name="set[on]" value="<?= $group ? 1 : '' ?>" data-set-on><input type="hidden" name="set[id]" value="<?= (int)($set->id ?? 0) ?>">
        <div class="loja-cols loja-cols--even"><div class="loja-gap">
            <label class="studio-field studio-label">Nome do conjunto<input class="studio-input" name="set[name]" maxlength="160" value="<?= $e($set->name ?? '') ?>" placeholder="Biquíni Sol" data-set-name></label>
            <label class="studio-field studio-label">Nome da primeira parte<input class="studio-input" name="set[label]" maxlength="60" value="<?= $e($set->pieces[0]->label ?? '') ?>" placeholder="Parte de cima"></label>
            <div class="studio-fields-two"><label class="studio-field studio-label">Desconto no conjunto (%)<input class="studio-input" name="set[percent]" inputmode="decimal" value="<?= $set && (float)$set->percent ? $e(rtrim(\Source\Services\Shop\Promotions::percentLabel($set->percent), '%')) : '' ?>" placeholder="Sem desconto"></label>
                <label class="studio-field studio-label">Igual em todas as partes<select class="studio-select" name="set[match_option]"><?php foreach (array_unique(array_filter([...array_keys($options), $match])) as $name): ?><option <?= $name === $match ? 'selected' : '' ?>><?= $e($name) ?></option><?php endforeach; ?><option value="" <?= $match === '' ? 'selected' : '' ?>>Nada</option></select></label></div>
            <p class="loja-help">O preço do conjunto é a soma das partes, menos o desconto. O cliente escolhe uma vez o que é igual em todas, como a cor, e o resto em cada parte, como o tamanho.</p>
        </div><div class="loja-gap">
            <label class="studio-check"><input type="checkbox" name="set[apart]" value="1" <?= $apart ? 'checked' : '' ?>>Vender cada parte também separada</label>
            <p class="loja-help">Desmarcado, as partes só aparecem na loja dentro do conjunto.</p>
            <?php if ($setPhotos): ?><div class="loja-images"><?php foreach ($setPhotos as $image): ?><figure><img src="<?= image($image->path, 240, 240) ?>" alt=""><label>Ordem <input class="studio-input" type="number" name="photo_position[<?= $image->id ?>]" value="<?= (int)$image->position ?>"></label><label>Variação <input class="studio-input loja-images__option" name="photo_option[<?= $image->id ?>]" value="<?= $e($image->option_value) ?>" placeholder="Preto"></label><label><input type="checkbox" name="remove_photos[]" value="<?= $image->id ?>"> Remover</label></figure><?php endforeach; ?></div><?php endif; ?>
            <div class="studio-fields-two"><label class="studio-field studio-label">Fotos do conjunto inteiro<input class="studio-input" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></label><label class="studio-field studio-label">Cor destas fotos (opcional)<input class="studio-input" name="photos_option" maxlength="120" placeholder="Preto"></label></div>
            <p class="loja-help">Sem foto do conjunto, a loja mostra a de cada parte.</p>
        </div></div></section>
<?php $panel = (string)ob_get_clean();
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Produtos</p><h1 class="studio-page-title"><?= $set ? 'Conjunto ' . $e(preg_replace('/^conjunto\s+/iu', '', $set->name)) : ($product ? $e($product->name) : ($starting ? 'Novo conjunto' : 'Novo produto')) ?></h1><p class="studio-page-description"><?= $set ? ($shown ? ($shown->out ? 'Está na loja como esgotado. Quem quiser pede para ser avisado.' : 'Está na loja. O cliente escolhe o tamanho de cada parte.') : (!$set->active ? 'Está desligado em Promoções.' : 'Ainda não aparece na loja. Todas as partes precisam estar à venda' . ($match !== '' ? ', com ' . $e(mb_strtolower($match)) . ' em comum.' : '.'))) : ($product ? 'Alterações de estoque valem para a loja e para os marketplaces.' : 'O produto só aparece na loja quando a situação for "À venda".') ?></p></div><div class="loja-actions"><?php if ($shown): ?><a class="studio-btn" href="<?= url("/kit/{$set->slug}") ?>" target="_blank" rel="noopener">Ver na loja</a><?php endif; ?><?php if ($product): ?><a class="studio-btn" href="<?= url("/painel/loja/produtos/etiquetas?produto={$product->id}") ?>">Imprimir etiquetas</a><?php endif; ?><a class="studio-btn" href="<?= url('/painel/loja/produtos') ?>">Voltar</a></div></section>
<?php if ($sets && !$set): ?><p class="loja-note">Este produto faz parte de: <?php foreach (array_values($sets) as $i => $one): ?><?= $i ? ', ' : '' ?><a href="<?= url("/painel/loja/produto/{$one->pieces[0]->id}?conjunto={$one->id}") ?>"><?= $e($one->name) ?></a><?php endforeach; ?>.</p><?php endif; ?>
<?php if ($shortage !== ''): ?><p class="loja-note">Sem estoque em <?= $e($shortage) ?>.</p><?php endif; ?>
<form class="loja-product<?= $group ? ' is-set' : '' ?>" action="<?= url('/painel/loja/produto' . ($product ? "/{$product->id}" : '')) ?>" method="post" enctype="multipart/form-data" data-product>
    <?= csrf_input() ?><input type="hidden" name="action" value="save">
    <?= $group ? $panel : '' ?>
    <h2 class="loja-part-title set-only">Primeira parte</h2>
    <div class="loja-cols">
        <div>
            <?php if ($ai && $ai->limit): ?><section class="studio-panel loja-ai" data-ai="<?= url('/painel/loja/produtos/texto') ?>" data-product-id="<?= (int)($product->id ?? 0) ?>"><header class="studio-panel-header"><h2 class="studio-panel-title">Criar com IA</h2><span class="loja-help" data-ai-left>Restam <b><?= $ai->left ?></b> de <?= $ai->limit ?> neste mês</span></header>
                <?php if (!$ai->real): ?><p class="loja-note">Demonstração: a IA ainda não está ligada. O exemplo usa só o que você escrever e não olha a foto.</p><?php endif; ?>
                <label class="studio-field studio-label">O que você sabe do produto<textarea class="studio-input" name="ai_notes" rows="3" maxlength="<?= \Source\Services\Shop\Ai\ProductWriter::NOTES ?>" placeholder="Camiseta preta, algodão, estampa nas costas, modelagem larga"></textarea></label>
                <div class="loja-actions loja-ai__actions"><button class="studio-btn" type="button" data-ai-photos><ion-icon name="camera-outline"></ion-icon>Escolher fotos</button><button class="studio-btn primary" type="button" data-ai-write><ion-icon name="create-outline"></ion-icon>Criar com IA</button><button class="studio-btn" type="button" data-ai-undo hidden><ion-icon name="arrow-undo-outline"></ion-icon>Voltar ao que estava</button></div>
                <p class="loja-help" data-ai-status role="status">Escreve o nome, o resumo, a descrição e o texto do Google. Você revisa, e nada muda na loja até salvar.</p>
                <div class="loja-ai__missing" data-ai-missing hidden><strong>Falta você completar</strong><ul></ul></div>
                <?php if ($ai->real): ?><p class="loja-help">As fotos do produto e o que está escrito aqui vão para a IA da Anthropic.</p><?php endif; ?>
            </section><?php endif; ?>
            <section class="studio-panel"><div class="loja-gap">
                <label class="studio-field studio-label">Nome<input class="studio-input" name="name" value="<?= $e($product->name ?? '') ?>" maxlength="180" required data-first-name></label>
                <label class="studio-field studio-label">Resumo<input class="studio-input" name="subtitle" value="<?= $e($product->subtitle ?? '') ?>" maxlength="255" placeholder="Uma linha que aparece abaixo do nome"></label>
                <label class="studio-field studio-label">Descrição<div class="studio-organic-editor"><textarea class="mce" data-organic-editor data-editor-height="300" name="description" rows="10"><?= $e($product->description ?? '') ?></textarea></div></label>
            </div></section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Fotos</h2></header>
                <?php if (!empty($product->images)): ?><div class="loja-images"><?php foreach ($product->images as $image): ?><figure><img src="<?= image($image->path, 240, 240) ?>" alt="<?= $e($image->alt) ?>"><label>Ordem <input class="studio-input" type="number" name="image_position[<?= $image->id ?>]" value="<?= (int)$image->position ?>"></label><label>Variação <input class="studio-input" style="min-width:0;padding:4px 6px" name="image_option[<?= $image->id ?>]" value="<?= $e($image->option_value) ?>" placeholder="Preto"></label><label><input type="checkbox" name="remove_images[]" value="<?= $image->id ?>"> Remover</label></figure><?php endforeach; ?></div><?php endif; ?>
                <div class="loja-actions"><label class="studio-field studio-label">Enviar fotos<input class="studio-input" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
                <input type="hidden" id="product-library" name="library_cover"><button class="studio-btn" type="button" data-media-picker data-media-target="#product-library" data-media-preview=".product-library-preview"><ion-icon name="images-outline"></ion-icon>Escolher da biblioteca</button><img class="studio-preview product-library-preview is-empty loja-thumb" src="" alt=""></div>
                <p class="loja-help">Fotos quadradas funcionam melhor. A de menor ordem é a capa. Preencha a variação para a foto aparecer quando o cliente escolher aquela cor.</p>
            </section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">No Google</h2></header><div class="loja-gap">
                <label class="studio-field studio-label">Título<input class="studio-input" name="seo_title" value="<?= $e($product->seo_title ?? '') ?>" maxlength="70" placeholder="Vazio, usa o nome do produto"></label>
                <label class="studio-field studio-label">Descrição<textarea class="studio-input" name="seo_description" rows="2" maxlength="160" placeholder="Vazia, usa o resumo"><?= $e($product->seo_description ?? '') ?></textarea></label>
                <p class="loja-help">O Google pode mostrar outro trecho da página quando achar que responde melhor à busca.</p>
            </div></section>
        </div>
        <div>
            <section class="studio-panel"><div class="loja-gap">
                <label class="studio-field studio-label">Situação<select class="studio-select" name="status"><?php foreach (['draft' => 'Rascunho', 'active' => 'À venda', 'archived' => 'Arquivado'] + ($sets && !$set ? ['set' => 'À venda só no conjunto'] : []) as $key => $label): ?><option value="<?= $key ?>" <?= ($set && $product->status === 'set' ? 'active' : $product->status ?? 'draft') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label><p class="loja-help set-only">Vale para todas as partes do conjunto.</p>
                <label class="studio-check"><input type="checkbox" name="featured" value="1" <?= !empty($product->featured) ? 'checked' : '' ?>>Mostrar nos destaques da página inicial</label>
                <div><label class="studio-check"><input type="checkbox" name="no_promo" value="1" <?= !empty($product->no_promo) ? 'checked' : '' ?>>Não participa de promoções</label><p class="loja-help">Fica fora de descontos, conjuntos, cupons, brindes, frete grátis por valor e cashback. Para tirar uma categoria inteira, marque em <a href="<?= url('/painel/loja/categorias') ?>">Categorias</a>.</p></div>
                <fieldset><legend class="studio-label">Categorias</legend><?php if (!$categories): ?><p class="loja-help">Crie categorias em Produtos, Categorias.</p><?php endif; ?><?php foreach ($categories as $category): ?><label class="studio-check" style="display:flex;margin-top:8px"><input type="checkbox" name="categories[]" value="<?= $category->id ?>" <?= in_array((int)$category->id, $chosen, true) ? 'checked' : '' ?>><?= $e($category->name) ?></label><?php endforeach; ?></fieldset>
                <div class="studio-fields-two"><label class="studio-field studio-label">Mínimo por pedido<input class="studio-input" type="number" min="1" max="999" name="min_quantity" value="<?= $e($product->min_quantity ?? '') ?>" placeholder="Livre"></label><label class="studio-field studio-label">Máximo por pedido<input class="studio-input" type="number" min="1" max="999" name="max_quantity" value="<?= $e($product->max_quantity ?? '') ?>" placeholder="Livre"></label></div>
                <button class="studio-btn primary"><span class="set-hide">Salvar produto</span><span class="set-only">Salvar conjunto</span></button>
            </div></section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Ficha</h2></header><div class="loja-gap">
                <label class="studio-field studio-label">Marca<input class="studio-input" name="brand" value="<?= $e($product->brand ?? '') ?>"></label>
                <?php foreach ($attributes as $key => $attribute): ?><label class="studio-field studio-label"><?= $e($attribute['label']) ?><input class="studio-input" name="attributes[<?= $e($key) ?>]" value="<?= $e($product->attributes[$key] ?? '') ?>" placeholder="<?= $e($attribute['hint'] ?? '') ?>"></label><?php endforeach; ?>
                <label class="studio-field studio-label">NCM<input class="studio-input" name="ncm" inputmode="numeric" maxlength="10" value="<?= $e($product->ncm ?? '') ?>" placeholder="8 números, usado na nota fiscal"></label>
            </div></section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Combina com</h2></header><div class="loja-gap">
                <?php for ($i = 0; $i < min(\Source\Services\Shop\Suggestions::LIMIT, max(3, count($suggested) + 1)); $i++): ?><select class="studio-select" name="suggestions[]" aria-label="Sugestão <?= $i + 1 ?>"><option value="">Automático</option><?php foreach ($others as $other): ?><option value="<?= $other->id ?>" <?= ($suggested[$i] ?? 0) === (int)$other->id ? 'selected' : '' ?>><?= $e($other->name) ?></option><?php endforeach; ?></select><?php endfor; ?>
                <p class="loja-help">Aparecem na página deste produto e no carrinho. No automático, a loja sugere o que outros clientes levaram junto, produtos da mesma categoria e destaques.</p></div></section>
            <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Tabela de medidas</h2></header>
                <textarea class="studio-input" name="size_chart" rows="6" aria-label="Tabela de medidas" placeholder="Tamanho; Largura; Comprimento&#10;P; 52 cm; 70 cm"><?= $e($chart) ?></textarea><p class="loja-help">Uma linha por tamanho, com as colunas separadas por ponto e vírgula. A primeira linha é o cabeçalho.</p>
                <label class="studio-field studio-label loja-chart-kind">O que a tabela mostra<select class="studio-select" name="size_guide"><?php foreach (\Source\Services\Shop\SizeGuide::MODES as $key => $label): ?><option value="<?= $key ?>" <?= ($product->size_guide ?? 'auto') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label><p class="loja-help">Com medidas do corpo, a loja sugere o tamanho ao cliente. <a href="<?= url('/painel/loja/tamanhos') ?>">Ver a sugestão de tamanho</a></p></section>
        </div>
    </div>
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Variações, preço e estoque</h2></header>
        <?php foreach ($options as $name => $option): ?><datalist id="op-<?= md5($name) ?>"><?php foreach ($option['values'] as $value): ?><option value="<?= $e($value) ?>"><?php endforeach; ?></datalist><?php endforeach; ?>
        <?= $this->fetch('components/loja/product-grid', ['options' => $options, 'prefix' => 'variants', 'variants' => $product->variants ?? []]) ?>
        <p class="loja-help">Produto sem variação usa uma linha só, com as opções em branco. Sem SKU, a loja cria um. Peso e medidas são do pacote pronto para envio e definem o frete. "De" é o preço riscado. "Atacado" vale para revendedores aprovados.</p>
    </section>
    <?= $group ? '' : $panel ?>
    <div data-parts><?php foreach ($parts as $i => $part) echo $this->fetch('components/loja/product-part', ['key' => (string)($i + 1), 'part' => $part, 'options' => $options, 'categories' => $categories, 'others' => []]); ?></div>
    <template data-part-template><?= $this->fetch('components/loja/product-part', ['key' => '__p__', 'part' => null, 'options' => $options, 'categories' => $categories, 'others' => $others]) ?></template>
    <div class="loja-actions loja-end set-only"><button class="studio-btn" type="button" data-add-part data-limit="<?= \Source\Controllers\Studio\Shop::SLOT_LIMIT - 1 ?>"><ion-icon name="add-outline"></ion-icon>Adicionar outra parte</button><button class="studio-btn primary">Salvar conjunto</button></div>
    <section class="studio-panel loja-start set-hide"><div><h2 class="studio-panel-title">É parte de um conjunto?</h2><p class="loja-help">Cadastre a outra parte aqui mesmo, como a de baixo de um biquíni, e dê um nome ao conjunto. O cliente escolhe o tamanho de cada uma.</p></div><button class="studio-btn" type="button" data-start-set><ion-icon name="link-outline"></ion-icon>Criar conjunto</button></section>
</form>
<?php if ($product): ?>
<div class="loja-cols" style="margin-top:16px">
    <section class="studio-panel"><header class="studio-panel-header"><h2 class="studio-panel-title">Últimos movimentos de estoque</h2></header><?php if (!$moves): ?><div class="studio-empty">Nenhum movimento ainda.</div><?php endif; ?>
        <ul class="loja-list"><?php foreach ($moves as $move): ?><li><span><?= $e($move->sku) ?><small><?= date_fmt($move->created_at, 'd/m/Y H:i') ?> · <?= $e(\Source\Services\Shop\Stock::REASONS[$move->reason] ?? $move->reason) ?> <?= $e($move->reference) ?></small></span><strong><?= $move->quantity > 0 ? '+' : '' ?><?= (int)$move->quantity ?></strong></li><?php endforeach; ?></ul></section>
    <section class="studio-panel"><?php if ($set): ?><p class="loja-help" style="margin-top:0">Desfazer o conjunto não apaga as partes: elas continuam em Produtos.<?= $apart ? '' : ' Como só se vendem juntas, voltam como rascunho.' ?></p><form action="<?= url("/painel/loja/produto/{$product->id}") ?>" method="post"><?= csrf_input() ?><input type="hidden" name="action" value="ungroup"><input type="hidden" name="set" value="<?= (int)$set->id ?>"><button class="studio-btn danger" data-confirm-submit="Desfazer este conjunto?">Desfazer conjunto</button></form>
        <?php else: ?><p class="loja-help" style="margin-top:0">Produtos que já foram vendidos ou anunciados não podem ser excluídos. Nesses casos, mude a situação para Arquivado.</p><form action="<?= url("/painel/loja/produto/{$product->id}") ?>" method="post"><?= csrf_input() ?><input type="hidden" name="action" value="delete"><button class="studio-btn danger" data-confirm-submit="Excluir este produto?">Excluir produto</button></form><?php endif; ?></section>
</div>
<?php endif; ?>
<?php $this->start('scripts') ?><script src="<?= themeStudio('/assets/js/product.js', 'default') . '?v=' . filemtime(dirname(__DIR__, 2) . '/assets/js/product.js') ?>" defer></script><?php if ($ai && $ai->limit): ?><script src="<?= themeStudio('/assets/js/product-ai.js', 'default') . '?v=' . filemtime(dirname(__DIR__, 2) . '/assets/js/product-ai.js') ?>" defer></script><?php endif; ?><?php $this->stop() ?>
