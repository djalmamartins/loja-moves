<?php

declare(strict_types=1);

namespace Source\Services\Sites;

use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;

/** Em quais sites cada página, artigo, banner ou pergunta aparece. O que ninguém marcou é do site principal. */
final class Contents
{
    private const TABLES = ['page' => 'pages', 'post' => 'posts', 'slide' => 'slides', 'faq' => 'faq_questions'];

    /** Condição SQL do site aberto. Com todos abertos, não filtra. Só leva números e nomes fixos do código. */
    public static function where(string $kind, ?int $siteId = null): string
    {
        self::table($kind);
        $siteId ??= Sites::id();
        if ($siteId === Sites::ALL) {
            return '1=1';
        }
        $chosen = "id IN (SELECT item_id FROM site_contents WHERE kind='{$kind}' AND site_id={$siteId})";
        return $siteId === Sites::main()->id ? "({$chosen} OR id NOT IN (SELECT item_id FROM site_contents WHERE kind='{$kind}'))" : $chosen;
    }

    /** O item pode ser aberto no site escolhido? */
    public static function visible(string $kind, int $id): bool
    {
        return Sites::id() === Sites::ALL || in_array(Sites::id(), self::sites($kind, $id), true);
    }

    /** @return list<int> */
    public static function sites(string $kind, int $id): array
    {
        return array_map(static fn(object $r): int => (int)$r->site_id, Db::all('SELECT site_id FROM site_contents WHERE kind=:k AND item_id=:i ORDER BY site_id', ['k' => $kind, 'i' => $id])) ?: [Sites::main()->id];
    }

    /** Os sites de cada item de uma lista. @return array<int,list<object>> */
    public static function map(string $kind): array
    {
        $map = [];
        foreach (Db::all('SELECT item_id, site_id FROM site_contents WHERE kind=:k', ['k' => $kind]) as $row) {
            if ($site = Sites::find((int)$row->site_id)) {
                $map[(int)$row->item_id][] = $site;
            }
        }
        return $map;
    }

    /** Lê a escolha "Aparece em" do formulário. Com um site só, a pergunta nem existe. @return list<int> */
    public static function chosen(array $data): array
    {
        if (!Sites::many()) {
            return [Sites::main()->id];
        }
        $ids = array_values(array_intersect(array_keys(Sites::all()), array_map('intval', array_filter((array)($data['sites'] ?? []), 'is_scalar'))));
        return $ids ?: throw new ShopException('Escolha em qual site isto aparece.');
    }

    /** @param list<int> $siteIds */
    public static function save(string $kind, int $id, array $siteIds): void
    {
        self::table($kind);
        Db::transaction(static function () use ($kind, $id, $siteIds): void {
            Db::run('DELETE FROM site_contents WHERE kind=:k AND item_id=:i', ['k' => $kind, 'i' => $id]);
            foreach ($siteIds as $siteId) {
                Db::insert('site_contents', ['kind' => $kind, 'item_id' => $id, 'site_id' => $siteId]);
            }
        });
    }

    public static function forget(string $kind, int $id): void
    {
        self::save($kind, $id, []);
    }

    /** Outro item do mesmo tipo já usa este endereço em algum destes sites? @param list<int> $siteIds */
    public static function taken(string $kind, string $uri, int $exceptId, array $siteIds): bool
    {
        $table = self::table($kind);
        $sites = implode(',', array_map('intval', $siteIds)) ?: '0';
        return Db::value("SELECT 1 FROM {$table} t LEFT JOIN site_contents c ON c.kind=:k AND c.item_id=t.id WHERE COALESCE(c.site_id, " . Sites::main()->id . ") IN ({$sites}) AND t.uri=:u AND t.id<>:i LIMIT 1", ['k' => $kind, 'u' => $uri, 'i' => $exceptId]) !== null;
    }

    private static function table(string $kind): string
    {
        return self::TABLES[$kind] ?? throw new \InvalidArgumentException("Conteúdo desconhecido: {$kind}");
    }
}
