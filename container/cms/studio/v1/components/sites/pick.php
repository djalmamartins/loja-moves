<?php
use Source\Services\Sites\Sites;

/** "Aparece em": só existe quando o painel tem mais de um site. $siteIds vazio marca o site aberto. */
if (!Sites::many()) return;
$checked = $siteIds ?: [Sites::context()->id];
?>
<fieldset class="cms-pick"><legend>Aparece em</legend><?php foreach (Sites::all() as $option): ?><label><input type="checkbox" name="sites[]" value="<?= $option->id ?>" <?= in_array($option->id, $checked, true) ? 'checked' : '' ?>><i style="background:<?= $option->color ?>"></i><?= htmlspecialchars($option->name) ?></label><?php endforeach; ?></fieldset>
