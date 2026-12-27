<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// Trava: chamar vendor/bin/phpunit direto usaria o banco da loja, e os testes apagam tabelas.
if (!str_ends_with(CONF_DB_NAME, '_test')) {
    fwrite(STDERR, "Use php tests/run.php. O banco atual não é de teste.\n");
    exit(1);
}
