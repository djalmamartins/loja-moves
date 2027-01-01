<?php
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Wholesale;

$price = Money::cents($item->price_min);
$compare = Money::cents($item->compare_at);
$offer = Pricing::labels($price, (int)$item->id);
?>
<span class="price"><?php if (Wholesale::hidden()): ?><small>Entre para ver o preço</small><?php else: ?><?php if ($compare > $price): ?><s><?= Money::format($compare) ?></s><?php elseif ($item->price_max > $item->price_min): ?><small>a partir de</small><?php endif; ?><strong><?= Money::format($price) ?></strong><?php if (($detail ?? true) && $offer['pix']): ?><small class="price__pix"><?= $offer['pix'] ?></small><?php elseif (($detail ?? true) && $offer['installments']): ?><small><?= $offer['installments'] ?></small><?php endif; ?><?php endif; ?></span>
