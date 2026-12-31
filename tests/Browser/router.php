<?php

/** Servidor do WidthTest: a loja de teste, com o layout pedido no endereço, dentro de uma página que mede cada tela. */
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$report = (string)getenv('WIDTH_REPORT');
if ($path === '/largura') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><script>const PLAN=' . file_get_contents("{$report}.plan") . '</script><script>' . file_get_contents(__DIR__ . '/measure.js') . '</script>';
    return true;
}
if ($path === '/largura/resultado') {
    file_put_contents("{$report}.tmp", file_get_contents('php://input'));
    rename("{$report}.tmp", $report);
    return true;
}
$file = dirname(__DIR__, 2) . rawurldecode($path);
if (str_starts_with($path, '/storage/') && !is_file($file)) {
    header('Content-Type: image/svg+xml');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="2400" height="1600"><rect width="2400" height="1600" fill="#ccc"/></svg>';
    return true;
}
// As telas abrem dentro de uma moldura para mudar de largura sem abrir o navegador de novo.
header_register_callback(static function (): void {
    header_remove('X-Frame-Options');
    header_remove('Content-Security-Policy');
});
if (isset($_GET['_layout'])) {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    Source\Services\Shop\Layouts::pretend($_GET['_layout']);
}
return require dirname(__DIR__, 2) . '/service/router.php';
