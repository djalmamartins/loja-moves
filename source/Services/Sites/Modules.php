<?php

declare(strict_types=1);

namespace Source\Services\Sites;

use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;
use Source\Support\Audit;

/**
 * O que cada site tem ligado. A lista de módulos fica em config/modulos.php.
 *
 * Desligar tira o módulo do menu e faz os endereços dele pararem de responder. Os dados ficam guardados.
 */
final class Modules
{
    private static ?array $config = null;
    /** @var null|array<int,list<string>> */
    private static ?array $on = null;

    public static function config(string $key): array
    {
        self::$config ??= require dirname(__DIR__, 3) . '/config/modulos.php';
        return self::$config[$key];
    }

    public static function get(string $slug): ?array
    {
        return self::config('modulos')[$slug] ?? null;
    }

    public static function ready(string $slug): bool
    {
        return !empty(self::get($slug)['menu']);
    }

    public static function core(string $slug): bool
    {
        return !empty(self::get($slug)['core']);
    }

    /** Módulos que a pessoa ligou, fora os que estão sempre ligados. @return list<string> */
    public static function enabled(int $siteId): array
    {
        if (self::$on === null) {
            self::$on = [];
            foreach (Db::all('SELECT site_id, module FROM site_modules') as $row) {
                // Um módulo retirado do CMS numa versão nova não pode continuar valendo.
                if (self::ready($row->module)) {
                    self::$on[(int)$row->site_id][] = $row->module;
                }
            }
        }
        return self::$on[$siteId] ?? [];
    }

    /** Sem informar o site, vale o que está aberto. Com todos abertos, basta um deles ter. */
    public static function on(string $slug, ?int $siteId = null): bool
    {
        if (self::core($slug)) {
            return true;
        }
        $siteId ??= Sites::id();
        foreach ($siteId === Sites::ALL ? array_keys(Sites::all()) : [$siteId] as $id) {
            if (in_array($slug, self::enabled($id), true)) {
                return true;
            }
        }
        return false;
    }

    /** De qual módulo é um endereço. $where é 'painel' ou 'publico'. O caminho mais específico vence. */
    public static function owner(string $path, string $where): ?string
    {
        $path = '/' . trim($path, '/');
        [$found, $size] = [null, 0];
        foreach (self::config('modulos') as $slug => $module) {
            foreach ($module[$where] ?? [] as $prefix) {
                if (strlen($prefix) > $size && ($path === $prefix || str_starts_with($path, "{$prefix}/"))) {
                    [$found, $size] = [$slug, strlen($prefix)];
                }
            }
        }
        return $found;
    }

    public static function allows(string $path, string $where): bool
    {
        $slug = self::owner($path, $where);
        return $slug === null || self::on($slug);
    }

    /**
     * Liga ou desliga, levando junto o que depende.
     *
     * @return list<string> módulos que mudaram, com o pedido na frente
     */
    public static function set(object $site, string $slug, bool $on): array
    {
        $module = self::get($slug) ?? throw new ShopException('Módulo não encontrado.');
        if (self::core($slug)) {
            throw new ShopException("{$module['nome']} fica sempre ligado.");
        }
        $current = self::enabled($site->id);
        $changed = $on ? array_values(array_diff(self::withNeeds($slug), $current)) : array_values(array_intersect(self::withDependents($slug), $current));
        self::write($site, $on ? [...$current, ...$changed] : array_diff($current, $changed));
        return $changed;
    }

    /** Troca o conjunto inteiro, por um modelo pronto ou para desfazer. O que está em construção é ignorado. */
    public static function replace(object $site, array $slugs): void
    {
        $list = [];
        foreach ($slugs as $slug) {
            if (is_string($slug) && self::ready($slug) && !self::core($slug) && ($site->is_main || empty(self::get($slug)['principal']))) {
                array_push($list, ...self::withNeeds($slug));
            }
        }
        self::write($site, $list);
    }

    /** @return list<string> */
    private static function withNeeds(string $slug): array
    {
        $list = [$slug];
        foreach (self::get($slug)['precisa'] ?? [] as $need) {
            array_push($list, ...self::withNeeds($need));
        }
        return array_values(array_unique($list));
    }

    /** @return list<string> */
    private static function withDependents(string $slug): array
    {
        $list = [$slug];
        foreach (self::config('modulos') as $other => $module) {
            if (in_array($slug, $module['precisa'] ?? [], true)) {
                array_push($list, ...self::withDependents($other));
            }
        }
        return array_values(array_unique($list));
    }

    private static function write(object $site, array $slugs): void
    {
        $before = self::enabled($site->id);
        $slugs = array_values(array_unique($slugs));
        $new = array_diff($slugs, $before);
        foreach ($new as $slug) {
            $module = self::get($slug);
            if (!self::ready($slug)) {
                throw new ShopException("{$module['nome']} ainda está em construção.");
            }
            if (!empty($module['principal']) && !$site->is_main) {
                throw new ShopException('Por enquanto, a loja só funciona no site principal deste painel.');
            }
        }
        // As tabelas vêm antes: CREATE TABLE confirma qualquer transação aberta no MariaDB.
        foreach ($new as $slug) {
            if (!empty(self::get($slug)['pacote'])) {
                self::install(self::get($slug)['pacote']);
            }
        }
        Db::transaction(static function () use ($site, $slugs, $before, $new): void {
            foreach (array_diff($before, $slugs) as $slug) {
                Db::run('DELETE FROM site_modules WHERE site_id=:s AND module=:m', ['s' => $site->id, 'm' => $slug]);
            }
            foreach ($new as $slug) {
                Db::run('INSERT IGNORE INTO site_modules (site_id, module) VALUES (:s, :m)', ['s' => $site->id, 'm' => $slug]);
            }
        });
        self::$on = null;
        Audit::record('update', 'site_modules', $site->id, ['modulos' => implode(', ', $before)], ['modulos' => implode(', ', $slugs)]);
    }

    /** Cria as tabelas de um módulo de repositório próprio. Cada arquivo roda uma vez e não pode mudar depois. */
    public static function install(string $package): void
    {
        $folder = dirname(__DIR__, 3) . "/vendor/movescode/{$package}/database";
        $files = glob("{$folder}/*.sql") ?: throw new ShopException('Este módulo não está instalado no servidor. Rode composer install.');
        sort($files, SORT_NATURAL);
        $batch = (int)Db::value('SELECT COALESCE(MAX(batch),0)+1 FROM module_migrations');
        foreach ($files as $file) {
            $key = ['s' => $package, 'm' => basename($file)];
            $checksum = hash_file('sha256', $file);
            $previous = Db::value('SELECT checksum FROM module_migrations WHERE module_slug=:s AND migration=:m', $key);
            if ($previous !== null) {
                if (!hash_equals($previous, $checksum)) {
                    throw new \RuntimeException("A migration {$key['m']} de {$package} mudou depois de aplicada.");
                }
                continue;
            }
            $statement = Connect::getInstance()->query((string)file_get_contents($file));
            while ($statement->nextRowset()) {
                // Percorrer os resultados revela o erro de qualquer comando do arquivo, não só do primeiro.
            }
            Db::run('INSERT INTO module_migrations (module_slug, migration, checksum, batch) VALUES (:s, :m, :c, :b)', $key + ['c' => $checksum, 'b' => $batch]);
        }
    }

    /** Menu lateral do site aberto, só com o que a pessoa pode usar. @return array<string,list<array>> parte => itens */
    public static function menu(User $user): array
    {
        $menu = [];
        foreach (self::config('modulos') as $slug => $module) {
            if (self::ready($slug) && self::on($slug)) {
                foreach ($module['menu'] as $item) {
                    if ($user->can($item[4])) {
                        $menu[self::config('partes')[$module['parte']][0]][] = $item;
                    }
                }
            }
        }
        return $menu;
    }

    public static function forget(): void
    {
        self::$on = null;
    }
}
