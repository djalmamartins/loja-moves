<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Services\Shop\Consents;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\Requests;
use Source\Services\Shop\ShopException;

/** Pedido sobre dados pessoais e registro da escolha de cookies. */
class Privacy extends Base
{
    public function request(?array $data): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $this->privatePage();
            $this->page('privacy', ['title' => 'Seus dados pessoais', 'index' => false], ['customer' => $this->customer()]);
            return;
        }
        $this->submit($data, function () use ($data): array {
            if (RateLimit::exceeded('privacy-request', 5, 3600)) {
                throw new ShopException('Muitas solicitações seguidas. Tente de novo em uma hora.');
            }
            $text = static fn(string $key): string => is_string($data[$key] ?? null) ? strip_tags($data[$key]) : '';
            $request = Requests::open($text('kind'), $text('name'), $text('email'), $text('message'));
            // A mesma resposta para quem tem e para quem não tem cadastro: a tela não conta quem é cliente.
            return ['success' => "Recebemos. Protocolo {$request->protocol}. A resposta chega por e-mail em até " . Requests::DAYS . ' dias.'];
        });
    }

    /** A tela não espera por este registro. Uma falha aqui nunca liga nem desliga a medição. */
    public function choose(?array $data): void
    {
        http_response_code(204);
        if (!in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin', 'none'], true) || RateLimit::exceeded('cookie-choice', 60, 3600)) {
            return;
        }
        Consents::record(is_string($data['visitor'] ?? null) ? $data['visitor'] : '', (array)$data);
    }
}
