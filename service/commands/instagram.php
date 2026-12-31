<?php

declare(strict_types=1);

/**
 * Liga o Instagram com um acesso gerado no painel da Meta, para testar numa máquina sem https:
 *
 *   LOJA=minha-loja php service/commands/instagram.php
 *
 * O acesso é lido do teclado, e não do comando, para não ficar no histórico do terminal.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Source\Services\Shop\Instagram;

fwrite(STDERR, 'Cole o acesso e aperte Enter: ');
$token = trim((string)fgets(STDIN));
if ($token === '') {
    fwrite(STDERR, "Nada foi mudado.\n");
    exit(1);
}
try {
    Instagram::adopt($token);
} catch (\RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
$status = Instagram::status();
echo $status['error'] !== '' ? "{$status['error']}\n" : "Conectado como @{$status['username']}, com " . count($status['posts']) . " fotos.\n";
exit($status['error'] !== '' ? 1 : 0);
