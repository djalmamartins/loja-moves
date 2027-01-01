<?php
require __DIR__ . '/parts.php';
$count = static fn(mixed $limit): string => $limit === null ? 'Sem limite' : number_format((int)$limit, 0, ',', '.');
// "Qual plano escolher?": o mais barato em que a loja cabe.
$asked = array_map(static fn(string $key): ?int => ctype_digit((string)($_GET[$key] ?? '')) ? min(9999999, (int)$_GET[$key]) : null, ['products' => 'produtos', 'team' => 'pessoas']);
$fit = null;
if ($asked['products'] !== null && $asked['team'] !== null) {
    foreach ($plans as $plan) {
        if (($plan->max_products === null || $plan->max_products >= $asked['products']) && ($plan->max_team === null || $plan->max_team >= $asked['team'])) {
            $fit = $plan;
            break;
        }
    }
}
?>
<header class="intro wrap"><h1><?= $e($site['planos']['title']) ?></h1><p class="lead"><?= $e($site['planos']['text']) ?></p></header>
<?php if (!$plans): ?><section class="wrap none"><h2>Os planos estão sendo preparados</h2><p>Deixe seu contato, e a gente avisa.</p><a class="button primary" href="/comecar">Deixar meu contato</a></section><?php else: ?>
<section class="wrap"><?php $cards(); ?></section>
<?php if ($site['planos']['common']): ?><section class="wrap common"><h2>Todos os planos têm</h2><ul><?php foreach ($site['planos']['common'] as $line): ?><li><?= $tick ?><?= $e($line) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
<?php if ($site['planos']['setup_on']): ?><section class="wrap callout"><div><h2><?= $e($site['planos']['setup_title']) ?></h2><p><?= $e($site['planos']['setup_text']) ?></p></div><div class="actions"><a class="button primary" href="/comecar?assunto=montagem"><?= $e($site['planos']['setup_button']) ?></a></div></section><?php endif; ?>
<section class="band wrap" id="qual">
    <div class="which"><form method="get" action="/planos#qual"><h2>Qual plano escolher?</h2>
        <label>Quantos produtos você vai cadastrar?<input name="produtos" type="number" min="0" max="9999999" inputmode="numeric" value="<?= $asked['products'] ?>" required></label>
        <label>Quantas pessoas vão usar o painel?<input name="pessoas" type="number" min="1" max="9999999" inputmode="numeric" value="<?= $asked['team'] ?>" required></label>
        <button class="button primary">Ver o plano</button></form>
        <div class="which__answer"><?php if ($fit): ?><p>A sua loja cabe no</p><strong><?= $e($fit->name) ?></strong><p>R$ <?= $short($fit->price) ?> por mês. <?= $e(\Source\Platform\Models::limits($fit)) ?>.</p><a class="button light" href="<?= $start(['plano' => $fit->id]) ?>">Escolher <?= $e($fit->name) ?></a>
            <?php elseif ($asked['products'] !== null && $asked['team'] !== null): ?><strong>Vamos conversar</strong><p>A sua loja é maior do que os planos daqui. Conte como ela funciona, e a gente responde.</p><a class="button light" href="/comecar">Deixar meu contato</a>
            <?php else: ?><strong>Duas respostas bastam</strong><p>Os planos mudam no número de produtos, de pessoas e no espaço para fotos e vídeos. Dá para passar para outro depois.</p><?php endif; ?></div></div>
</section>
<section class="band wrap compare" id="comparar">
    <header class="head head--row"><h2>Compare os planos</h2><fieldset class="switch"><legend class="hide">O que mostrar</legend><label><input type="radio" name="comparar" checked>Só as diferenças</label><label><input type="radio" name="comparar" data-all>Tudo</label></fieldset></header>
    <div class="compare__box"><table><thead><tr><th scope="col">O que tem</th><?php foreach ($plans as $plan): ?><th scope="col"><?= $e($plan->name) ?></th><?php endforeach; ?></tr></thead><tbody>
        <tr><th scope="row">Por mês</th><?php foreach ($plans as $plan): ?><td>R$ <?= $short($plan->price) ?></td><?php endforeach; ?></tr>
        <tr><th scope="row">Produtos</th><?php foreach ($plans as $plan): ?><td><?= $count($plan->max_products) ?></td><?php endforeach; ?></tr>
        <tr><th scope="row">Pessoas no painel</th><?php foreach ($plans as $plan): ?><td><?= $count($plan->max_team) ?></td><?php endforeach; ?></tr>
        <tr><th scope="row">Espaço para fotos e vídeos</th><?php foreach ($plans as $plan): ?><td><?= $plan->max_space === null ? 'Sem limite' : \Source\Platform\Disk::space((int)$plan->max_space) ?></td><?php endforeach; ?></tr>
        <?php foreach ($site['planos']['common'] as $line): ?><tr class="same"><th scope="row"><?= $e($line) ?></th><?php foreach ($plans as $plan): ?><td><?= $tick ?><span class="hide">Sim</span></td><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php endif; ?>
<?php $questions(); ?>
