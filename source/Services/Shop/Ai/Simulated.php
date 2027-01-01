<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Faz todo o caminho sem falar com ninguém. O texto sai do que a pessoa escreveu; a foto não é lida. É o padrão. */
final class Simulated implements Provider
{
    public function real(): bool
    {
        return false;
    }

    public function ask(Question $question): Answer
    {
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
}
