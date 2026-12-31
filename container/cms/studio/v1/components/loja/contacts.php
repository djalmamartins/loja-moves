<?php
use Source\Services\Shop\Contacts;

$this->layout('layouts/studio');
$e = static fn(mixed $value): string => htmlspecialchars((string)$value);
$page = url('/painel/loja/novidades');
$used = array_filter($filters);
$options = static function (array $list, string $chosen) use ($e): string {
    $html = '';
    foreach ($list as $value => $label) {
        $html .= "<option value=\"{$value}\"" . ($chosen === $value ? ' selected' : '') . ">{$e($label)}</option>";
    }
    return $html;
};
$file = static fn(array $with): string => $e(url('/painel/loja/novidades/lista.csv') . '?' . http_build_query($with));
$action = static fn(object $c, string $name, string $label, string $icon, string $confirm): string => '<form method="post" action="' . $page . '">' . csrf_input() . '<input type="hidden" name="contact_id" value="' . (int)$c->id . '"><button name="action" value="' . $name . '" title="' . $label . '" aria-label="' . $label . ' ' . $e($c->email) . '" data-confirm-submit="' . $e($confirm) . '"><ion-icon name="' . $icon . '"></ion-icon></button></form>';
?>
<section class="studio-page-header"><div><p class="studio-eyebrow">Marketing</p><h1 class="studio-page-title">Contatos</h1><p class="studio-page-description">Quem deixou o e-mail na loja. Só recebe campanha quem autorizou.</p></div></section>
<form class="studio-panel loja-gap ajax_off" method="get" action="<?= $page ?>">
    <div class="loja-filters contact-filters">
        <label>Buscar<input class="studio-input" type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="E-mail ou nome"></label>
        <label>Autorização<select class="studio-select" name="situacao"><option value="">Todas</option><?= $options(Contacts::SITUATIONS, $filters['situacao']) ?></select></label>
        <label>Origem<select class="studio-select" name="origem"><option value="">Todas</option><?= $options(Contacts::ORIGINS, $filters['origem']) ?></select></label>
        <label>Prêmio<select class="studio-select" name="premio"><option value="">Todos</option><?= $options(Contacts::PRIZES, $filters['premio']) ?></select></label>
        <div class="loja-actions"><button class="studio-btn primary">Filtrar</button><?php if ($used): ?><a class="studio-btn" href="<?= $page ?>">Limpar</a><?php endif; ?></div>
    </div>
</form>
<section class="studio-panel"><header class="studio-panel-header"><div><h2 class="studio-panel-title"><?= (int)$totals->contacts === 1 ? '1 contato' : (int)$totals->contacts . ' contatos' ?></h2><p class="loja-help"><?= (int)$totals->allowed === 1 ? '1 autorizou' : (int)$totals->allowed . ' autorizaram' ?> receber campanha.</p></div>
    <?php if ($totals->contacts): ?><div class="loja-actions"><?php if ($totals->allowed && $filters['situacao'] !== 'autorizou'): ?><a class="studio-btn" href="<?= $file(['situacao' => 'autorizou'] + $filters) ?>" download><ion-icon name="download-outline"></ion-icon>Planilha para campanha</a><?php endif; ?><a class="studio-btn" href="<?= $file($filters) ?>" download><ion-icon name="download-outline"></ion-icon>Planilha</a></div><?php endif; ?></header>
    <div class="studio-table-wrap"><table class="studio-table"><thead><tr><th>Contato</th><th>Origem</th><th>Cadastro</th><th>Campanhas</th><th>Prêmio</th><th class="studio-table-action">Ações</th></tr></thead><tbody>
    <?php if (!$contacts): ?><tr><td colspan="6"><div class="studio-empty"><?= $used ? 'Nenhum contato com esse filtro.' : 'Ninguém se cadastrou ainda.' ?></div></td></tr><?php endif; ?>
    <?php foreach ($contacts as $c): ?><tr><td><strong><?= $e($c->email) ?></strong><?php if ($c->name !== ''): ?><small><?= $e($c->name) ?></small><?php endif; ?></td><td><?= $e(Contacts::ORIGINS[$c->origin] ?? $c->origin) ?><?php if ($c->origin_label !== ''): ?><small><?= $e($c->origin_label) ?></small><?php endif; ?></td><td><?= date_fmt($c->created_at, 'd/m/Y H:i') ?></td>
        <td><span class="loja-status <?= $c->marketing ? 'active' : '' ?>"><?= $c->marketing ? 'Autorizou' : ($c->left_at ? 'Saiu' : 'Não autorizou') ?></span><?php if ($when = $c->marketing ? $c->consent_at : $c->left_at): ?><small><?= date_fmt($when, 'd/m/Y H:i') ?></small><?php endif; ?></td>
        <td><?php if ($c->coupon_code): ?><?= $e($c->prize) ?><small><?= $e($c->coupon_code) ?>, <?= $c->coupon_used ? 'usado' : ($c->coupon_ends < date('Y-m-d H:i:s') ? 'vencido' : 'vale até ' . date_fmt($c->coupon_ends, 'd/m/Y')) ?></small><?php elseif ($c->spun_at): ?>Não ganhou<?php else: ?>Não participou<?php endif; ?></td>
        <td class="studio-table-action"><div class="studio-row-actions"><?= $c->marketing ? $action($c, 'leave', 'Tirar das campanhas', 'mail-unread-outline', 'Tirar este contato das campanhas?') : '' ?><?= $action($c, 'delete', 'Apagar', 'trash-outline', 'Apagar os dados deste contato? O cupom da roleta que ele ainda não usou deixa de valer.') ?></div></td></tr><?php endforeach; ?></tbody></table></div><?= $paginator ?>
    <p class="loja-help">Cada autorização fica registrada com data, origem e o texto que a pessoa leu. Se um cliente pedir para sair, use "Tirar das campanhas". Se pedir para apagar os dados, use "Apagar".</p></section>
