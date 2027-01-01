<?php

declare(strict_types=1);

/**
 * Trabalho em segundo plano da loja.
 *
 * Por cron, a cada minuto:  * * * * * php service/workers/shop.php
 * Como serviço (Docker):    php service/workers/shop.php --loop
 *
 * Com várias lojas na instalação, quem roda é service/workers/plataforma.php, que chama este uma vez por loja.
 * --rapido deixa para a próxima volta o que só precisa ser visto de minuto em minuto.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Source\Services\Shop\Ai\Attendant;
use Source\Services\Shop\CartReminders;
use Source\Services\Shop\Consents;
use Source\Services\Shop\Db;
use Source\Services\Shop\Erp\Sync as ErpSync;
use Source\Services\Shop\Import\Imports;
use Source\Services\Shop\Instagram;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\MailCampaigns;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Redirects;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\Requests;
use Source\Services\Shop\Reviews;
use Source\Services\Shop\SaleLinks;
use Source\Services\Shop\Searches;
use Source\Services\Shop\Shipments;
use Source\Services\Shop\StockAlerts;
use Source\Services\Shop\Store;
use Source\Services\Shop\WhatsApp\Notices as WhatsAppNotices;
use Source\Support\AppLogger;
use Source\Support\Email;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$loop = in_array('--loop', $argv, true);
// Um por instalação. O bloqueio é do banco, então vale também com mais de um servidor.
if ((int)Db::value("SELECT GET_LOCK('loja_worker_" . CONF_DB_NAME . "', 0)") !== 1) {
    fwrite(STDOUT, "Outro worker já está rodando.\n");
    exit(0);
}

$started = time();
$lastSweep = in_array('--rapido', $argv, true) ? time() : 0;
do {
    try {
        Store::forget();
        $jobs = Jobs::work();
        $mail = (new Email())->sendQueue(3, 30);
        if (!CONF_TENANT_SUSPENDED) {
            MailCampaigns::work();
            WhatsAppNotices::work();
        }
        $expired = 0;
        if (time() - $lastSweep >= 60) {
            $lastSweep = time();
            $expired = Orders::expire();
            SaleLinks::expire();
            Payments::tidy();
            Referrals::sweep();
            Shipments::poll();
            ErpSync::sweep();
            // Loja suspensa ainda confirma o que já foi pago, mas não chama ninguém para uma página fechada.
            if (!CONF_TENANT_SUSPENDED) {
                StockAlerts::notify();
                // Antes do e-mail: quem é lembrado pelo WhatsApp não recebe os dois.
                WhatsAppNotices::sweep();
                CartReminders::send();
                Reviews::ask();
                Instagram::refresh();
            }
            Db::run("DELETE FROM shop_jobs WHERE status='done' AND updated_at<DATE_SUB(NOW(), INTERVAL 7 DAY)");
            Db::run('DELETE FROM shop_carts WHERE updated_at<DATE_SUB(NOW(), INTERVAL 40 DAY)');
            Db::run('DELETE FROM shop_rate_limits WHERE resets_at<NOW()');
            Searches::prune();
            Consents::prune();
            Requests::prune();
            Attendant::prune();
            WhatsAppNotices::prune();
            Redirects::prune();
            Imports::prune();
        }
        if (!$loop || array_sum($jobs) || $expired) {
            fwrite(STDOUT, sprintf("[%s] filas: %d feitas, %d para repetir, %d falhas; pedidos vencidos: %d; e-mails: %d\n", date('H:i:s'), $jobs['done'], $jobs['retry'], $jobs['failed'], $expired, $mail['sent'] ?? 0));
        }
    } catch (Throwable $exception) {
        AppLogger::exception($exception, 'worker', ['event_type' => 'worker_cycle_failed']);
        fwrite(STDERR, $exception->getMessage() . PHP_EOL);
        if (!$loop) {
            exit(1);
        }
    }
    if ($loop) {
        sleep(5);
    }
    // Reinicia de hora em hora para reler o .env e soltar memória e conexão.
} while ($loop && time() - $started < 3600);
