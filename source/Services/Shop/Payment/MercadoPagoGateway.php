<?php

declare(strict_types=1);

namespace Source\Services\Shop\Payment;

use Source\Services\Shop\Http;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\Store;

/**
 * Mercado Pago pela Orders API (/v1/orders).
 *
 * Pix é gerado na própria loja. Cartão e boleto abrem o Checkout Pro
 * (processing_mode "manual"), então nenhum dado de cartão passa pela loja.
 * Contrato conferido no SDK oficial mercadopago/sdk-php 3.17.
 */
final class MercadoPagoGateway implements Gateway
{
    private const API = 'https://api.mercadopago.com';

    public function methods(): array
    {
        return [
            'pix' => ['label' => 'Pix', 'hint' => 'Aprovação em segundos.'],
            'card' => ['label' => 'Cartão ou boleto', 'hint' => 'Você termina o pagamento no Mercado Pago.'],
        ];
    }

    public function create(object $order, array $items, string $method, string $idempotencyKey): PaymentResult
    {
        [$first, $last] = array_pad(explode(' ', trim($order->customer_name), 2), 2, '');
        $document = (string)$order->customer_document;
        $body = [
            'type' => 'online',
            'total_amount' => $order->total,
            'external_reference' => $order->number,
            'description' => 'Pedido ' . $order->number,
            'payer' => array_filter([
                'email' => $order->customer_email,
                'first_name' => $first,
                'last_name' => $last,
                'identification' => $document ? ['type' => strlen($document) > 11 ? 'CNPJ' : 'CPF', 'number' => $document] : null,
            ]),
        ];
        if ($method === 'pix') {
            $body['processing_mode'] = 'automatic';
            $body['transactions'] = ['payments' => [[
                'amount' => $order->total,
                'payment_method' => ['id' => 'pix', 'type' => 'bank_transfer'],
                'expiration_time' => self::remaining($order),
            ]]];
        } else {
            $back = url("/pedido/{$order->public_token}");
            $body['processing_mode'] = 'manual';
            $body['capture_mode'] = 'automatic';
            $body['expiration_time'] = self::remaining($order);
            $body['config'] = [
                'online' => ['success_url' => $back, 'failure_url' => $back, 'pending_url' => $back, 'auto_return' => 'approved'],
                'payment_method' => self::installments(Money::cents($order->total)),
            ];
            // Um item só, com o total do pedido: desconto e frete não cabem na soma dos itens.
            $body['items'] = [['external_code' => $order->number, 'title' => 'Pedido ' . $order->number . ' - ' . CONF_SITE_NAME, 'quantity' => 1, 'unit_price' => $order->total]];
        }
        return self::translate($this->call('POST', '/v1/orders', $body, $idempotencyKey));
    }

    public function fetch(string $externalId): ?PaymentResult
    {
        return self::translate($this->call('GET', '/v1/orders/' . rawurlencode($externalId)));
    }

    public function refund(object $payment, string $idempotencyKey): bool
    {
        $this->call('POST', '/v1/orders/' . rawurlencode($payment->external_id) . '/refund', null, $idempotencyKey);
        return true;
    }

    /** Confere o HMAC do cabeçalho x-signature. O segredo fica em "Suas integrações > Webhooks". */
    public static function validSignature(string $signature, string $requestId, string $dataId, int $tolerance = 600): bool
    {
        $secret = Secrets::get('mercadopago')['webhook_secret'] ?? '';
        $parts = [];
        foreach (explode(',', $signature) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $parts[strtolower(trim($key))] = trim($value);
        }
        $time = $parts['ts'] ?? '';
        if ($secret === '' || !ctype_digit($time) || empty($parts['v1'])) {
            return false;
        }
        $seconds = strlen($time) > 11 ? intdiv((int)$time, 1000) : (int)$time;
        if (abs(time() - $seconds) > $tolerance) {
            return false;
        }
        // O id chega em maiúsculas e a documentação pede minúsculas no cálculo; as duas formas são aceitas.
        foreach (array_unique([$dataId, strtolower($dataId)]) as $id) {
            $manifest = ($id !== '' ? "id:{$id};" : '') . ($requestId !== '' ? "request-id:{$requestId};" : '') . "ts:{$time};";
            if (hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1'])) {
                return true;
            }
        }
        return false;
    }

    private static function translate(array $order): PaymentResult
    {
        $payment = $order['transactions']['payments'][0] ?? [];
        $status = match ($order['status'] ?? '') {
            'processed' => 'approved',
            'refunded' => 'refunded',
            'canceled', 'cancelled' => 'cancelled',
            'expired' => 'expired',
            'failed' => 'rejected',
            default => 'pending',
        };
        return new PaymentResult(
            $status,
            $order['id'] ?? null,
            Money::cents($order['total_paid_amount'] ?? $order['total_amount'] ?? null),
            $payment['payment_method']['qr_code'] ?? null,
            $order['checkout_url'] ?? null,
            $order['status_detail'] ?? null,
            $order['external_reference'] ?? null,
        );
    }

    /** O sem juros sai do mesmo cálculo que a loja mostra ao lado do preço. */
    private static function installments(int $cents): array
    {
        $plan = Pricing::installments($cents);
        return ['max_installments' => max(1, (int)Store::setting('payment.installments', '12'))]
            + ($plan ? ['installments' => ['interest_free' => ['type' => 'range', 'values' => [2, $plan['count']]]]] : []);
    }

    private static function remaining(object $order): string
    {
        return 'PT' . max(30, intdiv(strtotime($order->expires_at) - time(), 60)) . 'M';
    }

    private function call(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): array
    {
        $token = Secrets::get('mercadopago')['access_token'] ?? '';
        if ($token === '') {
            throw new \RuntimeException('Access token do Mercado Pago não configurado.');
        }
        $headers = ['Authorization' => "Bearer {$token}"] + ($idempotencyKey ? ['X-Idempotency-Key' => $idempotencyKey] : []);
        $response = Http::send($method, self::API . $path, $headers, $body);
        if ($response->status >= 400) {
            $detail = $response->json['errors'][0]['message'] ?? $response->json['message'] ?? 'sem detalhe';
            throw new \RuntimeException("Mercado Pago respondeu {$response->status}: {$detail}");
        }
        return $response->json;
    }
}
