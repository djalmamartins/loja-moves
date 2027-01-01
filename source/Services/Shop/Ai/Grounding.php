<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Confere a resposta contra o que a loja informou. A regra escrita para a IA pode falhar; esta conta não. */
final class Grounding
{
    /** Uma foto não prova nada disto, então só vale quando a loja escreveu. */
    private const CLAIMS = ['algodao', 'poliester', 'elastano', 'poliamida', 'nylon', 'viscose', 'linho', 'seda', 'couro', 'camurca', 'cashmere', 'malha', 'lycra', 'suplex', 'neoprene', 'bambu', 'aco inox', 'inox', 'de ouro', 'a ouro', 'de prata', 'organico', 'organica', 'sustentavel', 'reciclado', 'reciclada', 'vegano', 'vegana', 'impermeavel', 'antialergico', 'antialergica', 'hipoalergenico', 'hipoalergenica', 'protecao uv', 'importado', 'importada', 'original', 'autentico', 'autentica', 'garantia', 'certificado', 'certificada', 'anvisa', 'inmetro', 'frete gratis', 'gratis', 'desconto', 'promocao', 'pronta entrega', 'feito a mao', 'artesanal', 'exclusivo', 'exclusiva', 'edicao limitada'];

    private readonly string $source;
    /** @var list<string> */
    private readonly array $numbers;
    public bool $cut = false;

    public function __construct(string $source)
    {
        $this->source = self::plain($source);
        $this->numbers = self::numbers($this->source);
    }

    public function holds(string $text): bool
    {
        $plain = self::plain($text);
        if (array_diff(self::numbers($plain), $this->numbers)) {
            return false;
        }
        foreach (self::CLAIMS as $claim) {
            if (self::has($plain, $claim) && !self::has($this->source, $claim)) {
                return false;
            }
        }
        return true;
    }

    /** O texto sem as frases que afirmam o que a loja não disse. */
    public function keep(string $text): string
    {
        $kept = [];
        foreach (preg_split('/(?<=[.!?])\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $sentence) {
            if ($this->holds($sentence)) {
                $kept[] = $sentence;
            } else {
                $this->cut = true;
            }
        }
        return implode(' ', $kept);
    }

    /** Para a ficha do produto: cada palavra precisa estar no que a loja escreveu. */
    public function quoted(string $value): string
    {
        $words = preg_split('/[^a-z0-9%]+/', self::plain($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            if (!self::has($this->source, $word)) {
                $this->cut = true;
                return '';
            }
        }
        return $words ? trim($value) : '';
    }

    private static function has(string $text, string $words): bool
    {
        return (bool)preg_match('/(?<![a-z0-9])' . preg_quote($words, '/') . '(?![a-z0-9])/', $text);
    }

    /** @return list<string> */
    private static function numbers(string $text): array
    {
        preg_match_all('/\d+(?:[.,]\d+)?/', $text, $found);
        return array_map(static fn(string $number): string => str_replace(',', '.', $number), $found[0]);
    }

    private static function plain(string $text): string
    {
        $text = mb_strtolower(html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return strtr($text, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
    }
}
