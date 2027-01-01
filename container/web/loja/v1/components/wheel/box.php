<?php
/** A roleta ou o cupom igual para todos: formulário, regras e lugar do resultado. Usado no pop-up, na página de captação e na prévia do painel. */
use Source\Services\Shop\Contacts;
use Source\Services\Shop\Site;
use Source\Services\Shop\Wheels;
use Source\Services\Shop\WheelSpin;

$e = static fn(mixed $v): string => htmlspecialchars((string)$v);
$s = $wheel->settings;
$draw = $wheel->mode === 'draw';
$photo = $s->image !== '' ? Site::picture($s->image, 1000, 1000) : '';
$id = 'roleta-' . (int)$wheel->id;
?>
<div class="wheel<?= $draw || $photo !== '' ? '' : ' wheel--gift' ?><?= $s->side !== 'left' ? " wheel--{$s->side}" : '' ?><?= $photo !== '' ? ' wheel--photo' : '' ?>" data-wheel<?= ($style = Wheels::style($wheel)) !== '' ? ' style="' . $e($style) . '"' : '' ?>>
    <?php if ($draw || $photo !== ''): ?><div class="wheel__stage<?= $draw ? '' : ' wheel__stage--photo' ?>"<?= $photo !== '' ? ' style="background-image:url(\'' . $e($photo) . '\')"' : '' ?>><?php if ($draw): ?><div class="wheel__disc" aria-hidden="true"><svg viewBox="0 0 400 400" data-wheel-disc><?php foreach (WheelSpin::slices($odds) as $slice): $lines = count($slice['lines']); ?><g data-slice="<?= $slice['id'] ?>" data-angle="<?= round($slice['angle'], 2) ?>"><path d="<?= $slice['path'] ?>" fill="<?= $e($slice['color']) ?>"/><text transform="rotate(<?= round($slice['angle'] - 90, 2) ?> 200 200)" x="<?= 200 + WheelSpin::TEXT ?>" y="200" text-anchor="end" fill="<?= $slice['ink'] ?>" font-size="<?= $slice['size'] ?>"><?php foreach ($slice['lines'] as $n => $line): ?><tspan x="<?= 200 + WheelSpin::TEXT ?>" y="<?= round(200 + ($n - ($lines - 1) / 2) * $slice['size'] * 1.12, 1) ?>" dy=".35em"><?= $e($line) ?></tspan><?php endforeach; ?></text></g><?php endforeach; ?><circle cx="200" cy="200" r="192" class="wheel__rim"/></svg><i class="wheel__hub"></i><i class="wheel__pin"></i></div><?php endif; ?></div><?php endif; ?>
    <div class="wheel__side">
        <div data-wheel-ask><h2 id="<?= $id ?>-titulo"><?= $e($s->title) ?></h2><?php if ($s->text !== ''): ?><p><?= $e($s->text) ?></p><?php endif; ?>
            <form method="post" action="<?= url("/roleta/{$wheel->id}") ?>" data-wheel-form novalidate><?= csrf_input() ?>
                <?php if ($s->ask_name): ?><label class="field">Seu nome<input name="name" maxlength="80" autocomplete="name"></label><?php endif; ?>
                <label class="field">Seu e-mail<input type="email" name="email" maxlength="190" autocomplete="email" inputmode="email" required></label>
                <label class="wheel__consent"><input type="checkbox" name="marketing" value="1"><span><?= $e(Contacts::notice()) ?> <small>Opcional.</small></span></label>
                <button class="button button--big"><?= $e($s->button) ?></button>
                <p class="field-error" data-wheel-error role="alert"></p>
            </form>
            <p class="wheel__small">Usamos seu e-mail para guardar o cupom. <a href="<?= url('/p/privacidade') ?>" target="_blank">Privacidade</a></p>
            <details class="wheel__rules"><summary><?= $draw ? 'Regras e chances' : 'Regras' ?></summary><ul><?php foreach (Wheels::rules($wheel, $odds) as $rule): ?><li><?= $e($rule) ?></li><?php endforeach; ?></ul>
                <dl><?php foreach ($odds as $prize): ?><dt><?= $e($prize->label) ?><small><?= $e(Wheels::terms($prize)) ?></small></dt><dd><?= $draw ? Wheels::chance((int)$prize->chance) : '' ?></dd><?php endforeach; ?></dl></details></div>
        <div class="wheel__result" data-wheel-result tabindex="-1" hidden><p class="wheel__said" data-wheel-said data-text="<?= $e($s->won) ?>"></p><h2 data-wheel-label></h2><p data-wheel-terms></p>
            <div class="wheel__code" data-wheel-code hidden><strong data-wheel-coupon></strong><button class="button button--line" type="button" data-wheel-copy>Copiar</button></div>
            <p class="wheel__small" data-wheel-how hidden>O cupom também aparece no seu carrinho, neste aparelho. Use na compra o mesmo e-mail.</p><a class="button button--big" href="<?= $e(Site::href($s->go_link) ?? url('/loja')) ?>"><?= $e($s->go) ?></a></div>
    </div>
</div>
