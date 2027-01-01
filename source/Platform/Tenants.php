<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/** Encontra a loja pelo endereço ou pelo nome curto. */
final class Tenants
{
    /**
     * As colunas do plano vão sem nome: entre o git pull e o "atualizar", uma coluna nova ainda não existe, e citá-la
     * deixaria todas as lojas fora do ar. As da loja vêm por último porque, em nomes iguais, vale a última.
     */
    private const SELECT = 'SELECT p.*, t.*, (SELECT d.host FROM tenant_domains d WHERE d.tenant_id=t.id AND d.is_primary=1 LIMIT 1) domain FROM tenants t LEFT JOIN plans p ON p.id=t.plan_id';

    /** Endereço como veio do navegador, sem porta. Vazio quando não serve. */
    public static function host(string $host): string
    {
        $host = rtrim(strtolower((string)preg_replace('/:\d+$/', '', trim($host))), '.');
        return strlen($host) <= 190 && preg_match('/^(?=.*[a-z])[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $host) ? $host : '';
    }

    public static function byHost(string $host, ?PDO $pdo = null): ?Tenant
    {
        $host = self::host($host);
        return $host === '' ? null : self::one(self::SELECT . ' JOIN tenant_domains h ON h.tenant_id=t.id WHERE h.host=?', $host, $pdo);
    }

    public static function bySlug(string $slug, ?PDO $pdo = null): ?Tenant
    {
        return self::one(self::SELECT . ' WHERE t.slug=?', $slug, $pdo);
    }

    /** @return list<Tenant> */
    public static function all(?PDO $pdo = null): array
    {
        return array_map([Tenant::class, 'fromRow'], ($pdo ?? Central::reader())->query(self::SELECT . ' ORDER BY t.slug')->fetchAll());
    }

    private static function one(string $sql, string $value, ?PDO $pdo): ?Tenant
    {
        $statement = ($pdo ?? Central::reader())->prepare($sql);
        $statement->execute([$value]);
        $row = $statement->fetch();
        return $row ? Tenant::fromRow($row) : null;
    }
}
