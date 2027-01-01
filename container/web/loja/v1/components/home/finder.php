<?php
/** O cliente escolhe o aparelho, o carro ou outra opção e cai na lista já filtrada. */
$id = 'busca-' . $s['id'];
?>
<?php if ($s['groups']): ?><section class="finder wrap"><div><h2><?= $e($s['title'] !== '' ? $s['title'] : 'Escolha: ' . mb_strtolower($s['option'])) ?></h2><?php if ($s['text'] !== ''): ?><p><?= $e($s['text']) ?></p><?php endif; ?></div>
    <form method="get" action="<?= url('/loja') ?>"><label class="visually-hidden" for="<?= $e($id) ?>"><?= $e($s['option']) ?></label><select id="<?= $e($id) ?>" name="f[<?= $e($s['option']) ?>]" required><option value="">Selecione</option><?php foreach ($s['groups'] as $group => $values): ?><?php if ($group !== ''): ?><optgroup label="<?= $e($group) ?>"><?php endif; ?><?php foreach ($values as $value): ?><option><?= $e($value) ?></option><?php endforeach; ?><?php if ($group !== ''): ?></optgroup><?php endif; ?><?php endforeach; ?></select><button class="button button--accent"><?= $e($s['button'] !== '' ? $s['button'] : 'Ver o que serve') ?></button></form></section><?php endif; ?>
