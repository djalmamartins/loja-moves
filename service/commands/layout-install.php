<?php

declare(strict_types=1);

/**
 * Instala um layout que não vem com a plataforma, como os pagos.
 *
 *   php service/commands/layout-install.php /caminho/do/layout
 *   php service/commands/layout-install.php /caminho/do/layout.zip
 *
 * Aceita uma pasta ou um .zip com layout.php. Rodar de novo atualiza o layout. A loja só muda quando
 * alguém publicar em Loja virtual > Layouts. Um layout tem código: instale só o que veio da Moves.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Source\Services\Shop\Layouts;
use Source\Services\Shop\ShopException;

if (empty($argv[1])) {
    fwrite(STDERR, "Uso: php service/commands/layout-install.php <pasta ou .zip>\n");
    exit(2);
}
try {
    $slug = Layouts::install($argv[1]);
    fwrite(STDOUT, "Layout instalado: " . Layouts::all()[$slug]['name'] . ". Veja a prévia em " . url("/painel/site/layouts?ver={$slug}") . "\n");
} catch (ShopException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
