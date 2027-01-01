<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

use Source\Services\Shop\ShopException;

/** Faz todo o caminho sem falar com ninguém. O texto sai do que a pessoa escreveu; a foto não é lida. É o padrão. */
final class Simulated implements Provider
{
    public function real(): bool
    {
        return false;
    }

    public function company(): ?array
    {
        return null;
    }

    public function ask(Question $question): Answer
    {
        if ($question->kind === Usage::CHAT) {
            return new Answer(['text' => self::talk($question)], 'simulado');
        }
        $facts = $question->facts;
        $notes = trim((string)($facts['notes'] ?? ''));
        $lines = preg_split('/\R+|(?<=[.!?])\s+/u', $notes, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $name = trim((string)($facts['name'] ?? '')) ?: mb_substr(rtrim(trim(explode(',', $lines[0] ?? '')[0]), '.'), 0, 80) ?: 'Produto de exemplo';
        $categories = array_values(array_filter((array)($facts['categories'] ?? []), static fn(string $category): bool => mb_stripos("{$name} {$notes}", rtrim($category, 's')) !== false));
        return new Answer([
            'name' => mb_convert_case(mb_substr($name, 0, 1), MB_CASE_UPPER) . mb_substr($name, 1),
            'subtitle' => $lines ? rtrim(trim($lines[0]), '.') : '',
            'paragraphs' => $lines ? [implode(' ', array_map(static fn(string $line): string => rtrim(trim($line), '.') . '.', $lines))] : [],
            'highlights' => [],
            'attributes' => [],
            'categories' => $categories,
            'google_title' => $name,
            'google_description' => $lines ? rtrim(trim($lines[0]), '.') . '.' : '',
            'missing' => array_keys(array_filter(['Material' => '/\d+%|algod|poli|linho|couro|metal|madeira/iu', 'Medidas' => '/\d\s*(cm|mm|m|ml|g|kg)\b/iu'], static fn(string $known): bool => !preg_match($known, $notes))),
        ], 'simulado');
    }

    /** Atendente de exemplo: reconhece algumas palavras e usa as mesmas consultas da IA de verdade. */
    private static function talk(Question $question): string
    {
        $tools = array_column($question->tools, null, 'name');
        $ask = static function (string $name, array $input) use ($tools): array {
            try {
                return json_decode($tools[$name]->run($input), true);
            } catch (ShopException $error) {
                return ['erro' => $error->getMessage()];
            }
        };
        $text = $question->text;
        if (preg_match('/pessoa|atendente|humano|cancel|reclama|desconto/iu', $text)) {
            $ask('chamar_pessoa', ['motivo' => 'O cliente pediu uma pessoa']);
            return 'Isso eu deixo com uma pessoa da loja. Escolha aqui embaixo como prefere falar.';
        }
        $talk = implode(' ', array_column($question->history, 'text')) . ' ' . $text;
        if (preg_match('/pedido|\[e-mail\]/iu', $text)) {
            $order = preg_match_all('/\b[A-Z]{1,4}\d{4,}\b/iu', $talk, $found) ? $ask('ver_pedido', ['numero' => end($found[0])]) : ['erro' => 'Falta o número'];
            return isset($order['erro']) ? 'Para ver o pedido, preciso do número dele e do e-mail da compra.' : "O pedido {$order['pedido']} está assim: {$order['situacao']}." . (isset($order['rastreio']) ? " O código de rastreio é {$order['rastreio']}." : '');
        }
        if (preg_match('/\b\d{5}-?\d{3}\b/', $text, $zipcode)) {
            $freight = $ask('calcular_frete', ['cep' => $zipcode[0], 'produto' => 0]);
            return isset($freight['opcoes']) ? "Para o CEP {$zipcode[0]}: {$freight['opcoes'][0]['entrega']}, {$freight['opcoes'][0]['preco']}. {$freight['opcoes'][0]['prazo']}." : 'Para ver o frete, coloque o produto no carrinho e me mande o CEP de novo.';
        }
        $words = array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [], static fn(string $word): bool => mb_strlen($word) > 3);
        foreach (preg_split('/\n\n/', (string)($question->facts['guide'] ?? '')) ?: [] as $part) {
            if (preg_match('/^Pergunta: (.+)\nResposta: (.+)$/us', $part, $one)) {
                foreach ($words as $word) {
                    if (mb_strlen($word) > 4 && mb_stripos($one[1], mb_substr($word, 0, 5)) !== false) {
                        return $one[2];
                    }
                }
            }
        }
        $words = array_diff($words, ['vocês', 'voces', 'tem', 'para', 'quero', 'queria', 'gostaria', 'algum', 'alguma', 'loja', 'comprar', 'procuro', 'preciso', 'existe', 'mostra', 'qual', 'quais', 'quanto', 'custa', 'preço', 'esse', 'essa', 'mais']);
        $found = $words ? $ask('buscar_produtos', ['busca' => implode(' ', $words), 'preco_maximo' => 0])['produtos'] ?? [] : [];
        if (!$found) {
            return 'Não achei isso na loja. Conte de outro jeito o que você procura ou peça para falar com uma pessoa.';
        }
        return 'Encontrei na loja: ' . implode('; ', array_map(static fn(array $one): string => "{$one['nome']}, {$one['preco']}", array_slice($found, 0, 3))) . '.';
    }
}
