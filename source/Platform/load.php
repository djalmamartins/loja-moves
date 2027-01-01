<?php

declare(strict_types=1);

/**
 * Carrega só a plataforma, sem abrir loja nenhuma. Os comandos que cuidam de todas as lojas usam este arquivo no
 * lugar do vendor/autoload.php, que já conecta no banco de uma loja ao ser incluído.
 */
foreach (['PlatformException', 'Vendor', 'Env', 'Vault', 'Central', 'Tenant', 'Tenants', 'Migrator', 'Models', 'Attempts', 'Disk', 'Mailer', 'MercadoPagoException', 'MercadoPago', 'Billing', 'Signups', 'Requests', 'Team', 'Provisioner', 'Importer', 'Gate'] as $class) {
    require_once __DIR__ . "/{$class}.php";
}

// O prazo de teste e a mensalidade viram no dia de São Paulo, o mesmo relógio do banco central, seja qual for o do servidor.
date_default_timezone_set('America/Sao_Paulo');
