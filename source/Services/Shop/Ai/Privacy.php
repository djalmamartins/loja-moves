<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Tira da conversa os dados pessoais antes de gravar e antes de enviar. Pega os formatos comuns, não todo texto possível. */
final class Privacy
{
    private const EMAIL = '/[\p{L}0-9._%+\-]+@[\p{L}0-9.\-]+\.\p{L}{2,}/u';

    public static function mask(string $text): string
    {
        $text = (string)preg_replace(self::EMAIL, '[e-mail]', $text);
        $text = (string)preg_replace('/\b(senha|cvv|cvc|c[oó]digo de seguran[cç]a)(\s*(?:[eé]|:|=)?\s*)\S+/iu', '$1$2[apagado]', $text);
        $text = (string)preg_replace('/\b(rua|r\.|avenida|av\.?|travessa|alameda|rodovia|pra[cç]a|estrada)\s+[\p{L}0-9 .\'ºª]{2,60}?,?\s*(?:n[º°o.]*\s*)?\d{1,5}\b(?![.,]?\d)/iu', '[endereço]', $text);
        $text = (string)preg_replace_callback('~(?<![\p{L}\d])[\dA-Z]{2}\.?[\dA-Z]{3}\.?[\dA-Z]{3}/?[\dA-Z]{4}-?\d{2}(?![\p{L}\d])~iu', static fn(array $found): string => is_document($found[0]) ? '[documento]' : $found[0], $text);
        return (string)preg_replace_callback('/(?<![\d\p{L}])\+?\(?\d[\d .\-\/()]{8,24}\d(?!\d)/u', static function (array $found): string {
            $digits = strlen((string)preg_replace('/\D/', '', $found[0]));
            return match (true) {
                $digits === 11 && self::document($found[0]), $digits === 14 && str_contains($found[0], '/') => '[documento]',
                $digits >= 13 => '[número apagado]',
                $digits >= 10 => '[telefone]',
                default => $found[0],
            };
        }, $text);
    }

    /** O último e-mail escrito. Fica só na sessão, para a própria loja procurar o pedido. */
    public static function email(string $text): ?string
    {
        return preg_match_all(self::EMAIL, $text, $found) ? mb_strtolower((string)end($found[0])) : null;
    }

    private static function document(string $typed): bool
    {
        $digits = (string)preg_replace('/\D/', '', $typed);
        foreach ([9, 10] as $length) {
            $sum = 0;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int)$digits[$i] * ($length + 1 - $i);
            }
            if ((int)$digits[$length] !== ($sum * 10 % 11) % 10) {
                return false;
            }
        }
        return true;
    }
}
