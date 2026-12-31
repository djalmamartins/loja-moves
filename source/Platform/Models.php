<?php

declare(strict_types=1);

namespace Source\Platform;

/** Os modelos com que uma loja pode nascer, lidos das pastas de layout sem abrir loja nenhuma. */
final class Models
{
    /** @return array<string,array{name:string,group:string,cover:string}> */
    public static function all(): array
    {
        static $all = null;
        if ($all === null) {
            $all = [];
            foreach (glob(dirname(__DIR__, 2) . '/container/web/loja/layouts/*/layout.php') ?: [] as $file) {
                $layout = (array)require $file;
                $found = empty($layout['structure']) && !empty($layout['kit']) ? [basename(dirname($file)) => $layout] : [];
                $models = dirname($file) . '/modelos.php';
                foreach ($found + (is_file($models) ? (array)require $models : []) as $slug => $model) {
                    $cover = '/container/web/loja/layouts/' . basename(dirname($file)) . '/assets/' . (isset($found[$slug]) ? $model['cover'] ?? 'capa.webp' : "capas/{$slug}.webp");
                    $all[$slug] = ['cover' => $cover, 'name' => (string)$model['name'], 'group' => (string)($model['group'] ?? 'Outros')];
                }
            }
            uasort($all, static fn(array $a, array $b): int => [$a['group'], $a['name']] <=> [$b['group'], $b['name']]);
        }
        return $all;
    }

    public static function name(?string $slug): string
    {
        return $slug ? (self::all()[$slug]['name'] ?? $slug) : 'Padrão';
    }
}
