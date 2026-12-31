<?php
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Site;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$text = static fn(string $key, string $label, int $limit, string $hint = ''): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" name="texts[' . $key . ']" maxlength="' . $limit . '" value="' . $e($page['texts'][$key]) . '" placeholder="' . $hint . '"></label>';
// Campos vazios de cada tipo, para o modelo de uma seção nova.
$blank = ['eyebrow' => '', 'title' => '', 'text' => '', 'button' => '', 'link' => '', 'source' => 'latest', 'count' => 5, 'categories' => [], 'items' => []];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title">Página inicial</h1><p class="studio-page-description" data-home-status role="status"><?= $draft ? 'Rascunho de ' . date_fmt($draft->updated_at, 'd/m/Y H:i') . ($draft->author ? ', por ' . $e($draft->author) : '') . '. A loja ainda não mudou.' : 'O editor mostra o que está na loja agora.' ?></p></div>
    <div class="studio-page-actions"><button class="studio-btn" type="button" data-home-action="discard" data-home-confirm="Descartar o rascunho e voltar ao que está na loja?" data-needs-draft <?= $draft ? '' : 'disabled' ?>>Descartar</button><button class="studio-btn primary" type="button" data-home-action="publish" data-needs-draft <?= $draft ? '' : 'disabled' ?>>Publicar na loja</button></div></section>
<p class="loja-note" data-home-problems <?= $problems ? '' : 'hidden' ?>>Antes de publicar: <span><?= $e($problems[0] ?? '') ?></span></p>
<div class="home-editor" data-home-editor data-view="edit" data-preview="<?= url('/painel/site/inicio/previa') ?>">
<div class="home-tabs" role="group" aria-label="Editar ou ver"><button type="button" data-home-view="edit" aria-pressed="true">Editar</button><button type="button" data-home-view="see" aria-pressed="false">Ver a loja</button></div>
<form class="home-editor__panel" method="post" action="<?= url('/painel/site/inicio') ?>" autocomplete="off"><?= csrf_input() ?><input type="hidden" name="revision" value="<?= (int)($draft->revision ?? 0) ?>">
    <ol class="home-sections" data-rows data-limit="<?= HomePage::LIMIT ?>" data-home-sections><?php foreach ($page['sections'] as $s) $this->insert('components/site/partials/section', ['s' => $s, 'categories' => $categories]); ?></ol>
    <details class="home-add" data-home-add><summary class="studio-btn"><ion-icon name="add-outline"></ion-icon>Adicionar seção</summary><div><?php foreach (HomePage::TYPES as $type => [$label, $hint, $icon, $limit]): ?><button type="button" data-section-add="<?= $type ?>" data-max="<?= $limit ?>"><ion-icon name="<?= $icon ?>"></ion-icon><span><strong><?= $label ?></strong><small><?= $hint ?></small></span></button><?php endforeach; ?></div></details>
    <details class="home-section home-everywhere"><summary><ion-icon name="globe-outline"></ion-icon><span><strong>Em todas as páginas</strong><small>Faixa do topo, busca, cadastro de e-mails e rodapé</small></span></summary><div class="home-section__body">
        <?= $text('topbar', 'Faixa do topo', 120) ?><?= $text('search', 'Dica do campo de busca', 60) ?><?= $text('newsletter', 'Título do cadastro de e-mails', 80, 'Vazio não mostra o cadastro') ?><?= $text('newsletter_text', 'Texto do cadastro de e-mails', 160) ?>
        <div><p class="cms-label">Fundo do cadastro de e-mails</p><?php $this->insert('components/site/partials/picture', ['id' => 'cadastro-fundo', 'name' => 'picture', 'file' => '', 'value' => $page['picture'], 'src' => $page['picture'] === '' ? '' : Site::picture($page['picture'], 600, 200)]) ?><button class="studio-btn sm" type="button" data-picture-clear="#cadastro-fundo" style="margin-top:8px">Usar só a cor da loja</button></div>
        <?= $text('signature', 'Assinatura no rodapé', 40, 'Vazio não mostra') ?>
    </div></details>
    <details class="home-section home-everywhere"><summary><ion-icon name="time-outline"></ion-icon><span><strong>Versões anteriores</strong><small>Voltar a uma página já publicada</small></span></summary><div class="home-section__body">
        <?php if (!$versions): ?><p class="cms-hint">Ao publicar pela primeira vez, a página de hoje fica guardada aqui.</p><?php else: ?><ul class="loja-list"><?php foreach ($versions as $n => $version): ?><li><span><?= date_fmt($version->updated_at, 'd/m/Y H:i') ?><small><?= $e($n === 0 ? 'Está na loja' : ($version->note ?: ($version->author ? "Publicada por {$version->author}" : 'Publicada'))) ?></small></span><?php if ($n): ?><button class="studio-btn sm" type="button" data-home-action="restore" data-version="<?= (int)$version->id ?>" data-home-confirm="Trazer esta versão para o rascunho? O rascunho atual será trocado.">Trazer</button><?php endif; ?></li><?php endforeach; ?></ul><p class="cms-hint">Ficam as dez últimas.</p><?php endif; ?>
        <button class="studio-btn sm" type="button" data-home-action="default" data-home-confirm="Trazer a página padrão da loja para o rascunho? O rascunho atual será trocado.">Trazer a página padrão</button>
    </div></details>
    <input type="hidden" name="complete" value="1">
</form>
<div class="home-editor__stage">
    <div class="home-stage__bar"><div role="group" aria-label="Tamanho da prévia"><button type="button" data-home-device="desktop" aria-pressed="true"><ion-icon name="desktop-outline"></ion-icon>Computador</button><button type="button" data-home-device="phone" aria-pressed="false"><ion-icon name="phone-portrait-outline"></ion-icon>Celular</button></div><a href="<?= url('/painel/site/inicio/previa') ?>" target="_blank" rel="noopener"><ion-icon name="open-outline"></ion-icon>Abrir a prévia</a></div>
    <div class="home-stage__view" data-home-stage></div>
</div>
</div>
<?php foreach (HomePage::TYPES as $type => $info): ?><template data-section-model="<?= $type ?>"><?php $this->insert('components/site/partials/section', ['s' => ['id' => '__s__', 'type' => $type, 'show' => true] + $blank, 'categories' => $categories]) ?></template><?php endforeach; ?>
<?php $this->insert('components/site/partials/destinations', ['destinations' => $destinations]) ?>
<datalist id="site-produtos"><?php foreach ($products as $product): ?><option value="/produto/<?= $e($product->slug) ?>"><?= $e($product->name) ?></option><?php endforeach; ?></datalist>
