<?php
use Source\Platform\Content;

require __DIR__ . '/site-tabs.php';
// Depois de um erro, vale o que a pessoa tinha escrito.
$now = static fn(string $name): string => (string)(is_string($draft[$name] ?? null) ? $draft[$name] : (is_array($values[$name] ?? '') ? implode("\n", $values[$name]) : ($values[$name] ?? '')));
$input = static function (string $type, string $name, string $value, int $limit, string $more = '') use ($e): string {
    return $type === 'area' ? "<textarea name=\"{$name}\" rows=\"2\" maxlength=\"{$limit}\" {$more}>" . $e($value) . '</textarea>'
        : '<input ' . (['url' => 'type="url" placeholder="https://"', 'email' => 'type="email"', 'phone' => 'inputmode="tel"', 'number' => 'inputmode="numeric"'][$type] ?? '') . " name=\"{$name}\" value=\"" . $e($value) . '"' . ($type === 'number' ? ' maxlength="3"' : " maxlength=\"{$limit}\"") . " {$more}>";
};
/** Linha de uma lista. Sem valores, é o modelo que o botão Acrescentar copia. */
$row = static function (string $name, array $columns, array $line) use ($e, $input): string {
    $html = '<li class="rows__item"><div class="rows__fields">';
    foreach ($columns as $column => [$type, $label, $limit]) {
        $value = (string)($line[$column] ?? '');
        if ($type === 'image') {
            $src = $value !== '' ? Content::image($value) : '';
            $html .= '<div class="rows__image">' . ($src ? '<img src="' . $e($src) . '" alt="" width="160" height="101">' : '<span>Sem imagem</span>') . "<input type=\"hidden\" name=\"{$name}-{$column}[]\" value=\"" . $e($value) . "\"><label>{$label}<input type=\"file\" name=\"{$name}-{$column}-file[]\" accept=\"image/png,image/jpeg,image/webp\"></label></div>";
        } else {
            $html .= '<label class="' . ($type === 'area' ? 'wide' : '') . "\">{$label}" . $input($type, "{$name}-{$column}[]", $value, $limit) . '</label>';
        }
    }
    return $html . '</div><div class="rows__tools"><button class="button" type="button" data-up aria-label="Subir">↑</button><button class="button" type="button" data-down aria-label="Descer">↓</button><button class="button danger" type="button" data-remove>Tirar</button></div></li>';
};
?>
<?php if ($error): ?><p class="notice error" role="alert"><?= $e($error) ?></p><?php endif; ?>
<form class="card stack editor" method="post" action="/site/<?= $tab ?>" enctype="multipart/form-data" data-editor><?= $csrf ?>
    <?php foreach (Content::TABS[$tab][2] as $name => $field): [$type, $label, $limit] = $field; $help = $type === 'rows' ? $field[3] : ($field[3] ?? ''); ?>
    <?php if ($type === 'check'): $on = $draft ? isset($draft[$name]) : (bool)$values[$name]; ?><label class="check"><input type="checkbox" name="<?= $name ?>" value="1" <?= $on ? 'checked' : '' ?>><?= $label ?></label>
    <?php elseif ($type === 'rows'):
        $first = array_key_first($limit);
        $lines = $values[$name];
        if ($draft) {
            $lines = [];
            foreach (array_keys((array)($draft["{$name}-{$first}"] ?? [])) as $i) {
                $lines[] = array_map(static fn(string $column): string => is_string($cell = ((array)($draft["{$name}-{$column}"] ?? []))[$i] ?? '') ? $cell : '', array_combine(array_keys($limit), array_keys($limit)));
            }
        } ?>
    <fieldset class="rows" data-rows data-most="<?= (int)$field[4] ?>"><legend><?= $label ?></legend><p class="help"><?= $help ?></p>
        <ul><?php foreach ($lines as $line): echo $row($name, $limit, $line); endforeach; ?></ul>
        <template><?= $row($name, $limit, []) ?></template><button class="button" type="button" data-add>Acrescentar</button></fieldset>
    <?php elseif ($type === 'models'): $picked = $draft ? (array)($draft[$name] ?? []) : $values[$name]; $group = null; ?>
    <fieldset class="rows"><legend><?= $label ?></legend><p class="help"><?= $name === 'featured' ? 'Os marcados aparecem na página inicial.' : 'Os marcados não aparecem no site. Quem já usa o layout continua com ele.' ?></p>
        <div class="picks"><?php foreach ($models as $slug => $model): if ($model['group'] !== $group): echo '<h3>' . $e($group = $model['group']) . '</h3>'; endif; ?><label class="check"><input type="checkbox" name="<?= $name ?>[]" value="<?= $e($slug) ?>" <?= in_array($slug, $picked, true) ? 'checked' : '' ?>><?= $e($model['name']) ?></label><?php endforeach; ?></div></fieldset>
    <?php elseif ($type === 'status'): $set = $draft ? (array)($draft[$name] ?? []) : $values[$name]; ?>
    <fieldset class="rows"><legend><?= $label ?></legend><p class="help">Passe para Disponível só depois de testar com uma conta de verdade.</p>
        <ul class="list list--set"><?php foreach (Content::integrations() as $slug => $item): ?><li><span><?= $e($item['name']) ?><small><?= $e($item['type']) ?></small></span><select name="<?= $name ?>[<?= $e($slug) ?>]" aria-label="Situação de <?= $e($item['name']) ?>"><?php foreach (Content::STATUS as $key => $text): ?><option value="<?= $key ?>" <?= ($set[$slug] ?? $item['status']) === $key ? 'selected' : '' ?>><?= $text ?></option><?php endforeach; ?></select></li><?php endforeach; ?></ul></fieldset>
    <?php elseif ($type === 'plan'): ?><label><?= $label ?><select name="<?= $name ?>"><option value="">O do meio</option><option value="nenhum" <?= $now($name) === 'nenhum' ? 'selected' : '' ?>>Nenhum</option><?php foreach ($plans as $plan): ?><option value="<?= (int)$plan->id ?>" <?= $now($name) === (string)$plan->id ? 'selected' : '' ?>><?= $e($plan->name) ?></option><?php endforeach; ?></select><small>Nomes, preços e limites mudam em <a href="/planos">Planos</a>.</small></label>
    <?php elseif ($type === 'lines'): ?><label><?= $label ?><textarea name="<?= $name ?>" rows="<?= min(12, max(4, substr_count($now($name), "\n") + 2)) ?>"><?= $e($now($name)) ?></textarea><small><?= $help ?></small></label>
    <?php else: ?><label><?= $label ?><?= $input($type, $name, $now($name), $limit) ?><?php if ($help): ?><small><?= $help ?></small><?php endif; ?></label><?php endif; ?>
    <?php endforeach; ?>
    <div class="actions editor__save"><button class="button primary">Salvar no site</button></div>
</form>
