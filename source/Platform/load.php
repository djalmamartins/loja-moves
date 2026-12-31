<?php

declare(strict_types=1);

/**
 * Carrega só a plataforma, sem abrir loja nenhuma. Os comandos que cuidam de todas as lojas usam este arquivo no
 * lugar do vendor/autoload.php, que já conecta no banco de uma loja ao ser incluído.
 */
foreach (['PlatformException', 'Env', 'Vault', 'Central', 'Tenant', 'Tenants', 'Migrator', 'Models', 'Requests', 'Team', 'Provisioner', 'Gate'] as $class) {
    require_once __DIR__ . "/{$class}.php";
}
