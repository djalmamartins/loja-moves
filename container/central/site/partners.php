<?php require __DIR__ . '/parts.php'; $value = static fn(string $field): string => $e($form[$field] ?? ''); ?>
<section class="wrap ask">
    <div class="ask__text"><h1><?= $e($site['parceiros']['title']) ?></h1><p class="lead"><?= nl2br($e($site['parceiros']['text'])) ?></p></div>
    <form class="sheet" method="post" action="/parceiros">
        <?php require __DIR__ . '/form.php'; ?>
        <?php if ($site['parceiros']['ways']): ?><label>Como quer trabalhar com a gente?<select name="way"><?php foreach ($site['parceiros']['ways'] as $way): ?><option <?= ($form['way'] ?? '') === $way ? 'selected' : '' ?>><?= $e($way) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <label>Conte mais <em>opcional</em><textarea name="message" rows="4" maxlength="900"><?= $value('message') ?></textarea></label>
        <button class="button primary big">Enviar</button>
        <p class="small">Usamos estes dados só para responder sobre a parceria.<?php if ($settings->privacy_url): ?> <a href="<?= $e($settings->privacy_url) ?>">Política de privacidade</a><?php endif; ?></p>
    </form>
</section>
