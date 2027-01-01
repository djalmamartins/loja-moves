<?php

/** Roteador do servidor embutido do PHP, só para desenvolvimento: php -S localhost:8090 service/router.php */
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('~^/storage/lojas/([a-z0-9-]+)/(?:images|medias)/.+\.(?!php)[a-z0-9]+$~i', $path, $shop) && !str_contains($path, '..') && is_file(dirname(__DIR__) . "/storage/lojas/{$shop[1]}/hosts/" . strtolower((string)strtok($_SERVER['HTTP_HOST'] ?? '', ':'))) && is_file(dirname(__DIR__) . $path)) {
    return false;
}
if (preg_match('~^/(?:container|organic|storage/images|storage/medias)/.+\.(?!php)[a-z0-9]+$~i', $path) && !str_contains($path, '..') && is_file(dirname(__DIR__) . $path)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
chdir(dirname(__DIR__));
require dirname(__DIR__) . '/index.php';
