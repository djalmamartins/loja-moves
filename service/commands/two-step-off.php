<?php

declare(strict_types=1);

/** Para quem perdeu o celular e os códigos de reserva: php service/commands/two-step-off.php pessoa@exemplo.com */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Source\Services\Shop\Db;
use Source\Support\TwoStep;

$id = Db::value('SELECT id FROM users WHERE email=:e', ['e' => mb_strtolower(trim($argv[1] ?? ''))]);
if (!$id) {
    fwrite(STDERR, "Informe o e-mail de um usuário do painel.\n");
    exit(1);
}
TwoStep::turnOff((int)$id);
echo "A segunda etapa foi desligada para esta conta. A senha continua a mesma.\n";
