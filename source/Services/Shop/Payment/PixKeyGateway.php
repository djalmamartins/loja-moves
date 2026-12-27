<?php

declare(strict_types=1);

namespace Source\Services\Shop\Payment;

use Source\Services\Shop\Money;
use Source\Services\Shop\Store;

/**
 * Pix direto na chave do lojista, sem intermediário e sem tarifa de gateway.
 * O código copia e cola é montado aqui, no padrão BR Code do Banco Central.
 * O banco não avisa a loja: o lojista confere o extrato e confirma no painel.
 */
final class PixKeyGateway implements Gateway
{
    public function methods(): array
    {
        return ['pix' => ['label' => 'Pix', 'hint' => 'Pague pelo app do banco. A loja confirma o recebimento.']];
    }

    public function create(object $order, array $items, string $method, string $idempotencyKey): PaymentResult
    {
        return new PaymentResult('pending', null, Money::cents($order->total), self::code(
            (string)Store::setting('payment.pix.key'),
            (string)Store::setting('payment.pix.name', CONF_SITE_NAME),
            (string)Store::setting('payment.pix.city', CONF_SITE_ADDR_CITY),
            Money::cents($order->total),
            $order->number
        ));
    }

    public function fetch(string $externalId): ?PaymentResult
    {
        return null;
    }

    public function refund(object $payment, string $idempotencyKey): bool
    {
        return false;
    }

    public static function code(string $key, string $name, string $city, int $cents, string $reference): string
    {
        $payload = self::field('00', '01')
            . self::field('26', self::field('00', 'br.gov.bcb.pix') . self::field('01', $key))
            . self::field('52', '0000')
            . self::field('53', '986')
            . self::field('54', Money::decimal($cents))
            . self::field('58', 'BR')
            . self::field('59', self::plain($name, 25))
            . self::field('60', self::plain($city, 15))
            . self::field('62', self::field('05', substr(preg_replace('/[^A-Za-z0-9]/', '', $reference), 0, 25) ?: '***'))
            . '6304';
        return $payload . self::crc16($payload);
    }

    private static function field(string $id, string $value): string
    {
        return $id . str_pad((string)strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    private static function plain(string $text, int $limit): string
    {
        $ascii = strtoupper((string)transliterator_transliterate('Any-Latin; Latin-ASCII', $text));
        return trim(substr(trim(preg_replace('/[^A-Z0-9 ]/', '', $ascii)), 0, $limit)) ?: 'NA';
    }

    /** CRC16/CCITT-FALSE, exigido no último campo do BR Code. */
    private static function crc16(string $payload): string
    {
        $crc = 0xFFFF;
        foreach (str_split($payload) as $char) {
            $crc ^= ord($char) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = $crc & 0x8000 ? ($crc << 1) ^ 0x1021 : $crc << 1;
                $crc &= 0xFFFF;
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
