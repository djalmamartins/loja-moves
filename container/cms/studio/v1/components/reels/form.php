<?php
use Source\Services\Shop\Reels;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$folder = dirname(__DIR__, 2) . '/assets';
?>
<link rel="stylesheet" href="<?= themeStudio('/assets/css/reels.css', 'default') . '?v=' . filemtime("{$folder}/css/reels.css") ?>">
<section class="studio-page-header"><div><p class="studio-eyebrow">Loja virtual</p><h1 class="studio-page-title"><?= $reel ? 'Editar vídeo' : 'Novo vídeo' ?></h1></div><a class="studio-btn" href="<?= url('/painel/reels') ?>">Voltar</a></section>
<form class="cms-banner cms-look-form reels-form" action="<?= url('/painel/reel' . ($reel ? "/{$reel->id}" : '')) ?>" method="post" enctype="multipart/form-data" data-reel-form data-upload="<?= url('/painel/reels/envio') ?>" data-max="<?= Reels::MAX_BYTES ?>" data-seconds="<?= Reels::MAX_SECONDS ?>" data-piece="<?= Reels::PIECE ?>"><?= csrf_input() ?><input type="hidden" name="action" value="save"><input type="hidden" name="upload" value="">
    <div>
        <section class="studio-panel"><header><div><h2>Vídeo</h2><p>Em pé, 1080 × 1920 pixels (9:16). MP4 ou MOV em H.264, até 100 MB e 3 minutos. Entre 15 e 40 segundos funciona melhor.</p></div></header><div class="cms-block__body reels-video">
            <div class="reels-stage"><video controls playsinline preload="metadata" data-reel-preview <?= $reel ? 'src="' . $e(Reels::address($reel->video)) . '" data-saved="' . $e(Reels::address($reel->video)) . '"' : 'hidden' ?>></video><p data-reel-none <?= $reel ? 'hidden' : '' ?>>Sem vídeo</p></div>
            <div class="reels-send">
                <label class="studio-btn primary"><input type="file" accept="video/mp4,video/quicktime,.mp4,.m4v,.mov" data-reel-file><ion-icon name="cloud-upload-outline"></ion-icon><span data-reel-pick><?= $reel ? 'Trocar o vídeo' : 'Escolher o vídeo' ?></span></label>
                <div class="reels-progress" data-reel-progress hidden><progress max="100" value="0" aria-label="Envio do vídeo"></progress></div>
                <p class="reels-status" data-reel-status role="status"></p>
                <div class="reels-send__more"><button class="studio-btn sm" type="button" data-reel-resume hidden>Continuar o envio</button><button class="studio-btn sm" type="button" data-reel-cancel hidden>Cancelar o envio</button></div>
                <p class="cms-hint">Se a internet cair, o envio continua de onde parou. Se fechar a página, escolha o mesmo arquivo de novo em até dois dias.</p>
            </div>
        </div></section>
        <section class="studio-panel"><header><div><h2>Na loja</h2></div></header><div class="cms-block__body">
            <label class="studio-field studio-label">Título<input class="studio-input" name="title" maxlength="80" value="<?= $e($reel->title ?? '') ?>" placeholder="Vazio usa o nome do produto"></label>
            <label class="studio-field studio-label">Tema (opcional)<input class="studio-input" name="theme" list="reel-temas" maxlength="24" autocomplete="off" value="<?= $e($reel->theme ?? '') ?>" placeholder="Novidades, Como usar..."></label>
            <?php if (!Store::enabled('reels.themes')): ?><p class="cms-hint">O tema só aparece na loja com as bolinhas ligadas, em Reels, Mais opções.</p><?php endif; ?>
            <label class="studio-field studio-label">Produto que aparece (opcional)<input class="studio-input" name="product" list="reel-produtos" maxlength="255" autocomplete="off" value="<?= $reel && $reel->product_slug ? $e("/produto/{$reel->product_slug}") : '' ?>" placeholder="Escreva o nome e escolha"></label>
            <details class="reels-more" <?= $others ? 'open' : '' ?>><summary>Outros produtos no mesmo vídeo</summary><div><p class="cms-hint">Na tela cheia, o cliente vê a lista de todos. O de cima é o que aparece primeiro.</p><?php for ($n = 0; $n < Reels::PRODUCTS - 1; $n++): ?><input class="studio-input" name="more[]" list="reel-produtos" maxlength="255" autocomplete="off" aria-label="Outro produto <?= $n + 1 ?>" value="<?= isset($others[$n]) ? $e("/produto/{$others[$n]->slug}") : '' ?>" placeholder="Escreva o nome e escolha"><?php endfor; ?></div></details>
            <label class="studio-field studio-label">Situação<select class="studio-select" name="status"><option value="post">Publicado</option><option value="draft" <?= $reel && $reel->status === 'draft' ? 'selected' : '' ?>>Rascunho</option></select></label>
        </div></section>
    </div>
    <div>
        <section class="studio-panel"><header><div><h2>Capa</h2><p>Aparece antes de o vídeo tocar. 1080 × 1920 pixels.</p></div></header><div class="cms-block__body reels-cover"><?php $this->insert('components/site/partials/picture', ['id' => 'reel-capa', 'name' => 'library_cover', 'file' => 'cover', 'value' => '', 'src' => !empty($reel->cover) ? Site::picture($reel->cover, 540, 960) : '']) ?>
            <button class="studio-btn sm" type="button" data-reel-frame disabled><ion-icon name="camera-outline"></ion-icon>Usar o quadro que está no vídeo</button>
            <p class="cms-hint">Ao escolher um vídeo novo, a capa sai de um dos primeiros quadros. Para outro, pare o vídeo no ponto certo e use o botão.</p></div></section>
        <div class="loja-actions"><button class="studio-btn primary" data-reel-save>Salvar vídeo</button><?php if ($reel): ?><button class="studio-btn danger" name="action" value="delete" formnovalidate data-confirm-submit="Excluir este vídeo? O arquivo é apagado.">Excluir</button><?php endif; ?></div>
    </div>
</form>
<datalist id="reel-temas"><?php foreach ($themes as $theme): ?><option value="<?= $e($theme) ?>"><?php endforeach; ?></datalist>
<datalist id="reel-produtos"><?php foreach ($products as $product): ?><option value="/produto/<?= $e($product->slug) ?>"><?= $e($product->name) ?></option><?php endforeach; ?></datalist>
<script src="<?= themeStudio('/assets/js/reels.js', 'default') . '?v=' . filemtime("{$folder}/js/reels.js") ?>" defer></script>
