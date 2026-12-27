<?php
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Landings;
use Source\Services\Shop\Picks;
use Source\Services\Shop\Site;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$text = static fn(string $key, string $label, int $limit, string $hint = ''): string => '<label class="studio-field studio-label">' . $label . '<input class="studio-input" name="texts[' . $key . ']" maxlength="' . $limit . '" value="' . $e($page['texts'][$key]) . '" placeholder="' . $hint . '"></label>';
$types = HomePage::types((bool)$landing);
$online = $landing && $landing->state === 'on';
// Campos vazios de cada tipo, para o modelo de uma seção nova.
$blank = ['eyebrow' => '', 'title' => '', 'text' => '', 'button' => '', 'link' => '', 'source' => 'latest', 'count' => 5, 'categories' => [], 'items' => [], 'image' => '', 'image_mobile' => '', 'position' => 'left', 'show_text' => true, 'wheel' => 0, 'done' => '', 'ask_name' => false, 'picks' => [], 'buy' => false, 'option' => ''];
?>
<link rel="stylesheet" href="<?= themeStudio('/assets/css/reels.css', 'default') . '?v=' . filemtime(dirname(__DIR__, 2) . '/assets/css/reels.css') ?>">
<section class="studio-page-header"><div><p class="studio-eyebrow"><?= \Source\Services\Sites\Modules::say('Loja virtual') ?></p><h1 class="studio-page-title"><?= $landing ? $e($landing->name) : 'Página inicial' ?></h1><p class="studio-page-description" data-home-status role="status"><?= $draft ? 'Rascunho de ' . date_fmt($draft->updated_at, 'd/m/Y H:i') . ($draft->author ? ', por ' . $e($draft->author) : '') . ($landing && !$online ? '. A página não está no ar.' : \Source\Services\Sites\Modules::say('. A loja ainda não mudou.')) : ($landing && !$online ? 'Esta página está fora do ar.' : \Source\Services\Sites\Modules::say('O editor mostra o que está na loja agora.')) ?></p></div>
    <div class="studio-page-actions"><?php if ($landing): ?><a class="studio-btn" href="<?= url($online ? Landings::PATH . $landing->slug : '/painel/site/landing-pages') ?>"<?= $online ? ' target="_blank"' : '' ?>><?= $online ? \Source\Services\Sites\Modules::say('Abrir na loja') : 'Voltar' ?></a><?php endif; ?><?php if (!$landing || $landing->slug !== null): ?><button class="studio-btn" type="button" data-home-action="discard" data-home-confirm="Descartar o rascunho e voltar ao que foi publicado?" data-needs-draft <?= $draft ? '' : 'disabled' ?>>Descartar</button><?php endif; ?><button class="studio-btn primary" type="button" data-home-action="publish" data-needs-draft <?= $draft ? '' : 'disabled' ?>><?= \Source\Services\Sites\Modules::say('Publicar na loja') ?></button></div></section>
<p class="loja-note" data-home-problems <?= $problems ? '' : 'hidden' ?>>Antes de publicar: <span><?= $e($problems[0] ?? '') ?></span></p>
<div class="home-editor" data-home-editor data-view="edit" data-preview="<?= url("{$base}/previa") ?>" data-preview-title="<?= $landing ? 'Prévia da landing page' : 'Prévia da página inicial' ?>">
<div class="home-tabs" role="group" aria-label="Editar ou ver"><button type="button" data-home-view="edit" aria-pressed="true">Editar</button><button type="button" data-home-view="see" aria-pressed="false"><?= \Source\Services\Sites\Modules::say('Ver a loja') ?></button></div>
<form class="home-editor__panel" method="post" action="<?= url($base) ?>" autocomplete="off"><?= csrf_input() ?><input type="hidden" name="revision" value="<?= (int)($draft->revision ?? 0) ?>">
    <?php if ($landing): ?><details class="home-section home-everywhere" <?= $landing->slug === null ? 'open' : '' ?>><summary><ion-icon name="link-outline"></ion-icon><span><strong>Dados da página</strong><small>Título, endereço e topo</small></span></summary><div class="home-section__body">
        <label class="studio-field studio-label">Título<input class="studio-input" name="meta[title]" maxlength="80" value="<?= $e($page['meta']['title']) ?>"><small>Aparece na aba do navegador e nos buscadores.</small></label>
        <label class="studio-field studio-label">Endereço<input class="studio-input" name="meta[slug]" maxlength="80" value="<?= $e($page['meta']['slug']) ?>" placeholder="Vazio usa o título"><small><?= $e(url(Landings::PATH)) ?><b data-slug><?= $e($page['meta']['slug']) ?></b><?= $landing->slug !== null ? '. Ao trocar, o endereço antigo leva para o novo.' : '' ?></small></label>
        <label class="studio-field studio-label">Descrição para buscadores<textarea class="studio-input" name="meta[description]" rows="3" maxlength="160"><?= $e($page['meta']['description']) ?></textarea></label>
        <label class="studio-check"><input type="checkbox" name="meta[bare]" value="1" <?= $page['meta']['bare'] ? 'checked' : '' ?>><span>Topo só com o logo e o carrinho<small>Sem menu, busca, cadastro de e-mails e colunas do rodapé. O cliente fica na oferta.</small></span></label>
    </div></details><?php endif; ?>
    <ol class="home-sections" data-rows data-limit="<?= HomePage::LIMIT ?>" data-home-sections><?php foreach ($page['sections'] as $s) $this->insert('components/site/partials/section', ['s' => $s, 'categories' => $categories]); ?></ol>
    <details class="home-add" data-home-add><summary class="studio-btn"><ion-icon name="add-outline"></ion-icon>Adicionar seção</summary><div><?php foreach ($types as $type => [$label, $hint, $icon, $limit]): ?><button type="button" data-section-add="<?= $type ?>" data-max="<?= $limit ?>"><ion-icon name="<?= $icon ?>"></ion-icon><span><strong><?= $label ?></strong><small><?= $hint ?></small></span></button><?php endforeach; ?></div></details>
    <?php if (!$landing): ?><details class="home-section home-everywhere"><summary><ion-icon name="globe-outline"></ion-icon><span><strong>Em todas as páginas</strong><small>Faixa do topo, busca, cadastro de e-mails e rodapé</small></span></summary><div class="home-section__body">
        <?= $text('topbar', 'Faixa do topo', 120) ?><?= $text('search', 'Dica do campo de busca', 60) ?><?= $text('newsletter', 'Título do cadastro de e-mails', 80, 'Vazio não mostra o cadastro') ?><?= $text('newsletter_text', 'Texto do cadastro de e-mails', 160) ?>
        <div><p class="cms-label">Fundo do cadastro de e-mails</p><?php $this->insert('components/site/partials/picture', ['id' => 'cadastro-fundo', 'name' => 'picture', 'file' => '', 'value' => $page['picture'], 'src' => $page['picture'] === '' ? '' : Site::picture($page['picture'], 600, 200)]) ?><button class="studio-btn sm" type="button" data-picture-clear="#cadastro-fundo" style="margin-top:8px">Usar só a cor da loja</button></div>
        <?= $text('signature', 'Assinatura no rodapé', 40, 'Vazio não mostra') ?>
    </div></details><?php endif; ?>
    <details class="home-section home-everywhere"><summary><ion-icon name="time-outline"></ion-icon><span><strong>Versões anteriores</strong><small>Voltar a uma página já publicada</small></span></summary><div class="home-section__body">
        <?php if (!$versions): ?><p class="cms-hint"><?= $landing ? 'As publicações desta página ficam guardadas aqui.' : 'Ao publicar pela primeira vez, a página de hoje fica guardada aqui.' ?></p><?php else: ?><ul class="loja-list"><?php foreach ($versions as $n => $version): ?><li><span><?= date_fmt($version->updated_at, 'd/m/Y H:i') ?><small><?= $e($n === 0 ? ($landing && !$online ? 'A última publicada' : 'Está na loja') : ($version->note ?: ($version->author ? "Publicada por {$version->author}" : 'Publicada'))) ?></small></span><?php if ($n): ?><button class="studio-btn sm" type="button" data-home-action="restore" data-version="<?= (int)$version->id ?>" data-home-confirm="Trazer esta versão para o rascunho? O rascunho atual será trocado.">Trazer</button><?php endif; ?></li><?php endforeach; ?></ul><p class="cms-hint">Ficam as dez últimas.</p><?php endif; ?>
        <?php if (!$landing): ?><button class="studio-btn sm" type="button" data-home-action="default" data-home-confirm="Trazer a página padrão da loja para o rascunho? O rascunho atual será trocado.">Trazer a página padrão</button><?php endif; ?>
    </div></details>
    <input type="hidden" name="complete" value="1">
</form>
<div class="home-editor__stage">
    <div class="home-stage__bar"><div role="group" aria-label="Tamanho da prévia"><button type="button" data-home-device="desktop" aria-pressed="true"><ion-icon name="desktop-outline"></ion-icon>Computador</button><button type="button" data-home-device="phone" aria-pressed="false"><ion-icon name="phone-portrait-outline"></ion-icon>Celular</button></div><a href="<?= url("{$base}/previa") ?>" target="_blank" rel="noopener"><ion-icon name="open-outline"></ion-icon>Abrir a prévia</a></div>
    <div class="home-stage__view" data-home-stage></div>
</div>
</div>
<?php foreach ($types as $type => $info): ?><template data-section-model="<?= $type ?>"><?php $this->insert('components/site/partials/section', ['s' => ['id' => '__s__', 'type' => $type, 'show' => true] + $blank, 'categories' => $categories]) ?></template><?php endforeach; ?>
<?php $this->insert('components/site/partials/destinations', ['destinations' => $destinations]) ?>
<datalist id="site-produtos"><?php foreach ($products as $product): ?><option value="/produto/<?= $e($product->slug) ?>"><?= $e($product->name) ?></option><?php endforeach; ?></datalist>
<datalist id="site-pecas"><?php foreach (Picks::choices() as $link => $name): ?><option value="<?= $e($link) ?>"><?= $e($name) ?></option><?php endforeach; ?></datalist>
