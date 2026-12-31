<?php
use Source\Services\Shop\Money;

$price = Money::cents($item->price_min);
$compare = Money::cents($item->compare_at);
if (!$item->available): ?><em class="tag tag--out">Esgotado</em><?php elseif ($compare > $price): ?><em class="tag"><?= max(1, (int)floor(($compare - $price) / $compare * 100)) ?>% menos</em><?php elseif (strtotime((string)$item->created_at) > strtotime('-30 days')): ?><em class="tag tag--new">Novo</em><?php endif; ?>
