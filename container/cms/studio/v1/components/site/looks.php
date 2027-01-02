<?php
use Source\Services\Shop\Looks;
use Source\Services\Shop\Site;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$current = $looks[0];
$button = static fn(object $look, string $action, string $label, string $class = '', string $confirm = ''): string => '<form method="post" action="' . url('/painel/site/aparencia') . '">' . csrf_input() . '<input type="hidden" name="look" value="' . (int)$look->id . '"><input type="hidden" name="revision" value="' . $look->revision . '"><button class="studio-btn ' . $class . '" name="action" value="' . $action . '"' . ($confirm ? ' data-confirm-submit="' . htmlspecialchars($confirm) . '"' : '') . '>' . $label . '</button></form>';
$swap = \Source\Services\Sites\Modules::say('Trocar o visual da loja por este?') . ($current->pending ? " As edições não publicadas de \"{$current->name}\" serão descartadas." : '');
$sample = function (object $look) use ($e): void {
    $brand = Looks::brand($look);
    $theme = $brand['theme']; ?>
    <div class="cms-look__sample" aria-hidden="true" style="--p:<?= $e($theme['primary']) ?>;--a:<?= $e($theme['accent']) ?>;--f:<?= $e($theme['footer']) ?>;--r:<?= (int)$theme['radius'] ?>px"><i></i><img src="<?= $e(Site::asset($brand['logo'])) ?>" alt=""><b></b><span></span><span></span><span></span><em></em></div>
<?php };
?>
<section class="studio-page-header"><div><p class="studio-eyebrow"><?= \Source\Services\Sites\Modules::say('Loja virtual') ?></p><h1 class="studio-page-title"><?= \Source\Services\Sites\Modules::say('Visual da loja') ?></h1><p class="studio-page-description">Logo, cores e letras. Monte outros visuais com calma e troque quando quiser.</p></div></section>
<section class="studio-panel"><header><div><h2><?= \Source\Services\Sites\Modules::say('Na loja agora') ?></h2></div></header><div class="cms-look">
    <?php $sample($current) ?>
    <div><h3><?= $e($current->name) ?></h3><p><?= $current->published_at ? 'Publicado em ' . date_fmt($current->published_at, 'd/m/Y H:i') : \Source\Services\Sites\Modules::say('É o visual que a loja já usava') ?></p><?php if ($current->pending): ?><p class="cms-look__pending">Há edições que ainda não foram publicadas.</p><?php endif; ?>
        <div class="cms-look__actions"><a class="studio-btn primary" href="<?= url("/painel/site/aparencia/{$current->id}") ?>">Editar</a><a class="studio-btn" href="<?= url('/') ?>" target="_blank"><?= \Source\Services\Sites\Modules::say('Ver a loja') ?></a><?= $button($current, 'copy', 'Duplicar') ?></div></div>
</div></section>
<section class="studio-panel"><header><div><h2>Guardados</h2><p><?= \Source\Services\Sites\Modules::say('Não aparecem na loja até serem publicados.') ?></p></div></header>
    <?php if (count($looks) === 1): ?><p class="studio-empty">Nenhum visual guardado. <?= \Source\Services\Sites\Modules::say('Duplique o da loja para') ?> testar outras cores sem mudar nada.</p><?php endif; ?>
    <?php foreach (array_slice($looks, 1) as $look): ?><div class="cms-look">
        <?php $sample($look) ?>
        <div><h3><?= $e($look->name) ?></h3><p>Editado em <?= date_fmt($look->updated_at, 'd/m/Y H:i') ?><?= $look->author ? ', por ' . $e($look->author) : '' ?></p>
            <div class="cms-look__actions"><?= $button($look, 'publish', 'Publicar', 'primary', $swap) ?><a class="studio-btn" href="<?= url("/painel/site/aparencia/{$look->id}") ?>">Editar</a><a class="studio-btn" href="<?= url("/painel/site/aparencia/{$look->id}/previa") ?>" target="_blank">Visualizar</a><?= $button($look, 'copy', 'Duplicar') ?><?= $button($look, 'remove', 'Apagar', 'danger', "Apagar \"{$look->name}\"? Não dá para desfazer.") ?></div></div>
    </div><?php endforeach; ?>
</section>
