<header class="page__head"><div><h1>Planos</h1><p>Mudar o preço vale para quem contratar depois. Quem já assina continua pagando o valor que contratou.</p></div></header>
<div class="columns columns--wide">
    <section class="card">
        <?php $gb = static fn(?int $mb): string => $mb === null ? '' : rtrim(rtrim(number_format($mb / 1024, 2, ',', ''), '0'), ','); if (!$plans): ?><p class="empty">Nenhum plano ainda. Crie o primeiro ao lado.</p><?php else: ?>
        <table class="table"><thead><tr><th>Plano</th><th class="nowrap">Por mês</th><th>Limites</th><th>Situação</th><th></th></tr></thead><tbody>
        <?php foreach ($plans as $plan): ?><tr><td><strong><?= $e($plan->name) ?></strong><small><?= $e($plan->description) ?></small></td><td class="nowrap" data-label="Por mês"><?= $money($plan->price) ?></td><td class="nowrap" data-label="Limites"><div><?= implode('<br>', array_map(static fn(string $part): string => $e(ucfirst($part)), explode(', ', \Source\Platform\Models::limits($plan)))) ?><br><?= $plan->ai_products ? number_format((int)$plan->ai_products, 0, ',', '.') . ' textos com IA por mês' : 'Sem textos com IA' ?><br><?= $plan->ai_chats ? number_format((int)$plan->ai_chats, 0, ',', '.') . ' conversas com IA por mês' : 'Sem atendente com IA' ?></div></td><td data-label="Situação"><div><span class="status <?= $plan->active ? 'active' : '' ?>"><?= $plan->active ? 'À venda' : 'Guardado' ?></span><small><?= match ((int)$plan->shops) { 0 => 'Nenhuma loja', 1 => '1 loja', default => (int)$plan->shops . ' lojas' } ?></small></div></td><td class="table__go"><a class="button" href="/planos?editar=<?= (int)$plan->id ?>">Editar</a></td></tr><?php endforeach; ?>
        </tbody></table><?php endif; ?>
    </section>
    <div class="columns__side">
    <form class="card stack" method="post" action="/planos"><?= $csrf ?><input type="hidden" name="plan" value="<?= (int)($edit->id ?? 0) ?>">
        <header class="card__head"><h2><?= $edit ? 'Editar plano' : 'Novo plano' ?></h2></header>
        <label>Nome<input name="name" value="<?= $e($edit->name ?? '') ?>" maxlength="60" required></label>
        <label>Preço por mês (R$)<input name="price" value="<?= $edit ? number_format((float)$edit->price, 2, ',', '.') : '' ?>" inputmode="decimal" placeholder="99,00" required></label>
        <div class="pair"><label>Produtos<input name="max_products" value="<?= $e($edit->max_products ?? '') ?>" inputmode="numeric" maxlength="9" placeholder="Sem limite"></label><label>Pessoas na equipe<input name="max_team" value="<?= $e($edit->max_team ?? '') ?>" inputmode="numeric" maxlength="9" placeholder="Sem limite"></label></div>
        <label>Espaço em disco (GB)<input name="max_space" value="<?= $gb($edit && $edit->max_space !== null ? (int)$edit->max_space : null) ?>" inputmode="decimal" maxlength="8" placeholder="Sem limite" aria-describedby="espaco"><small id="espaco">Fotos, banners, vídeos e outros arquivos que o lojista envia.</small></label>
        <div class="pair"><label>Textos com IA por mês<input name="ai_products" value="<?= (int)($edit->ai_products ?? 0) ?>" inputmode="numeric" maxlength="7"></label><label>Conversas com IA por mês<input name="ai_chats" value="<?= (int)($edit->ai_chats ?? 0) ?>" inputmode="numeric" maxlength="7"></label></div>
        <label>Descrição<input name="description" value="<?= $e($edit->description ?? '') ?>" maxlength="255"></label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= !$edit || $edit->active ? 'checked' : '' ?>>Oferecer para lojas novas</label>
        <div class="actions"><button class="button primary">Salvar plano</button><?php if ($edit): ?><a class="button" href="/planos">Cancelar</a><?php endif; ?></div>
    </form>
    <form class="card stack" method="post" action="/planos"><?= $csrf ?>
        <header class="card__head"><h2>Espaço extra</h2></header>
        <p class="help">O pacote que o lojista contrata quando o espaço do plano acaba. Ele pode levar mais de um, e o valor entra na mensalidade.</p>
        <div class="pair"><label>Tamanho (GB)<input name="pack_space" value="<?= $gb((int)$settings->pack_space) ?>" inputmode="decimal" maxlength="8" required></label><label>Por mês (R$)<input name="pack_price" value="<?= number_format((float)$settings->pack_price, 2, ',', '.') ?>" inputmode="decimal" maxlength="9" required></label></div>
        <div class="actions"><button class="button" name="action" value="pack">Salvar espaço extra</button></div>
    </form>
    </div>
</div>
