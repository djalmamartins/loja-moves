<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * O ponto de partida que um modelo de loja traz para o seu ramo: categorias, opções de produto, campos da ficha,
 * textos e vantagens. Só acrescenta: o que a loja já tem, ou já foi editado no painel, fica como está.
 */
final class Starter
{
    private const BENEFITS = [
        'cart' => [['truck', 'Entrega na sua casa', 'calcule pelo CEP'], ['card', 'Pix e cartão', 'pagamento protegido'], ['swap', '7 dias para devolver', 'compras pela internet'], ['user', 'Fale com a gente', 'antes e depois da compra']],
        'quote' => [['user', 'Conversa direta', 'com quem faz o serviço'], ['box', 'Orçamento por escrito', 'antes de começar'], ['shield', 'Dados protegidos', 'usados só no atendimento']],
        'food' => [['truck', 'Entrega ou retirada', 'você escolhe no pedido'], ['card', 'Pix e cartão', 'pagamento protegido'], ['box', 'Embalado com cuidado', 'chega como saiu'], ['user', 'Fale com a gente', 'tire dúvidas do pedido']],
    ];

    /** Resumo para a tela do modelo. @return array{categories:int,inside:int,options:list<string>,attributes:list<string>}|null */
    public static function summary(string $slug): ?array
    {
        $kit = Layouts::all()[$slug]['kit'] ?? [];
        return $kit ? [
            'categories' => count($kit['categories']), 'inside' => array_sum(array_map('count', $kit['categories'])),
            'options' => array_keys($kit['options']), 'attributes' => array_column($kit['attributes'], 0),
        ] : null;
    }

    /** @return array{categories:int,home:bool} categorias criadas e se os textos da página inicial entraram */
    public static function apply(string $slug): array
    {
        $layout = Layouts::all()[$slug] ?? throw new ShopException('Esse layout não está instalado nesta loja.');
        $kit = $layout['kit'] ?: throw new ShopException('Esse layout não traz conteúdo de ramo.');
        $result = Db::transaction(static function () use ($kit, $layout): array {
            $options = array_map(static fn(array $values): array => ['values' => $values], $kit['options']);
            $attributes = array_map(static fn(array $field): array => ['label' => $field[0], 'hint' => $field[1]], $kit['attributes']);
            self::add('options', $options);
            self::add('attributes', $attributes);
            $home = !HomePage::draft() && !HomePage::versions();
            if ($home) {
                self::add('texts', $kit['texts'] + ['featured_eyebrow' => '', 'latest_eyebrow' => '', 'signature' => '']);
                if (Store::stored('site.benefits') === null) {
                    Store::set('site.benefits', self::json($kit['benefits'] ?? self::BENEFITS[$layout['sale'] !== 'cart' ? 'quote' : ($layout['structure'] === 'cardapio' ? 'food' : 'cart')]));
                }
            }
            $created = self::categories($kit['categories']);
            if ($home && !empty($kit['home'])) {
                Store::forget();
                HomePage::begin($kit['home'], "Página do modelo {$layout['name']}");
            }
            return ['categories' => $created, 'home' => $home];
        });
        Store::forget();
        return $result;
    }

    private static function categories(array $tree): int
    {
        $created = 0;
        $place = static function (string $name, ?int $parent, int $position) use (&$created): int {
            $here = Db::value('SELECT id FROM shop_categories WHERE name=:n AND ' . ($parent ? 'parent_id=:p' : 'parent_id IS NULL'), ['n' => $name] + ($parent ? ['p' => $parent] : []));
            if ($here) {
                return (int)$here;
            }
            $created++;
            return Db::insert('shop_categories', ['name' => $name, 'slug' => Catalog::uniqueSlug('shop_categories', $name), 'parent_id' => $parent, 'position' => $position]);
        };
        $next = (int)Db::value('SELECT COALESCE(MAX(position)+1, 0) FROM shop_categories WHERE parent_id IS NULL');
        foreach (array_keys($tree) as $i => $name) {
            $id = $place($name, null, $next + $i);
            foreach ($tree[$name] as $j => $child) {
                $place($child, $id, $j);
            }
        }
        return $created;
    }

    /** Soma ao que já está salvo, sem trocar nada. */
    private static function add(string $key, array $values): void
    {
        $saved = json_decode((string)Store::stored("site.{$key}"), true) ?: [];
        if ($values) {
            Store::set("site.{$key}", self::json($saved + $values));
        }
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
