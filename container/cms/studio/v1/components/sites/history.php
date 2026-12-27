<?php
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

$this->layout('layouts/studio');
$verbs = ['create' => 'Criou', 'update' => 'Mudou', 'delete' => 'Apagou', 'login' => 'Entrou', 'logout' => 'Saiu'];
$names = ['pages' => 'uma página', 'posts' => 'um artigo', 'slides' => 'um destaque', 'faq_questions' => 'uma pergunta', 'users' => 'um usuário', 'settings' => 'as configurações', 'sites' => 'um site', 'site_modules' => 'os módulos de um site', 'site_content' => 'a página inicial, os menus ou a aparência', 'categories' => 'uma categoria', 'access_user_roles' => 'as permissões de um usuário'];
$groups = ['shop_' => 'a loja', 'mn_' => 'o Meu Negócio', 'mc_' => 'o Meu Comercial', 'mr_' => 'o Meu RH'];
$what = static function (object $row) use ($names, $groups): string {
    if (isset($names[$row->entity])) return $names[$row->entity];
    foreach ($groups as $prefix => $name) if (str_starts_with($row->entity, $prefix)) return "um registro d{$name}";
    return $row->entity;
};
$title = static function (object $row): string {
    $changes = json_decode((string)$row->context_json, true)['changes'] ?? [];
    if (isset($changes['modulos'])) {
        $list = static fn(string $when): array => array_filter(explode(', ', (string)($changes['modulos'][$when] ?? '')));
        $say = static fn(array $slugs): string => implode(', ', array_map(static fn(string $slug): string => Modules::get($slug)['nome'] ?? $slug, $slugs));
        $on = array_diff($list('after'), $list('before'));
        $off = array_diff($list('before'), $list('after'));
        $site = Sites::find((int)($row->entity_id ?? 0))->name ?? 'Site excluído';
        return $site . ': ' . implode('; ', array_filter([$on ? 'ligou ' . $say($on) : '', $off ? 'desligou ' . $say($off) : '']));
    }
    foreach (['title', 'name', 'question'] as $key) if (isset($changes[$key])) return (string)($changes[$key]['after'] ?? $changes[$key]['before'] ?? '');
    return '';
};
?>
<section class="studio-page-header"><div><h1 class="studio-page-title">Histórico</h1><p class="studio-page-description">Quem mudou o quê, e quando. Vale para todos os sites do painel.</p></div></section>
<section class="studio-panel studio-content-list"><div class="studio-table-wrap"><table class="studio-table studio-content-table"><thead><tr><th>O que mudou</th><th>Quem</th><th>Quando</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="3"><div class="studio-empty">Nada mudou ainda.</div></td></tr><?php endif; ?>
<?php foreach ($rows as $row): ?><tr><td><strong><?= htmlspecialchars(($verbs[$row->action] ?? ucfirst($row->action)) . ' ' . $what($row)) ?></strong><small><?= htmlspecialchars(mb_strimwidth($title($row), 0, 120, '...')) ?></small></td><td><?= htmlspecialchars($row->person ?? 'O sistema') ?></td><td><?= date_fmt($row->created_at, 'd/m/Y H:i') ?></td></tr><?php endforeach; ?>
</tbody></table></div><footer class="studio-content-list-footer"><?= $paginator ?></footer></section>
