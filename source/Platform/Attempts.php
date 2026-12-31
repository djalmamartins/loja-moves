<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/** Conta tentativas e barra o excesso. Guarda só o embaralhado do que foi tentado. */
final class Attempts
{
    public static function limit(PDO $pdo, string $what, int $times, int $minutes = 15): void
    {
        $id = hash('sha256', $what);
        $pdo->exec('DELETE FROM platform_attempts WHERE resets_at<NOW()');
        $pdo->prepare('INSERT INTO platform_attempts (id, resets_at) VALUES (?, DATE_ADD(NOW(), INTERVAL ? MINUTE)) ON DUPLICATE KEY UPDATE attempts=attempts+1')->execute([$id, $minutes]);
        $count = $pdo->prepare('SELECT attempts FROM platform_attempts WHERE id=?');
        $count->execute([$id]);
        if ((int)$count->fetchColumn() > $times) {
            throw new PlatformException("Muitas tentativas. Aguarde {$minutes} minutos.");
        }
    }
}
