<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Services\Shop\Erp\Bling;
use Source\Services\Shop\Erp\Sync;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Payment\AsaasGateway;
use Source\Services\Shop\Payment\MercadoPagoGateway;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\Secrets;

/**
 * Avisos dos provedores. Nunca confiam no conteúdo recebido: só registram que
 * há algo a conferir, e o worker consulta o provedor com as credenciais da loja.
 */
class Webhooks
{
    public function mercadoPago(): void
    {
        $body = $this->body();
        // O PHP troca o ponto por sublinhado ao ler ?data.id=.
        $signed = is_string($_GET['data_id'] ?? null) ? $_GET['data_id'] : '';
        $id = $signed ?: (string)($body['data']['id'] ?? '');
        if (!MercadoPagoGateway::validSignature((string)($_SERVER['HTTP_X_SIGNATURE'] ?? ''), (string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''), $signed)) {
            http_response_code(401);
            return;
        }
        if (preg_match('/^[A-Za-z0-9_-]{4,80}$/', $id) && (($_GET['type'] ?? $body['type'] ?? '') === 'order')) {
            Jobs::push('payment.refresh', ['provider' => 'mercadopago', 'external_id' => $id], "payment.refresh:{$id}");
        }
        http_response_code(200);
    }

    public function asaas(): void
    {
        if (!AsaasGateway::validToken((string)($_SERVER['HTTP_ASAAS_ACCESS_TOKEN'] ?? ''))) {
            http_response_code(401);
            return;
        }
        if ($id = AsaasGateway::subject($this->body())) {
            Jobs::push('payment.refresh', ['provider' => 'asaas', 'external_id' => $id], "payment.refresh:{$id}");
        }
        http_response_code(200);
    }

    /** O Mercado Livre não assina os avisos, por isso confere aplicativo e vendedor e limita a quantidade. */
    public function mercadoLivre(): void
    {
        $body = $this->body();
        $account = Secrets::get('mercadolivre');
        $known = !empty($account['user_id']) && (string)($body['user_id'] ?? '') === (string)$account['user_id'] && (string)($body['application_id'] ?? '') === (string)($account['client_id'] ?? '');
        if ($known && preg_match('~^/orders/(\d{5,25})$~', (string)($body['resource'] ?? ''), $match) && !RateLimit::exceeded('webhook-ml', 600, 60, 'all')) {
            Jobs::push('channel.order', ['channel' => 'mercadolivre', 'external_id' => $match[1]], "channel.order:{$match[1]}");
        }
        http_response_code(200);
    }

    /** O conteúdo só diz o que mudou: a fila consulta o Bling antes de alterar qualquer coisa. */
    public function bling(): void
    {
        $raw = $this->raw();
        if (!Bling::validSignature($raw, (string)($_SERVER['HTTP_X_BLING_SIGNATURE_256'] ?? ''))) {
            http_response_code(401);
            return;
        }
        $body = json_decode($raw, true);
        Sync::notice((string)($body['event'] ?? ''), (array)($body['data'] ?? []));
        http_response_code(200);
    }

    private function raw(): string
    {
        return (string)file_get_contents('php://input', false, null, 0, 65536);
    }

    private function body(): array
    {
        $body = json_decode($this->raw(), true);
        return is_array($body) ? $body : [];
    }
}
