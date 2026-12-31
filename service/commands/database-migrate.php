<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$mode = $argv[1] ?? 'status';
if (!in_array($mode, ['status', 'apply', 'baseline'], true)) {
    fwrite(STDERR, "Uso: php service/commands/database-migrate.php [status|apply|baseline]\n");
    exit(2);
}

$envFile = $root . '/.env';
if (is_file($envFile)) {
    foreach (parse_ini_file($envFile, false, INI_SCANNER_RAW) ?: [] as $key => $value) {
        if (getenv((string)$key) === false) putenv($key . '=' . (string)$value);
    }
}

require $root . '/source/Platform/load.php';

use Source\Platform\Central;
use Source\Platform\Gate;
use Source\Platform\Migrator;

$environment = getenv('MOVESOS_ENV') ?: getenv('APP_ENV') ?: 'production';
if (Central::enabled()) {
    try {
        $tenant = Gate::fromCommand();
        [$host, $port, $database, $user, $password] = [Central::host(), Central::port(), $tenant->database, $tenant->user, $tenant->password()];
    } catch (Throwable $exception) {
        fwrite(STDERR, $exception->getMessage() . "\n");
        exit(2);
    }
} else {
    $host = getenv('MOVESOS_DB_HOST') ?: getenv('DB_HOST') ?: '';
    $port = (int)(getenv('MOVESOS_DB_PORT') ?: getenv('DB_PORT') ?: 3306);
    $database = getenv('MOVESOS_DB_NAME') ?: getenv('DB_NAME') ?: '';
    $user = getenv('MOVESOS_DB_USER') ?: getenv('DB_USER') ?: '';
    $password = getenv('MOVESOS_DB_PASS');
    if ($password === false) $password = getenv('DB_PASS');
}

if ($host === '' || $database === '' || $user === '' || $password === false) {
    fwrite(STDERR, "Banco não configurado. Defina DB_HOST, DB_PORT, DB_NAME, DB_USER e DB_PASS.\n");
    exit(2);
}
if ($mode === 'baseline' && $environment === 'production' && !in_array('--confirm-production', $argv, true)) {
    fwrite(STDERR, "Baseline em produção exige --confirm-production. Use somente se o schema já foi aplicado anteriormente.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $user,
        (string)$password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pending = Migrator::run($pdo, $root . '/database/migrations', $mode, static function (string $line): void {
        echo $line . "\n";
    });
    if ($mode === 'status') {
        echo $pending . " migration(s) pendente(s).\n";
        exit($pending ? 1 : 0);
    }
    echo $pending ? "Banco atualizado com sucesso.\n" : "Banco já está atualizado.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, "Falha na migration: {$exception->getMessage()}\n");
    exit(1);
}
