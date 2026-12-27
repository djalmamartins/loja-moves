<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Sites\Sites;

/**
 * Identidade e ajustes da loja instalada.
 *
 * O perfil em config/lojas/{slug}.php traz o que muda de um nicho para outro:
 * marca, cores, textos, opções de variação e atributos de produto. Os ajustes
 * feitos no painel ficam em shop_settings e site_settings e têm precedência sobre o perfil.
 */
final class Store
{
    private static ?array $profile = null;
    private static ?array $settings = null;

    public static function slug(): string
    {
        return Sites::context()->profile ?: (getenv('STORE_PROFILE') ?: 'loja-da-tribo');
    }

    public static function load(string $slug): array
    {
        if (!preg_match('/^[a-z0-9-]+$/', $slug)) {
            throw new \RuntimeException('Perfil de loja inválido.');
        }
        $file = dirname(__DIR__, 3) . "/config/lojas/{$slug}.php";
        if (!is_file($file)) {
            throw new \RuntimeException("Perfil de loja não encontrado: {$slug}");
        }
        return require $file;
    }

    /** Lê o perfil por caminho: Store::profile('brand.name'). */
    public static function profile(string $path, mixed $default = null): mixed
    {
        self::$profile ??= self::customize(self::original());
        $value = self::$profile;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }
        return $value;
    }

    /** O perfil da loja com o layout em uso, sem as edições do painel. */
    public static function original(): array
    {
        return Layouts::dress(self::load(self::slug()));
    }

    /** Troca partes do perfil só nesta resposta, para a prévia do editor. Nada é gravado. */
    public static function pretend(array $texts, ?string $picture): void
    {
        self::profile('texts');
        self::$profile['texts'] = array_replace(self::$profile['texts'] ?? [], $texts);
        self::$profile['newsletter_image'] = $picture;
    }

    /** Veste um visual só nesta resposta, para a prévia. Nada é gravado. */
    public static function tryOn(string $key, array $data): void
    {
        self::profile($key);
        self::$profile[$key] = $key === 'brand' ? array_replace_recursive(self::original()['brand'], $data) : $data;
    }

    /** Aplica por cima do perfil o que foi editado no painel. */
    private static function customize(array $profile): array
    {
        foreach (self::saved() as $name => $value) {
            if (!str_starts_with($name, 'site.')) {
                continue;
            }
            $key = substr($name, 5);
            $value = json_decode((string)$value, true);
            $profile[$key] = match ($key) {
                'texts' => array_replace($profile['texts'] ?? [], (array)$value),
                // Opções e campos de ficha trazidos por um modelo se somam aos do perfil, nunca trocam.
                'options', 'attributes' => (array)($profile[$key] ?? []) + (array)$value,
                'brand' => array_replace_recursive($profile['brand'], Layouts::fitting((array)$value)),
                default => $value,
            };
        }
        return $profile;
    }

    private static function saved(): array
    {
        if (self::$settings === null) {
            self::$settings = [];
            foreach (Db::all('SELECT name, value FROM shop_settings') as $row) {
                self::$settings[$row->name] = $row->value;
            }
            // Página inicial, menus e aparência são de cada site. O resto é da loja.
            foreach (Db::all('SELECT name, value FROM site_settings WHERE site_id=:s', ['s' => Sites::context()->id]) as $row) {
                self::$settings[$row->name] = $row->value;
            }
        }
        return self::$settings;
    }

    /** Só o que está gravado no banco, sem o valor inicial do perfil. */
    public static function stored(string $name): ?string
    {
        return self::saved()[$name] ?? null;
    }

    public static function setting(string $name, ?string $default = null): ?string
    {
        return self::saved()[$name] ?? self::profile('settings', [])[$name] ?? $default;
    }

    public static function enabled(string $name): bool
    {
        return self::setting($name) === '1';
    }

    public static function set(string $name, ?string $value): void
    {
        if (preg_match('/^(site|layout|banners)\./', $name)) {
            Db::run('INSERT INTO site_settings (site_id, name, value) VALUES (:s, :n, :v) ON DUPLICATE KEY UPDATE value=VALUES(value)', ['s' => Sites::context()->id, 'n' => $name, 'v' => $value]);
        } else {
            Db::run('INSERT INTO shop_settings (name, value) VALUES (:n, :v) ON DUPLICATE KEY UPDATE value=VALUES(value)', ['n' => $name, 'v' => $value]);
        }
        if (self::$settings !== null) {
            self::$settings[$name] = $value;
        }
        if (str_starts_with($name, 'site.')) {
            self::$profile = null;
        }
    }

    public static function forget(): void
    {
        self::$profile = null;
        self::$settings = null;
    }
}
