<?php
ob_start();
require __DIR__ . "/vendor/autoload.php";

use Source\Controllers\Web\Store;
use Source\Core\Router;
use Source\Core\Session;
use Source\Support\AppLogger;

AppLogger::bootstrap();
new Session();
$route = new Router(url(), ":");

$route->namespace(null);
$route->group("/api/v1");
$route->get("/health", static function (): void {
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    \Source\Core\Connect::getInstance()->query("SELECT 1")->fetchColumn();
    echo json_encode(["data" => ["service" => "loja", "status" => "ready"]], JSON_THROW_ON_ERROR);
});

/** STUDIO vem primeiro: a loja pode sair do ar para manutenção sem travar o painel. */
require moves_container_path("studio", "default") . "/routes.php";
require moves_container_path("web", CONF_VIEW_THEMES) . "/routes.php";

$route->dispatch();

if ($error = (int)$route->error()) {
    $level = $error >= 500 ? "error" : "notice";
    AppLogger::log($level, "Rota finalizada com erro HTTP", ["event_type" => "http_error", "code" => "HTTP_{$error}", "http_status" => $error, "status" => $error >= 500 ? "open" : "resolved"], "http");
    while (ob_get_level() > 1) {
        ob_end_clean();
    }
    ob_clean();
    $path = (string)parse_url($_SERVER["REQUEST_URI"] ?? "", PHP_URL_PATH);
    if (preg_match("~/studio(?:/|$)~", $path)) {
        $route->redirect("/studio/ops/{$error}");
    } else {
        // O erro sai no próprio endereço, com o código HTTP certo para buscadores e integrações.
        (new Store())->error(["errcode" => (string)$error]);
    }
}

ob_end_flush();
