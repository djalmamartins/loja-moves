<?php

declare(strict_types=1);

/**
 * Troca os produtos de exemplo anteriores da Loja da Tribo pelos atuais, com categorias, banners e página inicial.
 *
 *   php service/commands/trocar-demo.php
 *
 * Faça antes uma cópia do banco e da pasta storage. Os produtos antigos ficam arquivados, os banners antigos viram
 * rascunho e a página inicial de antes fica nas versões. Pedidos, pagamentos, entregas e configurações não mudam.
 * Numa loja já trocada, leva só os ajustes feitos depois, na página inicial e nas marcas. Sem nada novo, repetir não muda nada.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 2);
// A loja publicada pode rodar de outra pasta; os caminhos de storage são relativos à raiz.
chdir($root);
require $root . '/vendor/autoload.php';

use Source\Services\Shop\Db;
use Source\Services\Shop\DemoSwap;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Store;

if (Store::slug() !== 'loja-da-tribo') {
    fwrite(STDERR, "Este comando é só da Loja da Tribo. Nada foi mudado.\n");
    exit(1);
}
if (DemoSwap::done()) {
    fwrite(STDOUT, "A troca já foi feita nesta loja. Nada foi mudado.\n");
    exit(0);
}
$user = (int)Db::value('SELECT id FROM users WHERE level>=5 ORDER BY id LIMIT 1');
if (!$user) {
    fwrite(STDERR, "Crie o administrador com install.php antes da troca. Nada foi mudado.\n");
    exit(1);
}
$folder = "{$root}/database/demo/" . Store::slug();
$catalog = require "{$folder}/catalog.php";
if (DemoSwap::needsHome()) {
    $notes = DemoSwap::adjust($user);
    fwrite(STDOUT, "Página inicial ajustada: dois banners no topo, um no meio e uma fileira de lançamentos. A de antes está nas versões.\n");
    foreach ($notes as $note) {
        fwrite(STDOUT, "{$note}\n");
    }
}
if (DemoSwap::needsBrands()) {
    fwrite(STDOUT, 'Produtos que passaram para a marca Asfalto: ' . DemoSwap::brands($catalog) . "\n");
    exit(0);
}

$result = DemoSwap::clear($catalog);
fwrite(STDOUT, "Produtos antigos arquivados: {$result['archived']}\n");

passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$root}/service/commands/install.php") . ' --renovar-demo', $code);
if ($code !== 0) {
    fwrite(STDERR, "Os produtos novos não entraram. Corrija o erro acima e rode o comando de novo.\n");
    exit($code);
}

// O instalador já criou a pasta e copiou as imagens dos produtos.
DemoSwap::dress($catalog, $user, static function (string $file) use ($folder, $root): string {
    if (!copy("{$folder}/images/{$file}", "{$root}/" . CONF_UPLOAD_DIR . "/images/demo/{$file}")) {
        throw new RuntimeException("Não foi possível copiar {$file}.");
    }
    return "images/demo/{$file}";
});
fwrite(STDOUT, "Categorias, banners e página inicial trocados.\n");
if ($result['others']) {
    fwrite(STDOUT, "Continuam à venda, porque não eram da demonstração: " . implode(', ', $result['others']) . "\n");
}
if (Layouts::published() !== Layouts::STANDARD) {
    fwrite(STDOUT, "A loja usa o layout " . Layouts::all()[Layouts::published()]['name'] . ". As artes foram conferidas no layout Padrão.\n");
}
