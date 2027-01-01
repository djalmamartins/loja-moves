<?php

declare(strict_types=1);

namespace Source\Services\Shop\Payment;

use Source\Services\Shop\Db;
use Source\Services\Shop\Http;
use Source\Services\Shop\Money;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/**
 * Asaas, API v3, com a conta do próprio lojista.
 *
 * Pix é gerado na página do pedido. Boleto abre a fatura e cartão abre o Asaas Checkout, então nenhum dado de cartão passa pela loja.
 * Contrato conferido em docs.asaas.com em 31/12/2026. A chave diz sozinha se é do ambiente de testes.
 */
final class AsaasGateway implements Gateway
{
    private const LIVE = 'https://api.asaas.com/v3';
    private const SANDBOX = 'https://api-sandbox.asaas.com/v3';
    private const EVENTS = ['PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED', 'PAYMENT_REFUNDED', 'PAYMENT_DELETED', 'PAYMENT_REPROVED_BY_RISK_ANALYSIS', 'CHECKOUT_PAID'];
    /** Dias a mais que o pedido com boleto espera: o pagamento feito no último dia ainda precisa compensar. */
    private const CLEARING_DAYS = 4;

    public function methods(): array
    {
        return [
            'pix' => ['label' => 'Pix', 'hint' => 'Aprovação em segundos.'],
            'card' => ['label' => 'Cartão de crédito', 'hint' => 'Você termina o pagamento no Asaas.'],
            'boleto' => ['label' => 'Boleto', 'hint' => 'O pagamento leva até 3 dias úteis para ser confirmado.'],
        ];
    }

    public static function sandbox(): bool
    {
        return str_starts_with(self::key(), '$aact_hmlg_');
    }

    public function create(object $order, array $items, string $method, string $idempotencyKey): PaymentResult
    {
        if ($method === 'card') {
            return $this->checkout($order, $idempotencyKey);
        }
        // O Asaas não reconhece repetição: a referência desta cobrança mostra se ela já foi criada.
        $reference = "{$order->number}:{$idempotencyKey}";
        $payment = null;
        foreach ($this->call('GET', '/payments?' . http_build_query(['externalReference' => $reference]))['data'] ?? [] as $row) {
            $payment = empty($row['deleted']) ? $row : $payment;
        }
        $day = date('Y-m-d', max(time(), strtotime((string)$order->expires_at)));
        $payment ??= $this->call('POST', '/payments', [
            'customer' => $this->customer($order), 'billingType' => $method === 'pix' ? 'PIX' : 'BOLETO', 'value' => (float)$order->total, 'dueDate' => $day,
            'description' => 'Pedido ' . $order->number . ' - ' . CONF_SITE_NAME, 'externalReference' => $reference,
            'daysAfterDueDateToRegistrationCancellation' => 0,
        ]);
        if ($method === 'boleto') {
            Db::run('UPDATE shop_orders SET expires_at=GREATEST(expires_at, :d) WHERE id=:id', ['d' => date('Y-m-d 23:59:59', strtotime($payment['dueDate'] . ' +' . self::CLEARING_DAYS . ' weekdays')), 'id' => $order->id]);
        }
        $result = self::translate($payment);
        return new PaymentResult(
            $result->status, $result->externalId, $result->amount,
            $method === 'pix' ? ($this->call('GET', "/payments/{$payment['id']}/pixQrCode")['payload'] ?? null) : null,
            $method === 'boleto' ? ($payment['invoiceUrl'] ?? null) : null,
            null, $result->reference,
        );
    }

    /** Página de cartão do Asaas, com as parcelas sem juros que a loja anuncia. */
    private function checkout(object $order, string $idempotencyKey): PaymentResult
    {
        $back = url("/pedido/{$order->public_token}");
        $plan = Pricing::installments(Money::cents($order->total));
        $answer = $this->call('POST', '/checkouts', [
            'billingTypes' => ['CREDIT_CARD'], 'chargeTypes' => $plan ? ['DETACHED', 'INSTALLMENT'] : ['DETACHED'],
            'minutesToExpire' => min(1440, max(10, intdiv(strtotime((string)$order->expires_at) - time(), 60))),
            'externalReference' => "{$order->number}:{$idempotencyKey}", 'callback' => ['successUrl' => $back, 'cancelUrl' => $back, 'expiredUrl' => $back],
            // Um item só, com o total do pedido: desconto e frete não cabem na soma dos itens.
            'items' => [['name' => 'Pedido ' . $order->number, 'description' => 'Compra em ' . mb_substr(CONF_SITE_NAME, 0, 100), 'quantity' => 1, 'value' => (float)$order->total, 'imageBase64' => self::picture()]],
            'customer' => $this->customer($order),
        ] + ($plan ? ['installment' => ['maxInstallmentCount' => $plan['count']]] : []));
        if (empty($answer['id'])) {
            throw new \RuntimeException('O Asaas não devolveu a página de pagamento.');
        }
        return new PaymentResult('pending', (string)$answer['id'], Money::cents($order->total), null, ($answer['link'] ?? '') ?: 'https://asaas.com/checkoutSession/show?id=' . rawurlencode((string)$answer['id']), null, $order->number);
    }

    public function fetch(string $externalId): ?PaymentResult
    {
        if (str_starts_with($externalId, 'pay_')) {
            $payment = $this->call('GET', '/payments/' . rawurlencode($externalId));
            // Parcela de uma compra no cartão: quem vale é a compra inteira.
            return empty($payment['checkoutSession']) ? self::translate($payment) : $this->fetch((string)$payment['checkoutSession']);
        }
        $rows = $this->session($externalId);
        if (!$rows) {
            return new PaymentResult('pending', $externalId);
        }
        $results = array_map(self::translate(...), $rows);
        $all = array_unique(array_map(static fn(PaymentResult $result): string => $result->status, $results));
        return new PaymentResult(
            // Com parcelas, todas são confirmadas juntas. Só uma devolução completa desfaz a compra.
            count($all) === 1 ? $all[0] : (in_array('approved', $all, true) ? 'approved' : 'pending'), $externalId,
            array_sum(array_map(static fn(PaymentResult $result): int => (int)$result->amount, $results)), reference: $results[0]->reference,
        );
    }

    public function refund(object $payment, string $idempotencyKey): bool
    {
        if ($payment->method === 'boleto') {
            // A devolução de boleto pede os dados bancários do cliente numa página do Asaas.
            return false;
        }
        $id = $payment->external_id;
        $installment = null;
        if (!str_starts_with($id, 'pay_')) {
            $row = $this->session($id)[0] ?? throw new \RuntimeException('O Asaas não encontrou o pagamento desta compra.');
            [$id, $installment] = [$row['id'], $row['installment'] ?? null];
        }
        // Uma resposta perdida pode ter devolvido o dinheiro: conferir antes evita pedir de novo.
        if ($this->fetch($payment->external_id)->status !== 'refunded') {
            $this->call('POST', $installment ? '/installments/' . rawurlencode($installment) . '/refund' : '/payments/' . rawurlencode($id) . '/refund', []);
        }
        return true;
    }

    /** Apaga a cobrança de um pedido que não vai mais ser pago, para o cliente não pagar por engano. */
    public function discard(string $externalId): void
    {
        if (str_starts_with($externalId, 'pay_')) {
            $this->call('DELETE', '/payments/' . rawurlencode($externalId));
        }
    }

    /** Cadastra na conta do lojista o endereço que recebe os avisos, com uma senha só desta loja. */
    public function listen(string $email): void
    {
        $address = url('/webhooks/asaas');
        $token = bin2hex(random_bytes(24));
        $current = null;
        foreach ($this->call('GET', '/webhooks')['data'] ?? [] as $row) {
            $current = ($row['url'] ?? '') === $address ? $row['id'] : $current;
        }
        // Gravada antes: o primeiro aviso pode chegar junto com a resposta.
        Secrets::exchange('asaas', static fn(array $now): array => ['webhook_token' => $token, 'listening' => false] + $now);
        $this->call($current ? 'PUT' : 'POST', '/webhooks' . ($current ? "/{$current}" : ''), [
            'name' => 'Loja ' . mb_substr(CONF_SITE_NAME, 0, 40), 'url' => $address, 'email' => $email, 'enabled' => true, 'interrupted' => false, 'apiVersion' => 3, 'authToken' => $token, 'sendType' => 'NON_SEQUENTIALLY', 'events' => self::EVENTS,
        ]);
        Secrets::exchange('asaas', static fn(array $now): array => ['listening' => true] + $now);
    }

    public static function validToken(string $token): bool
    {
        $expected = Secrets::get('asaas')['webhook_token'] ?? '';
        return $expected !== '' && hash_equals($expected, $token);
    }

    /** O que consultar por causa de um aviso, ou null quando ele não é de um pedido da loja. */
    public static function subject(array $body): ?string
    {
        $payment = (array)($body['payment'] ?? []);
        $ours = preg_match('/^[^:\s]{1,20}:[0-9a-f-]{36}$/', (string)($payment['externalReference'] ?? ''));
        $id = (string)(($body['checkout']['id'] ?? '') ?: (($payment['checkoutSession'] ?? '') ?: ($ours ? $payment['id'] ?? '' : '')));
        return preg_match('/^[A-Za-z0-9_-]{6,80}$/', $id) ? $id : null;
    }

    private function customer(object $order): string
    {
        $document = (string)$order->customer_document;
        if ($document === '') {
            throw new ShopException('Informe o CPF ou o CNPJ para pagar desta forma.');
        }
        foreach ($this->call('GET', '/customers?' . http_build_query(['cpfCnpj' => $document]))['data'] ?? [] as $row) {
            if (empty($row['deleted'])) {
                return (string)$row['id'];
            }
        }
        return (string)$this->call('POST', '/customers', array_filter([
            'name' => mb_substr((string)$order->customer_name, 0, 100), 'cpfCnpj' => $document, 'email' => (string)$order->customer_email, 'mobilePhone' => (string)$order->customer_phone,
            'postalCode' => (string)$order->ship_zipcode, 'address' => (string)$order->ship_street, 'addressNumber' => (string)$order->ship_number, 'complement' => (string)$order->ship_complement, 'province' => (string)$order->ship_district,
            // A loja já avisa o cliente, e cada aviso do Asaas é cobrado do lojista.
            'notificationDisabled' => true,
        ]))['id'];
    }

    /** @return list<array> cobranças criadas quando o cliente paga na página do cartão */
    private function session(string $id): array
    {
        return array_values(array_filter($this->call('GET', '/payments?' . http_build_query(['checkoutSession' => $id, 'limit' => 100]))['data'] ?? [], static fn(array $row): bool => empty($row['deleted'])));
    }

    private static function translate(array $payment): PaymentResult
    {
        $status = !empty($payment['deleted']) ? 'cancelled' : match ($payment['status'] ?? '') {
            // Contestação do cartão não muda o pedido sozinha: quem responde é o lojista, no Asaas.
            'RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH', 'REFUND_REQUESTED', 'REFUND_IN_PROGRESS', 'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE', 'AWAITING_CHARGEBACK_REVERSAL' => 'approved',
            'REFUNDED' => 'refunded',
            default => 'pending',
        };
        return new PaymentResult($status, $payment['id'] ?? null, Money::cents($payment['value'] ?? null), reference: explode(':', (string)($payment['externalReference'] ?? ''))[0] ?: null);
    }

    /** O checkout exige uma imagem por item. Um quadrado branco basta e não depende das fotos da loja. */
    private static function picture(): string
    {
        return 'iVBORw0KGgoAAAANSUhEUgAAAGQAAABkCAIAAAD/gAIDAAAAnUlEQVR42u3QMQEAAAwCIPuX1gr79kAEUs6iQJYsWbJkyVIgS5YsWbJkKZAlS5YsWbIUyJIlS5YsWQpkyZIlS5YsBbJkyZIlS5YCWbJkyZIlS4EsWbJkyZKlQJYsWbJkyVIgS5YsWbJkKZAlS5YsWbIUyJIlS5YsWQpkyZIlS5YsBbJkyZIlS5YCWbJkyZIlS4EsWbJkyZKlQJasbwMtw8Gd7V+EwwAAAABJRU5ErkJggg==';
    }

    private static function key(): string
    {
        return (string)(Secrets::get('asaas')['api_key'] ?? '');
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        if (self::key() === '') {
            throw new \RuntimeException('Chave de API do Asaas não configurada.');
        }
        // Um corpo vazio precisa ir como objeto, e não como lista.
        $response = Http::send($method, (self::sandbox() ? self::SANDBOX : self::LIVE) . $path, ['access_token' => self::key(), 'User-Agent' => 'Moveshop', 'Content-Type' => 'application/json'], $body === [] ? '{}' : $body);
        if ($response->status >= 400) {
            $detail = implode(' ', array_filter(array_map(static fn(mixed $error): string => is_array($error) ? (string)($error['description'] ?? '') : '', (array)($response->json['errors'] ?? []))));
            throw new \RuntimeException($response->status === 401 ? 'O Asaas recusou a chave de API. ' . $detail : "Asaas respondeu {$response->status}: " . ($detail ?: 'sem detalhe'));
        }
        return $response->json;
    }
}
