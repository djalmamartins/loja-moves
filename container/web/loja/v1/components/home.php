<?php
// A página inicial e as landing pages. $landing traz os dados da landing page, ou null na inicial.
$this->layout('layouts/loja');
$landing ??= null;
$e = static fn($v): string => htmlspecialchars((string)$v);
$lines = static fn(string $text): string => implode('<br>', array_map(static fn(string $line): string => '<span>' . htmlspecialchars($line) . '</span>', explode(' / ', $text)));
?>
<?php $covered = $landing ? (bool)array_filter(array_column($sections, 'slide')) : $slides && in_array('hero', array_column($sections, 'type'), true);
if (!$covered): ?><h1 class="visually-hidden"><?= $e($landing ? $landing['title'] : CONF_SITE_NAME) ?></h1><?php endif; ?>
<?php foreach ($sections as $s): if ($preview) ob_start();
// A vitrine é de cada layout; o botão Comprar e o do fim entram em volta dela.
$around = $s['type'] === 'products' && $s['items'] && (!empty($s['buy']) || ($s['button'] ?? '') !== '');
if ($around) ob_start();
$this->insert("components/home/{$s['type']}", ['s' => $s, 'slides' => $slides, 'e' => $e, 'lines' => $lines]);
if ($around) { $html = ob_get_clean(); $this->insert('components/partials/quick-shelf', ['s' => $s, 'html' => $html, 'e' => $e]); }
if ($preview): $html = trim((string)ob_get_clean()); ?><div data-section="<?= $e($s['id']) ?>" style="display:contents"><?= $html !== '' ? $html : '<p class="wrap" style="margin-block:24px;padding:28px;border:2px dashed var(--line);color:var(--muted);text-align:center">' . $e(\Source\Services\Shop\HomePage::TYPES[$s['type']][0]) . ': ainda sem nada para mostrar. O cliente não vê esta caixa.</p>' ?></div><?php endif; endforeach; ?>
<?php if ($empty && \Source\Services\Sites\Modules::on('produtos')): ?><section class="wrap section empty"><h2>A loja está sendo montada</h2><p>Os primeiros produtos chegam em breve.</p></section><?php endif; ?>
<?php if (!$landing): ?><script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => CONF_SITE_NAME, 'url' => url('/')] + (\Source\Services\Sites\Modules::on('produtos') ? ['potentialAction' => ['@type' => 'SearchAction', 'target' => url('/loja') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string']] : []), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif; ?>
