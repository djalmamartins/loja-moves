<?php
require __DIR__ . "/source/Platform/load.php";
if ($site = \Source\Platform\Gate::site()) {
    require __DIR__ . "/source/Platform/Site.php";
    require __DIR__ . "/source/Platform/Signup.php";
    require __DIR__ . "/source/Platform/Content.php";
    require __DIR__ . "/source/Platform/Showcase.php";
    require __DIR__ . "/source/Platform/SiteEditor.php";
    require __DIR__ . "/source/Platform/Console.php";
    require __DIR__ . "/source/Platform/Account.php";
    (new ("\\Source\\Platform\\{$site}")())->run();
    exit;
}
ob_start();
require __DIR__ . "/vendor/autoload.php";

use Source\Controllers\Web\Store;
use Source\Core\Router;
use Source\Core\Session;
use Source\Services\Shop\Redirects;
use Source\Models\Auth;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Photos;

AppLogger::bootstrap();
// Uma imagem ou folha de estilo que não existe chega aqui. Ela não abre sessão: na primeira visita, o navegador pede o
// favicon.ico junto com a página, e a última resposta a chegar trocava a sessão da outra.
if (in_array($_SERVER["REQUEST_METHOD"] ?? "GET", ["GET", "HEAD"], true) && preg_match("~\.(?:ico|png|jpe?g|gif|webp|avif|svg|css|js|map|woff2?|mp4)$~i", (string)parse_url($_SERVER["REQUEST_URI"] ?? "", PHP_URL_PATH))) {
    if (Photos::serve((string)parse_url($_SERVER["REQUEST_URI"] ?? "", PHP_URL_PATH))) {
        exit;
    }
    $target = Redirects::find($_SERVER["REQUEST_URI"]);
    $target ? header("Location: {$target}", true, 301) : http_response_code(404);
    $target || Redirects::missing($_SERVER["REQUEST_URI"]);
    exit;
}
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

// O painel já morou em /studio: favoritos e avisos antigos continuam abrindo.
$requested = (string)($_SERVER["REQUEST_URI"] ?? "");
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "GET" && preg_match("~^(" . preg_quote(rtrim((string)parse_url(url(), PHP_URL_PATH), "/"), "~") . ")/studio(?=[/?]|$)~", $requested, $old)) {
    header("Location: " . $old[1] . "/painel" . substr($requested, strlen($old[0])), true, 302);
    exit;
}

// Site fora do ar ou módulo desligado: o endereço não responde. O painel faz a própria conferência em Studio::guard().
$basePath = rtrim((string)parse_url(url(), PHP_URL_PATH), "/");
$sitePath = substr((string)parse_url($requested, PHP_URL_PATH), strlen($basePath)) ?: "/";
if (!preg_match("~^/(painel|api|webhooks)(/|$)~", $sitePath)) {
    $closed = !Sites::context()->enabled && !Access::can("studio.access", Auth::user());
    if ($closed || !Modules::allows($sitePath, "publico")) {
        (new Store())->error(["errcode" => $closed ? "503" : "404"]);
        ob_end_flush();
        exit;
    }
}

/** O PAINEL vem primeiro: a loja pode sair do ar para manutenção sem travar o CMS. */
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
    if (preg_match("~/painel(?:/|$)~", $path)) {
        $route->redirect("/painel/ops/{$error}");
    } else {
        // O erro sai no próprio endereço, com o código HTTP certo para buscadores e integrações.
        (new Store())->error(["errcode" => (string)$error]);
    }
}

ob_end_flush();
