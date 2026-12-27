<?php

declare(strict_types=1);

/**
 * Entrada dos testes: php tests/run.php [opções do PHPUnit]
 *
 * O autoload do projeto já define a conexão com o banco, então o ambiente de
 * teste precisa existir antes de o PHPUnit iniciar. Por isso ele roda num processo filho.
 */

// Os testes apagam dados. Só aceitam um banco cujo nome termina em _test.
$env = is_file(dirname(__DIR__) . '/.env') ? parse_ini_file(dirname(__DIR__) . '/.env', false, INI_SCANNER_RAW) : [];
$name = getenv('MOVESOS_TEST_DB') ?: 'loja_test';
if (!str_ends_with($name, '_test')) {
    exit("O banco de testes precisa terminar em _test.\n");
}
$settings = [
    'MOVESOS_ENV' => 'testing', 'MOVESOS_TEST_DB' => $name, 'APP_KEY' => str_repeat('chave-de-teste-', 3), 'STORE_PROFILE' => 'loja-da-tribo', 'APP_URL' => 'https://loja.test',
    'MOVESOS_TEST_DB_HOST' => getenv('MOVESOS_TEST_DB_HOST') ?: ($env['DB_HOST'] ?? '127.0.0.1'), 'MOVESOS_TEST_DB_PORT' => getenv('MOVESOS_TEST_DB_PORT') ?: ($env['DB_PORT'] ?? '3306'),
    'MOVESOS_TEST_DB_USER' => getenv('MOVESOS_TEST_DB_USER') ?: ($env['DB_USER'] ?? ''), 'MOVESOS_TEST_DB_PASS' => getenv('MOVESOS_TEST_DB_PASS') ?: ($env['DB_PASS'] ?? ''),
];
foreach ($settings as $key => $value) {
    putenv("{$key}={$value}");
}
$pdo = new PDO("mysql:host={$settings['MOVESOS_TEST_DB_HOST']};port={$settings['MOVESOS_TEST_DB_PORT']};dbname={$name};charset=utf8mb4", $settings['MOVESOS_TEST_DB_USER'], $settings['MOVESOS_TEST_DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
    $pdo->exec("DROP TABLE `{$table}`");
}
$command = sprintf('DB_HOST=%s DB_PORT=%s DB_NAME=%s DB_USER=%s DB_PASS=%s %s %s apply 2>&1', ...array_map('escapeshellarg', [$settings['MOVESOS_TEST_DB_HOST'], $settings['MOVESOS_TEST_DB_PORT'], $name, $settings['MOVESOS_TEST_DB_USER'], $settings['MOVESOS_TEST_DB_PASS'], PHP_BINARY, dirname(__DIR__) . '/service/commands/database-migrate.php']));
exec($command, $output, $code);
if ($code !== 0) {
    exit("Migrations falharam:\n" . implode("\n", $output) . "\n");
}
// O endereço da loja vira constante na abertura, então precisa existir antes. As etiquetas de envio usam esses dados.
$pdo->exec("UPDATE settings SET site_name='Loja de teste', site_phone='(31) 3333-4444', mail_suport='loja@example.com', site_street='Rua da Loja', site_number='10', site_district='Centro', site_city='Belo Horizonte', site_state='MG', site_code='30130-010'");
passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__) . '/vendor/bin/phpunit', '-c', dirname(__DIR__) . '/phpunit.xml', ...array_slice($argv, 1)])), $code);
exit($code);
