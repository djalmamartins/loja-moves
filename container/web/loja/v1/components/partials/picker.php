<?php
use Source\Services\Shop\Catalog;
use Source\Services\Shop\ProductPage;
use Source\Services\Shop\Store;

/**
 * Uma opção do produto em botões. Cor única não é escolha: vai marcada, sem aparecer. Cor esgotada sai da lista e,
 * onde há "Avise-me" ($more), volta pelo botão do fim. As outras opções aparecem sempre inteiras.
 *
 * $name, $values, $field (nome do campo), $open (valor marcado) e $variants; $of completa o título para leitor de tela,
 * $gone troca a conta das esgotadas, $match é a opção que vale para todas as peças do conjunto.
 */
$e = static fn($v): string => htmlspecialchars((string)$v);
$name = (string)$name;
$lone = in_array($name, ProductPage::lone($variants), true);
$away = Catalog::isColor($name) ? array_diff($gone ?? ProductPage::gone($name, $variants), [$open]) : [];
if (count($away) === count($values)) $away = [];
if (!($more ?? false)) $values = array_diff($values, $away);
$swatches = Store::profile("options.{$name}.swatches", []);
?>
<fieldset class="picker"<?= $lone ? ' hidden' : '' ?>><legend><?= $e($name) ?><?php if ($of ?? ''): ?><span class="visually-hidden"><?= $e($of) ?></span><?php endif; ?></legend><div class="choices"><?php foreach ($values as $value): ?><label class="choice<?= in_array($value, $gone ?? [], true) ? ' is-out' : '' ?>"<?= in_array($value, $away, true) ? ' hidden' : '' ?>><input type="radio" name="<?= $e($field) ?>" <?= ($match ?? false) ? 'data-match' : 'data-option="' . $e($name) . '"' ?> value="<?= $e($value) ?>" <?= $open === $value || count($values) === 1 && ($only ?? false) ? 'checked' : '' ?>><?php if (isset($swatches[$value])): ?><i style="background:<?= $swatches[$value] ?>"></i><?php endif; ?><?= $e($value) ?></label><?php endforeach; ?></div><?php if ($away && ($more ?? false)): ?><button type="button" class="picker__more" data-more><?= count($away) === 1 ? 'Ver a cor esgotada' : 'Ver as ' . count($away) . ' cores esgotadas' ?></button><?php endif; ?></fieldset>
