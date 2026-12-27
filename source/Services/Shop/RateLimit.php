<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Limite por IP gravado no banco. O request_limit() do Organic Code conta por
 * sessão, e quem descarta o cookie recomeça do zero.
 */
final class RateLimit
{
    public static function exceeded(string $action, int $limit, int $seconds, ?string $subject = null): bool
    {
        $bucket = hash('sha256', $action . '|' . ($subject ?? ($_SERVER['REMOTE_ADDR'] ?? 'cli')));
        Db::run(
            'INSERT INTO shop_rate_limits (bucket, hits, resets_at) VALUES (:b, 1, DATE_ADD(NOW(), INTERVAL :s SECOND))
             ON DUPLICATE KEY UPDATE hits=IF(resets_at<NOW(), 1, hits+1), resets_at=IF(resets_at<NOW(), VALUES(resets_at), resets_at)',
            ['b' => $bucket, 's' => $seconds]
        );
        return (int)Db::value('SELECT hits FROM shop_rate_limits WHERE bucket=:b', ['b' => $bucket]) > $limit;
    }
}
