<?php

declare(strict_types=1);

namespace Source\Platform;

/** Os modelos com que uma loja pode nascer, lidos das pastas de layout sem abrir loja nenhuma. */
final class Models
{
    /** @return array<string,array{name:string,group:string,cover:string,uses:string,words:string,structure:string,about:string,color:string,accent:string,categories:list<string>}> */
    public static function all(): array
    {
        static $all = null;
        if ($all === null) {
            $all = [];
            $brand = (require dirname(__DIR__, 2) . '/config/cms.php')['color'];
            foreach (glob(dirname(__DIR__, 2) . '/container/web/loja/layouts/*/layout.php') ?: [] as $file) {
                $layout = (array)require $file;
                $found = empty($layout['structure']) && !empty($layout['kit']) ? [basename(dirname($file)) => $layout] : [];
                $models = dirname($file) . '/modelos.php';
                foreach ($found + (is_file($models) ? (array)require $models : []) as $slug => $model) {
                    $cover = '/container/web/loja/layouts/' . basename(dirname($file)) . '/assets/' . (isset($found[$slug]) ? $model['cover'] ?? 'capa.webp' : "capas/{$slug}.webp");
                    $colors = $model['colors'] ?? $model['theme'] ?? [];
                    $all[$slug] = [
                        'cover' => $cover, 'name' => (string)$model['name'], 'group' => (string)($model['group'] ?? 'Outros'), 'uses' => (string)($model['uses'] ?? $model['segment'] ?? ''), 'words' => (string)($model['words'] ?? ''),
                        'structure' => (string)$layout['name'], 'about' => (string)($layout['description'] ?? ''), 'color' => $colors['primary'] ?? $brand, 'accent' => $colors['accent'] ?? $brand,
                        'categories' => array_map('strval', array_keys($model['kit']['categories'] ?? [])),
                    ];
                }
            }
            uasort($all, static fn(array $a, array $b): int => [$a['group'], $a['name']] <=> [$b['group'], $b['name']]);
        }
        return $all;
    }

    /** Limites de um plano em palavras. */
    public static function limits(object $plan): string
    {
        $products = $plan->max_products === null ? 'produtos sem limite' : ((int)$plan->max_products === 1 ? '1 produto' : number_format((int)$plan->max_products, 0, ',', '.') . ' produtos');
        $team = $plan->max_team === null ? 'equipe sem limite' : ((int)$plan->max_team === 1 ? '1 pessoa' : number_format((int)$plan->max_team, 0, ',', '.') . ' pessoas');
        $space = $plan->max_space === null ? 'espaço sem limite' : Disk::space((int)$plan->max_space) . ' de espaço';
        return ucfirst("{$products}, {$team}, {$space}");
    }

    public static function name(?string $slug): string
    {
        return $slug ? (self::all()[$slug]['name'] ?? $slug) : 'Padrão';
    }
}
