<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Metas da compra: frete grátis, desconto e brinde a partir de um valor, na mesma barra.
 *
 * Aqui não há regra própria. Cada meta vem pronta de quem faz a conta do fechamento: Freight, Promotions e Gifts.
 */
final class Goals
{
    public const BAR = 'goals.bar';
    private const SHOWN = 3;

    /** @return array{key:string,kind:string,name:string,minimum:int,missing:int,won:bool,over:bool} over: outra vantagem maior tomou o lugar */
    public static function goal(string $key, string $kind, string $name, int $minimum, int $reached, bool $over = false): array
    {
        return ['key' => $key, 'kind' => $kind, 'name' => $name, 'minimum' => $minimum, 'missing' => max(0, $minimum - $reached), 'won' => $minimum <= $reached && !$over, 'over' => $over];
    }

    /** O que vale agora para uma compra com este valor em produtos, sem olhar peças. Serve para o lojista conferir no painel. */
    public static function simulate(int $products): object
    {
        $item = (object)['variant_id' => 0, 'product_id' => 0, 'quantity' => 1, 'unit' => $products, 'total' => $products, 'name' => '', 'options_json' => '{}', 'options_label' => '', 'status' => 'active'];
        return self::bar(self::sort([...Freight::goals($products), ...Promotions::goals($products, Promotions::best([$item])), ...Gifts::match([$item], $products)['goals']]));
    }

    /** @param list<array> $goals @return list<array> na ordem em que o cliente chega a cada uma */
    public static function sort(array $goals): array
    {
        usort($goals, static fn(array $a, array $b): int => [$a['missing'], $a['minimum']] <=> [$b['missing'], $b['minimum']]);
        return $goals;
    }

    /**
     * O que a barra mostra. "parts" são os pedaços, com o quanto cada um está cheio.
     *
     * @param list<array> $goals metas de Cart::summary(), já em ordem
     * @return object{parts:list<array>,won:list<string>,next:list<string>,missing:int,limited:list<array>}
     */
    public static function bar(array $goals): object
    {
        $goals = array_values(array_filter($goals, static fn(array $g): bool => !$g['over']));
        $won = array_values(array_filter($goals, static fn(array $g): bool => $g['won']));
        $ahead = array_values(array_filter($goals, static fn(array $g): bool => !$g['won']));
        $missing = $ahead[0]['missing'] ?? 0;
        $next = array_filter($ahead, static fn(array $g): bool => $g['missing'] === $missing);

        // O que vale para qualquer compra já está ganho e não ocupa um pedaço.
        // Metas do mesmo valor dividem um pedaço só.
        $steps = [];
        foreach ([...$won, ...$ahead] as $goal) {
            if ($goal['minimum'] > 0) {
                $step = "{$goal['minimum']}:{$goal['missing']}";
                $steps[$step] ??= ['minimum' => $goal['minimum'], 'missing' => $goal['missing'], 'won' => $goal['won'], 'keys' => [], 'kinds' => [], 'names' => []];
                $steps[$step]['keys'][] = $goal['key'];
                $steps[$step]['kinds'][] = $goal['kind'];
                $steps[$step]['names'][] = $goal['name'];
            }
        }
        $steps = array_values($steps);
        $done = count(array_filter($steps, static fn(array $g): bool => $g['won']));
        $start = max(0, min($done - 1, count($steps) - self::SHOWN));
        $parts = [];
        foreach (array_slice($steps, $start, self::SHOWN, true) as $i => $step) {
            $width = max(1, $step['minimum'] - ($steps[$i - 1]['minimum'] ?? 0));
            // Só o pedaço da próxima meta enche aos poucos; os seguintes esperam a vez.
            $parts[] = $step + ['fill' => $step['won'] ? 100 : ($i === $done ? intdiv(100 * max(0, $width - $step['missing']), $width) : 0)];
        }
        return (object)[
            'parts' => $parts, 'won' => array_column($won, 'name'), 'missing' => $missing,
            'next' => array_values(array_map(static fn(array $g): string => $g['name'] . (empty($g['instead']) ? '' : " no lugar de {$g['instead']}"), $next)),
            'limited' => array_values(array_filter([...$won, ...$next], static fn(array $g): bool => isset($g['left']))),
        ];
    }

    /**
     * Aviso para quem perdeu uma vantagem ao mudar o carrinho.
     *
     * @param array<string,string> $before metas ganhas na última vez: chave => nome
     * @return list<string>
     */
    public static function lost(array $before, array $goals): array
    {
        $now = array_column($goals, null, 'key');
        $notes = [];
        foreach ($before as $key => $name) {
            $goal = $now[$key] ?? null;
            if (!$goal) {
                $notes[] = "{$name} não está mais disponível para esta compra.";
            } elseif ($goal['missing'] > 0) {
                $notes[] = "Com a mudança no carrinho, {$name} saiu da compra. Faltam " . Money::format($goal['missing']) . ' para voltar a ganhar.';
            }
        }
        return $notes;
    }

    /** @return array<string,string> */
    public static function won(array $goals): array
    {
        return array_column(array_filter($goals, static fn(array $g): bool => $g['won']), 'name', 'key');
    }

    /** @param list<string> $names */
    public static function join(array $names): string
    {
        $last = array_pop($names);
        return $names ? implode(', ', $names) . " e {$last}" : (string)$last;
    }
}
