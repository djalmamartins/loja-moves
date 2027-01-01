<?php
/** Uma fatia da roleta, ou o cupom igual para todos. $i, $prize (null na linha nova), $mode e $variants vêm de quem inclui. */
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Money;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\Wheels;

$e = static fn(mixed $v): string => htmlspecialchars((string)$v);
$name = "prizes[{$i}]";
$kind = $prize->kind ?? 'percent';
$plain = static fn(mixed $decimal): string => (float)$decimal ? number_format((float)$decimal, 2, ',', '') : '';
$value = $prize && $kind === 'percent' ? rtrim(Promotions::percentLabel($prize->value), '%') : $plain($prize->value ?? 0);
$kinds = $mode === 'same' ? array_diff_key(Wheels::KINDS, ['none' => 1, 'gift' => 1]) : Wheels::KINDS;
?>
<li class="wheel-prize" data-row>
    <input type="hidden" name="<?= $name ?>[id]" value="<?= (int)($prize->id ?? 0) ?>">
    <?php if ($mode === 'draw'): ?><label class="studio-field studio-label wheel-prize__color">Cor<input type="color" name="<?= $name ?>[color]" value="<?= $e($prize->color ?? '#1f3a5f') ?>"></label><?php endif; ?>
    <label class="studio-field studio-label wheel-prize__label">Texto<input class="studio-input" name="<?= $name ?>[label]" maxlength="28" value="<?= $e($prize->label ?? '') ?>" placeholder="10% de desconto"></label>
    <label class="studio-field studio-label wheel-prize__kind">Tipo<select class="studio-select" name="<?= $name ?>[kind]" data-prize-kind><?php foreach ($kinds as $key => $label): ?><option value="<?= $key ?>" <?= $kind === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
    <label class="studio-field studio-label wheel-prize__value">Desconto<input class="studio-input" name="<?= $name ?>[value]" inputmode="decimal" value="<?= $e($value) ?>" placeholder="10"></label>
    <?php if ($mode === 'draw'): ?><label class="studio-field studio-label wheel-prize__gift">Produto<select class="studio-select" name="<?= $name ?>[variant_id]"><option value="">Escolha</option><?php foreach ($variants as $variant): ?><option value="<?= $variant->id ?>" <?= (int)($prize->variant_id ?? 0) === (int)$variant->id ? 'selected' : '' ?>><?= $e(implode(' · ', array_filter([$variant->name, Catalog::optionsLabel($variant->options_json)]))) ?></option><?php endforeach; ?></select></label>
    <label class="studio-field studio-label wheel-prize__chance">Chance (%)<input class="studio-input" name="<?= $name ?>[chance]" inputmode="decimal" value="<?= $e($prize ? rtrim(Wheels::chance((int)$prize->chance), '%') : '') ?>" placeholder="10" data-prize-chance></label>
    <label class="studio-field studio-label wheel-prize__more wheel-prize__quantity">Quantidade<input class="studio-input" type="number" min="0" name="<?= $name ?>[quantity]" value="<?= $e($prize->quantity ?? '') ?>" placeholder="Sem limite"></label><?php endif; ?>
    <label class="studio-field studio-label wheel-prize__more wheel-prize__days">Vale por (dias)<input class="studio-input" type="number" min="1" max="365" name="<?= $name ?>[days]" value="<?= (int)($prize->days ?? 7) ?>"></label>
    <label class="studio-field studio-label wheel-prize__more wheel-prize__minimum">Compra mínima (R$)<input class="studio-input" name="<?= $name ?>[min_subtotal]" inputmode="decimal" value="<?= $e($plain($prize->min_subtotal ?? 0)) ?>" placeholder="Sem mínimo"></label>
    <?php if ($mode === 'draw'): ?><?php $this->insert('components/site/partials/controls') ?><?php endif; ?>
    <?php if ($prize && $prize->won && $mode === 'draw'): ?><small class="wheel-prize__won">Já saiu <?= (int)$prize->won === 1 ? '1 vez' : (int)$prize->won . ' vezes' ?>.</small><?php endif; ?>
</li>
