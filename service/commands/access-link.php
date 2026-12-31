<?php

declare(strict_types=1);

/** Mostra um endereço em que a pessoa escolhe a senha do painel: php service/commands/access-link.php pessoa@exemplo.com */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Source\Services\Shop\Customers;

$link = Customers::invite((string)($argv[1] ?? ''));
if ($link === null) {
    fwrite(STDERR, "Informe o e-mail de um usuário do painel.\n");
    exit(1);
}
echo $link . PHP_EOL;
