<?php
use Source\Services\Sites\Sites;

$this->layout('layouts/studio');
?>
<style><?= $css ?></style>
<section class="studio-page-header"><div><h1 class="studio-page-title"><?= htmlspecialchars($title) ?></h1><p class="studio-page-description">Dados de <?= htmlspecialchars(Sites::context()->name) ?>.<?= Sites::many() ? ' Cada site tem os seus, separados.' : '' ?></p></div></section>
<div class="cms-company" data-own-forms><?= $body ?></div>
<?php if ($script): ?><script><?= $script ?></script><?php endif; ?>
