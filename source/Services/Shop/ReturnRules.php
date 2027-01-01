<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Prazos e escolhas da loja para troca e devolução.
 *
 * O mínimo da lei não pode ser reduzido: sete dias para desistir e a garantia legal. A política da loja lê os mesmos números.
 */
final class ReturnRules
{
    public const DEFAULTS = ['returns.regret_days' => 7, 'returns.defect_days' => 90, 'returns.size_days' => 30, 'returns.credit_days' => 365];

    /** Menor e maior valor aceitos em cada prazo. */
    public const LIMITS = ['returns.regret_days' => [7, 365], 'returns.defect_days' => [90, 730], 'returns.size_days' => [0, 365], 'returns.credit_days' => [90, 730]];

    public static function regretDays(): int
    {
        return self::days('returns.regret_days');
    }

    public static function defectDays(): int
    {
        return self::days('returns.defect_days');
    }

    /** Zero quando a loja não troca por tamanho ou cor. */
    public static function sizeDays(): int
    {
        return self::days('returns.size_days');
    }

    public static function creditDays(): int
    {
        return self::days('returns.credit_days');
    }

    /** Quem paga a volta na troca por tamanho. @return 'store'|'customer' */
    public static function sizeFreight(): string
    {
        return Store::setting('returns.size_freight') === 'customer' ? 'customer' : 'store';
    }

    /** Como mandar a peça, escrito pela loja uma vez e oferecido a cada aprovação. */
    public static function instructions(): string
    {
        return trim((string)Store::setting('returns.instructions'));
    }

    /** @param array<string,string> $typed chaves de LIMITS sem o prefixo, mais size_freight e instructions */
    public static function save(array $typed): void
    {
        $ready = [];
        foreach (self::LIMITS as $name => [$least, $most]) {
            $value = trim($typed[substr($name, 8)] ?? '');
            if (!ctype_digit($value) || (int)$value < $least || (int)$value > $most) {
                throw new ShopException(['returns.regret_days' => 'Arrependimento', 'returns.defect_days' => 'Defeito ou erro', 'returns.size_days' => 'Troca por tamanho ou cor', 'returns.credit_days' => 'Validade do vale'][$name] . ": use de {$least} a {$most} dias.");
            }
            $ready[$name] = (string)(int)$value;
        }
        $text = trim(str_replace("\r\n", "\n", $typed['instructions'] ?? ''));
        if (mb_strlen($text) > 1000) {
            throw new ShopException('As instruções passaram de 1.000 letras.');
        }
        foreach ($ready + ['returns.size_freight' => ($typed['size_freight'] ?? '') === 'customer' ? 'customer' : 'store', 'returns.instructions' => $text] as $name => $value) {
            Store::set($name, $value);
        }
    }

    /** O último dia do prazo. O dia do recebimento não conta. Null quando não se sabe quando o pedido chegou, e aí o prazo não barra. */
    public static function until(object $order, int $days): ?\DateTimeImmutable
    {
        return $order->delivered_at ? (new \DateTimeImmutable($order->delivered_at))->setTime(0, 0)->modify("+{$days} days") : null;
    }

    public static function open(object $order, int $days): bool
    {
        $until = self::until($order, $days);
        return $days > 0 && ($until === null || $until >= new \DateTimeImmutable('today'));
    }

    private static function days(string $name): int
    {
        [$least, $most] = self::LIMITS[$name];
        $value = Store::setting($name);
        return max($least, min($most, $value === null || $value === '' ? self::DEFAULTS[$name] : (int)$value));
    }
}
