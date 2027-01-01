<?php
/** Políticas no pé da página. Com menus à mostra, entram só as que eles não têm. */
$links = \Source\Services\Shop\Policies::links($bare ? [] : $menus['footer']);
if (!$links && !$measures) return;
?>
<div class="site-footer__policies"><?php foreach ($links as $address => $name): ?><a class="link" href="<?= $e($address) ?>"><?= $e($name) ?></a><?php endforeach; ?><?php if ($measures): ?><button class="link" type="button" data-consent-open>Escolher cookies</button><?php endif; ?></div>
