<?php
/** Barra de metas da compra. $bar vem de Goals::bar(); $short é a versão do aviso de item colocado no carrinho. */
use Source\Services\Shop\Goals;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Store;

$e = static fn($v): string => htmlspecialchars((string)$v);
$price = static fn(int $cents): string => preg_replace('/,00$/', '', Money::format($cents));
$title = static fn(string $text): string => mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
$short ??= false;
$fresh ??= [];
$outside ??= false; // há no carrinho item que não participa de promoções
$parts = Store::setting(Goals::BAR, '1') === '1' ? $bar->parts : [];
if (!$bar->won && !$bar->next) {
    return;
}
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/metas.css') ?>"><section class="goals<?= $short ? ' goals--short' : '' ?>" aria-label="Vantagens desta compra">
    <p class="goals__text"><?php if ($bar->next): ?>Faltam <strong><?= Money::format($bar->missing) ?></strong> para ganhar <strong><?= $e(Goals::join($bar->next)) ?></strong>.<?php endif; ?><?php if ($bar->won): ?> <?= $bar->next ? 'Você já ganhou' : 'Parabéns! Você ganhou' ?> <?= $e(Goals::join($bar->won)) ?>.<?php endif; ?></p>
    <?php if ($parts): ?><ol style="--parts:<?= count($parts) ?>"><?php foreach ($parts as $part): ?><li class="<?= $part['won'] ? 'is-won' : '' ?><?= array_intersect($part['keys'], $fresh) ? ' is-fresh' : '' ?>">
        <span class="goals__track"><i style="width:<?= $part['fill'] ?>%"></i></span>
        <span class="goals__icon"><svg><use href="#i-<?= $part['won'] ? 'check' : (['freight' => 'truck', 'gift' => 'gift', 'discount' => 'percent'][$part['kinds'][0]]) ?>"/></svg></span>
        <span class="goals__name"><strong><?= $e($title(Goals::join($part['names']))) ?></strong><small><?= $price($part['minimum']) ?><?= $part['won'] ? '<span class="visually-hidden">, já ganhou</span>' : '' ?></small></span></li><?php endforeach; ?></ol><?php endif; ?>
    <?php if (!$short): foreach ($bar->limited as $goal): ?><p class="goals__note"><?= $e($goal['name']) ?>: só para os <?= (int)$goal['first'] ?> primeiros pedidos. <?= $goal['left'] === 1 ? 'Resta 1' : 'Restam ' . (int)$goal['left'] ?>. O seu fica garantido quando você fizer o pedido.</p><?php endforeach; ?>
    <?php if (in_array('frete grátis', [...$bar->won, ...$bar->next], true)): ?><p class="goals__note">O frete grátis vale na entrega mais barata.</p><?php endif; ?>
    <?php if ($outside): ?><p class="goals__note">Itens que não participam de promoções ficam fora desta conta.</p><?php endif; endif; ?>
</section>
