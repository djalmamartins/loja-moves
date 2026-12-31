<?php
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Channels;
use Source\Services\Shop\Money;

$this->layout('layouts/studio');
$e = static fn($v): string => htmlspecialchars((string)$v);
$labels = ['active' => 'No ar', 'paused' => 'Pausado', 'pending' => 'Na fila', 'error' => 'Recusado'];
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Marketplaces</p><h1 class="studio-page-title">Mercado Livre</h1><p class="studio-page-description">Cada variação vira um anúncio. O estoque é o mesmo da loja e as vendas entram em Pedidos.</p></div></section>
<?php if (!$connected): ?><p class="loja-note">A conta ainda não está conectada. Cadastre o aplicativo em <a href="<?= url('/painel/loja/integracoes#mercadolivre') ?>">Integrações</a> para publicar.</p><?php endif; ?>
<section class="studio-panel"><div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Variação</th><th>Na loja</th><th>Estoque</th><th>Anúncio</th><th>Publicar</th></tr></thead><tbody>
    <?php if (!$variants): ?><tr><td colspan="5"><div class="studio-empty">Coloque produtos à venda para anunciar.</div></td></tr><?php endif; ?>
    <?php foreach ($variants as $item): $price = Money::cents($item->price); ?><tr>
        <td><strong><?= $e($item->name) ?></strong><small><?= $e(trim(Catalog::optionsLabel($item->options_json) . ' · ' . $item->sku, ' ·')) ?></small></td><td><?= Money::format($price) ?></td><td><?= max(0, (int)$item->available) ?></td>
        <td><?php if ($item->status): ?><span class="loja-status <?= $item->status ?>"><?= $labels[$item->status] ?></span><?php if ($item->permalink): ?><small><a href="<?= $e($item->permalink) ?>" target="_blank" rel="noopener">Ver anúncio</a></small><?php endif; ?><?php if ($item->error): ?><small><?= $e($item->error) ?></small><?php endif; ?><?php else: ?>Não anunciado<?php endif; ?></td>
        <td><details class="loja-details"><summary><?= $item->external_id ? 'Mudar preço' : 'Preparar anúncio' ?></summary><form class="loja-gap" style="margin-top:10px;min-width:260px" method="post" action="<?= url('/painel/loja/canais') ?>"><?= csrf_input() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="variant_id" value="<?= $item->id ?>">
            <label class="studio-field studio-label">Preço no Mercado Livre (R$)<input class="studio-input" name="price" value="<?= number_format(($item->channel_price ? Money::cents($item->channel_price) : Channels::suggestedPrice($price, 'mercadolivre')) / 100, 2, ',', '.') ?>"></label>
            <label class="studio-field studio-label">Categoria<input class="studio-input" name="external_category" value="<?= $e($item->external_category) ?>" placeholder="MLB31447"></label><button class="studio-btn sm" type="button" data-suggest="<?= $e($item->name) ?>">Sugerir categoria</button><p class="loja-help" data-suggested></p>
            <label class="studio-field studio-label">Tipo<select class="studio-select" name="listing_type"><option value="gold_special">Clássico</option><option value="gold_pro" <?= $item->listing_type === 'gold_pro' ? 'selected' : '' ?>>Premium</option></select></label>
            <label class="studio-field studio-label">Atributos extras<textarea class="studio-input" name="attributes" rows="3" placeholder="GENDER=Unissex&#10;SIZE_GRID_ID=123"><?php foreach (json_decode((string)$item->attributes_json, true) ?: [] as $key => $value) echo $e("{$key}={$value}\n"); ?></textarea></label>
            <button class="studio-btn primary" <?= $connected ? '' : 'disabled' ?>><?= $item->external_id ? 'Atualizar anúncio' : 'Publicar' ?></button></form></details></td></tr><?php endforeach; ?>
    </tbody></table></div><p class="loja-help">Roupas e calçados exigem a guia de tamanhos do Mercado Livre: informe o código dela em SIZE_GRID_ID.</p></section>
<?php $this->start('scripts') ?><script>
document.querySelectorAll('[data-suggest]').forEach(button => button.addEventListener('click', async () => {
    const form = button.closest('form'), note = form.querySelector('[data-suggested]'), body = new FormData();
    body.set('csrf', form.csrf.value); body.set('action', 'suggest'); body.set('title', button.dataset.suggest);
    note.textContent = 'Consultando...';
    try {
        const data = await (await fetch(form.action, { method: 'POST', body })).json();
        if (data.id) { form.external_category.value = data.id; note.textContent = data.name; } else note.innerHTML = data.message || 'Sem sugestão.';
    } catch { note.textContent = 'Não foi possível consultar agora.'; }
}));
</script><?php $this->stop() ?>
