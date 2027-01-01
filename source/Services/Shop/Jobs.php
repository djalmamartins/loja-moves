<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Support\AppLogger;

/** Fila durável das integrações, consumida por service/workers/shop.php. */
final class Jobs
{
    private const MAX_ATTEMPTS = 8;

    public static function push(string $type, array $payload, ?string $dedupe = null, int $delaySeconds = 0): void
    {
        Db::run(
            'INSERT INTO shop_jobs (type, payload, dedupe_key, run_at) VALUES (:t, :p, :d, DATE_ADD(NOW(), INTERVAL :s SECOND))
             ON DUPLICATE KEY UPDATE run_at=LEAST(run_at, VALUES(run_at))',
            ['t' => $type, 'p' => json_encode($payload, JSON_THROW_ON_ERROR), 'd' => $dedupe, 's' => $delaySeconds]
        );
    }

    /** @return array{done:int,retry:int,failed:int} */
    public static function work(int $limit = 50): array
    {
        $result = ['done' => 0, 'retry' => 0, 'failed' => 0];
        // Um processo que morreu no meio deixa o trabalho preso em "running".
        Db::run("UPDATE shop_jobs SET status='pending' WHERE status='running' AND updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        while ($limit-- > 0 && ($job = self::claim())) {
            $result[self::execute($job)]++;
        }
        return $result;
    }

    private static function claim(): ?object
    {
        return Db::transaction(static function (): ?object {
            $job = Db::one("SELECT * FROM shop_jobs WHERE status='pending' AND run_at<=NOW() ORDER BY run_at, id LIMIT 1 FOR UPDATE SKIP LOCKED");
            if ($job) {
                // Soltar a chave agora permite que uma mudança durante a execução gere um novo trabalho.
                Db::run("UPDATE shop_jobs SET status='running', attempts=attempts+1, dedupe_key=NULL WHERE id=:id", ['id' => $job->id]);
            }
            return $job;
        });
    }

    private static function execute(object $job): string
    {
        try {
            self::handle($job->type, json_decode($job->payload, true, 16, JSON_THROW_ON_ERROR));
            Db::run("UPDATE shop_jobs SET status='done', error=NULL WHERE id=:id", ['id' => $job->id]);
            return 'done';
        } catch (\Throwable $exception) {
            $attempt = (int)$job->attempts + 1;
            $failed = $attempt >= self::MAX_ATTEMPTS;
            Db::run(
                'UPDATE shop_jobs SET status=:s, error=:e, run_at=DATE_ADD(NOW(), INTERVAL :d SECOND) WHERE id=:id',
                ['s' => $failed ? 'failed' : 'pending', 'e' => mb_substr($exception->getMessage(), 0, 500), 'd' => min(3600, 15 * 2 ** $attempt), 'id' => $job->id]
            );
            if ($failed) {
                AppLogger::exception($exception, 'shop', ['event_type' => 'job_failed', 'job' => $job->type, 'job_id' => (int)$job->id]);
            }
            return $failed ? 'failed' : 'retry';
        }
    }

    private static function handle(string $type, array $payload): void
    {
        match ($type) {
            'payment.refresh' => Payments::refreshExternal($payload['provider'], $payload['external_id']),
            'channel.publish' => Channels::publish((int)$payload['listing_id']),
            'channel.sync' => Channels::syncVariant((int)$payload['variant_id']),
            'channel.order' => Channels::importOrder($payload['channel'], $payload['external_id']),
            'erp.order' => Erp\Sync::send((int)$payload['order_id']),
            'erp.cancel' => Erp\Sync::cancel((int)$payload['order_id']),
            'erp.refresh' => Erp\Sync::refresh((int)$payload['order_id']),
            'erp.stock' => Erp\Sync::stockChanged((string)$payload['external_id']),
            'import.step' => Import\Imports::step((int)$payload['import_id']),
            'erp.sale' => Erp\Sales::receive((string)$payload['external_id']),
            'erp.import' => Erp\Sync::import((int)$payload['page']),
            default => throw new \RuntimeException("Trabalho desconhecido: {$type}"),
        };
    }
}
