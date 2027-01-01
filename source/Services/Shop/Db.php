<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use PDO;
use PDOStatement;
use Source\Core\Connect;

/** Acesso SQL parametrizado do módulo de loja, sobre a mesma conexão do Organic Code. */
final class Db
{
    private static int $depth = 0;

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $statement = Connect::getInstance()->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public static function one(string $sql, array $params = []): ?object
    {
        return self::run($sql, $params)->fetch(PDO::FETCH_OBJ) ?: null;
    }

    /** @return list<object> */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll(PDO::FETCH_OBJ);
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $value = self::run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** Os nomes de coluna vêm sempre do código, nunca da requisição. */
    public static function insert(string $table, array $data): int
    {
        $columns = array_keys($data);
        self::run(
            "INSERT INTO {$table} (" . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')',
            $data
        );
        return (int)Connect::getInstance()->lastInsertId();
    }

    public static function update(string $table, int $id, array $data): void
    {
        $set = implode(',', array_map(static fn(string $column): string => "{$column}=:{$column}", array_keys($data)));
        self::run("UPDATE {$table} SET {$set} WHERE id=:row_id", $data + ['row_id' => $id]);
    }

    /**
     * Transações aninhadas participam da externa: só o nível de fora confirma ou desfaz.
     *
     * Cada leitura vê o que já foi confirmado. Depois de esperar uma trava, a regra precisa do dado de agora, não da foto
     * do começo: com a foto, o MariaDB 11.6 em diante recusa a trava (erro 1020), e os anteriores deixam decidir com dado velho.
     */
    public static function transaction(callable $work): mixed
    {
        $pdo = Connect::getInstance();
        if (self::$depth === 0) {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED'); // vale só para a próxima
            $pdo->beginTransaction();
        }
        self::$depth++;
        try {
            $result = $work();
            self::$depth--;
            if (self::$depth === 0) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $exception) {
            self::$depth--;
            if (self::$depth === 0 && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
