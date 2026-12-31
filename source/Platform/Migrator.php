<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/** Aplica, uma vez cada, os arquivos .sql de uma pasta. Serve para o banco de uma loja e para o central. */
final class Migrator
{
    /**
     * @param 'status'|'apply'|'baseline' $mode
     * @return int quantas estavam pendentes
     */
    public static function run(PDO $pdo, string $folder, string $mode, callable $say): int
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS movesos_schema_migrations (
            migration VARCHAR(190) NOT NULL PRIMARY KEY,
            checksum CHAR(64) NOT NULL,
            batch INT UNSIGNED NOT NULL,
            applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $applied = $pdo->query('SELECT migration, checksum FROM movesos_schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
        $files = glob("{$folder}/*.sql") ?: [];
        sort($files, SORT_STRING);
        $pending = [];
        foreach ($files as $file) {
            $name = basename($file);
            $checksum = hash_file('sha256', $file);
            if (isset($applied[$name])) {
                if (!hash_equals($applied[$name], $checksum)) {
                    throw new PlatformException("Migration alterada depois de aplicada: {$name}");
                }
                $say("[aplicada] {$name}");
            } else {
                $say("[pendente] {$name}");
                $pending[] = [$file, $name, $checksum];
            }
        }
        if ($mode === 'status') {
            return count($pending);
        }

        $batch = (int)$pdo->query('SELECT COALESCE(MAX(batch), 0) + 1 FROM movesos_schema_migrations')->fetchColumn();
        $record = $pdo->prepare('INSERT INTO movesos_schema_migrations (migration, checksum, batch) VALUES (:migration, :checksum, :batch)');
        foreach ($pending as [$file, $name, $checksum]) {
            $sql = $mode === 'apply' ? trim((string)file_get_contents($file)) : '';
            if ($sql !== '') {
                // exec() só acusa erro do primeiro comando do arquivo; percorrer os resultados revela os demais.
                $statement = $pdo->query($sql);
                while ($statement->nextRowset()) {
                }
                $statement->closeCursor();
            }
            $record->execute(['migration' => $name, 'checksum' => $checksum, 'batch' => $batch]);
            $say('[' . ($mode === 'apply' ? 'executada' : 'registrada') . "] {$name}");
        }
        return count($pending);
    }
}
