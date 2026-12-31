<?php
require __DIR__ . '/parts.php';
$value = static fn(string $field): string => $e($form[$field] ?? '');
$look = $models[$form['model']] ?? null;
$setup = $kind === 'setup';
?>
<section class="wrap ask">
    <div class="ask__text"><h1><?= $setup ? $e($site['planos']['setup_title']) : 'Vamos abrir a sua loja' ?></h1>
        <p class="lead"><?= $setup ? $e($site['planos']['setup_text']) : ($open ? 'O plano anual é combinado com a nossa equipe. Deixe seu contato, e a gente responde.' : 'A criação de lojas pelo site ainda não abriu. Deixe seu contato, e a gente fala com você para começar.') ?></p>
        <?php if ($look): ?><figure class="ask__look"><img src="<?= $e($file($look['cover'])) ?>" alt="" width="960" height="720"><figcaption><strong><?= $e($look['name']) ?></strong><a href="/layouts">Trocar layout</a></figcaption></figure><?php endif; ?></div>
    <form class="sheet" method="post" action="/comecar<?= $setup ? '?assunto=montagem' : '' ?>">
        <?php require __DIR__ . '/form.php'; ?>
        <label>Layout<select name="model"><option value="">Decido depois</option><?php $group = null; foreach ($models as $slug => $model): if ($model['group'] !== $group): echo $group === null ? '' : '</optgroup>', '<optgroup label="' . $e($group = $model['group']) . '">'; endif; ?><option value="<?= $e($slug) ?>" <?= $form['model'] === $slug ? 'selected' : '' ?>><?= $e($model['name']) ?></option><?php endforeach; echo $group === null ? '' : '</optgroup>'; ?></select></label>
        <?php if ($plans): ?><label>Plano<select name="plan"><option value="">Decido depois</option><?php foreach ($plans as $plan): ?><option value="<?= (int)$plan->id ?>" <?= $form['plan'] === (string)$plan->id ? 'selected' : '' ?>><?= $e($plan->name) ?>, R$ <?= $short($plan->price) ?> por mês</option><?php endforeach; ?></select></label><?php endif; ?>
        <?php if ($site['planos']['annual_discount']): ?><label>Pagamento<select name="period"><option value="">Mensal</option><option value="anual" <?= $form['period'] === 'anual' ? 'selected' : '' ?>>Anual, <?= (int)$site['planos']['annual_discount'] ?>% menos</option></select></label><?php endif; ?>
        <label>O que você vende? <em>opcional</em><textarea name="message" rows="3" maxlength="900"><?= $value('message') ?></textarea></label>
        <button class="button primary big">Enviar</button>
        <p class="small">Usamos estes dados só para falar com você sobre a loja.<?php if ($settings->privacy_url): ?> <a href="<?= $e($settings->privacy_url) ?>">Política de privacidade</a><?php endif; ?></p>
    </form>
</section>
