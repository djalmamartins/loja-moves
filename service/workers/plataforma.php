<?php

declare(strict_types=1);

/**
 * Trabalho em segundo plano de todas as lojas: php service/workers/plataforma.php --loop
 *
 * Cada loja roda num processo próprio, que só conhece o banco e as chaves dela. Uma loja lenta ou com erro não segura as outras.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 2);
require $root . '/source/Platform/load.php';

use Source\Platform\Central;
use Source\Platform\Tenant;
use Source\Platform\Tenants;

const TOGETHER = 4;
const PAUSE = 10;
const LIMIT = 300;

if (!Central::enabled()) {
    fwrite(STDERR, "Esta instalação é de uma loja só. Use service/workers/shop.php.\n");
    exit(1);
}
$loop = in_array('--loop', $argv, true);
$pdo = Central::reader();
if ((int)$pdo->query("SELECT GET_LOCK('moveshop_plataforma_" . md5(Central::name()) . "', 0)")->fetchColumn() !== 1) {
    fwrite(STDOUT, "Outro worker já está rodando.\n");
    exit(0);
}

$started = time();
$swept = [];
$failures = 0;
do {
    $queue = array_values(array_filter(Tenants::all($pdo), static fn(Tenant $tenant): bool => $tenant->status !== Tenant::CREATING));
    $running = [];
    while ($queue || $running) {
        while ($queue && count($running) < TOGETHER) {
            $slug = array_shift($queue)->slug;
            $full = time() - ($swept[$slug] ?? 0) >= 60;
            if ($full) {
                $swept[$slug] = time();
            }
            $process = proc_open([PHP_BINARY, "{$root}/service/workers/shop.php", ...($full ? [] : ['--rapido'])], [1 => ['file', '/dev/null', 'w'], 2 => STDERR], $pipes, $root, ['LOJA' => $slug] + getenv());
            if (is_resource($process)) {
                $running[$slug] = [$process, time()];
            }
        }
        usleep(50000);
        foreach ($running as $slug => [$process, $since]) {
            $state = proc_get_status($process);
            if ($state['running'] && time() - $since < LIMIT) {
                continue;
            }
            if ($state['running']) {
                proc_terminate($process, 9);
            }
            if ($state['running'] || $state['exitcode'] !== 0) {
                $failures++;
                fwrite(STDERR, sprintf("[%s] %s: %s\n", date('H:i:s'), $slug, $state['running'] ? 'passou do tempo e foi interrompida' : 'terminou com erro'));
            }
            proc_close($process);
            unset($running[$slug]);
        }
    }
    if ($loop) {
        sleep(PAUSE);
    }
    // Reinicia de hora em hora para reler o .env e soltar memória e conexão.
} while ($loop && time() - $started < 3600);
exit($loop || !$failures ? 0 : 1);
