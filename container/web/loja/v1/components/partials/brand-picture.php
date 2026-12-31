<?php
use Source\Services\Shop\Site;
?>
<?php if ($brand->image !== ''): ?><span class="brand-picture"><img src="<?= $e(Site::picture($brand->image, 1200, 800)) ?>" alt="" width="1200" height="800" <?= $lazy ? 'loading="lazy"' : 'fetchpriority="high"' ?>></span><?php elseif ($brand->photos): ?><span class="brand-picture brand-picture--photos"><?php foreach ($brand->photos as $photo): ?><img src="<?= $e(image($photo, 480, 480)) ?>" alt="" width="480" height="480" <?= $lazy ? 'loading="lazy"' : '' ?>><?php endforeach; ?></span><?php else: ?><span class="brand-picture brand-picture--name" aria-hidden="true"><?= $e($brand->brand) ?></span><?php endif; ?>
