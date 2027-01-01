<?php
/** Compra direto da lista. Com mais de uma opção ou quantidade mínima, a escolha é na página do produto. */
$name = htmlspecialchars($item->name);
if ($item->available && (int)$item->variants === 1 && (int)$item->min_quantity <= 1): ?><form class="quick" action="<?= url('/carrinho/adicionar') ?>" method="post" data-ajax><?= csrf_input() ?><input type="hidden" name="variant_id" value="<?= (int)$item->variant_id ?>"><?php if ($quantity ?? false): ?><input type="number" name="quantity" value="1" min="1" max="999" aria-label="Quantidade de <?= $name ?>"><?php endif; ?><button class="button quick__add" aria-label="Adicionar <?= $name ?>"><?= $label ?></button></form>
<?php else: ?><div class="quick"><a class="button quick__add quick__add--page" href="<?= url($item->href ?? "/produto/{$item->slug}") ?>" aria-label="<?= $item->available ? 'Escolher opções de' : 'Ver' ?> <?= $name ?>"><?= $item->available ? 'Escolher' : 'Avise-me' ?></a></div><?php endif; ?>
