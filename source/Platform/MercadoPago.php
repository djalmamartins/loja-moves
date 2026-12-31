<?php

declare(strict_types=1);

namespace Source\Platform;

use Source\Services\Shop\Http;

/**
 * Assinaturas do Mercado Pago, sem plano associado e com pagamento pendente: o lojista confirma o cartão na página do
 * próprio Mercado Pago, e nenhum dado de cartão passa por aqui. Usa a conta da Moves, nunca a de uma loja.
 */
final class MercadoPago
{
    private const API = 'https://api.mercadopago.com';

    public function __construct(private string $token)
    {
        Vendor::load();
    }

    /** @return array assinatura criada, com id e init_point */
    public function subscribe(string $reference, string $reason, string $email, string $price, ?string $startsOn, string $back): array
    {
        return $this->call('POST', '/preapproval', [
            'reason' => $reason, 'external_reference' => $reference, 'payer_email' => $email, 'back_url' => $back, 'status' => 'pending',
            'auto_recurring' => ['frequency' => 1, 'frequency_type' => 'months', 'transaction_amount' => (float)$price, 'currency_id' => 'BRL'] + ($startsOn ? ['start_date' => "{$startsOn}T12:00:00.000-03:00"] : []),
        ], $reference);
    }

    public function subscription(string $id): array
    {
        return $this->call('GET', '/preapproval/' . rawurlencode($id));
    }

    public function price(string $id, string $price, string $reason): void
    {
        $this->call('PUT', '/preapproval/' . rawurlencode($id), ['reason' => $reason, 'auto_recurring' => ['transaction_amount' => (float)$price]]);
    }

    public function cancel(string $id): void
    {
        $this->call('PUT', '/preapproval/' . rawurlencode($id), ['status' => 'cancelled']);
    }

    /** @return list<array> cobranças da assinatura */
    public function charges(string $id): array
    {
        return array_values((array)($this->call('GET', '/authorized_payments/search?' . http_build_query(['preapproval_id' => $id, 'limit' => 50]))['results'] ?? []));
    }

    public function charge(string $id): array
    {
        return $this->call('GET', '/authorized_payments/' . rawurlencode($id));
    }

    private function call(string $method, string $path, ?array $body = null, string $key = ''): array
    {
        $response = Http::send($method, self::API . $path, ['Authorization' => "Bearer {$this->token}"] + ($key !== '' ? ['X-Idempotency-Key' => $key] : []), $body);
        if ($response->status >= 400) {
            $detail = mb_substr((string)($response->json['message'] ?? $response->json['error'] ?? 'sem detalhe'), 0, 300);
            // Pedido recusado não melhora repetindo; chave errada, excesso e queda do serviço melhoram.
            throw new MercadoPagoException("Mercado Pago respondeu {$response->status}: {$detail}", $response->status);
        }
        return $response->json;
    }
}
