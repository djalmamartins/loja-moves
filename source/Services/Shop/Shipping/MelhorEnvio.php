<?php

declare(strict_types=1);

namespace Source\Services\Shop\Shipping;

use Source\Services\Shop\Db;
use Source\Services\Shop\Http;
use Source\Services\Shop\Money;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** Correios, Jadlog e outras transportadoras pelo Melhor Envio, sem contrato próprio. */
final class MelhorEnvio implements Carrier
{
    public function quote(string $zipcode, string $state, array $items): array
    {
        $products = [];
        foreach ($items as $item) {
            $products[] = [
                'id' => $item->sku,
                'width' => (float)$item->width_cm,
                'height' => (float)$item->height_cm,
                'length' => (float)$item->length_cm,
                'weight' => (int)$item->weight_g / 1000,
                'insurance_value' => (float)$item->price,
                'quantity' => (int)$item->quantity,
            ];
        }
        $body = [
            'from' => ['postal_code' => $this->origin()],
            'to' => ['postal_code' => $zipcode],
            'products' => $products,
            'options' => ['receipt' => false, 'own_hand' => false],
        ];
        if ($services = preg_replace('/[^\d,]/', '', (string)Store::setting('shipping.melhorenvio.services'))) {
            $body['services'] = $services;
        }
        $response = $this->call('POST', '/api/v2/me/shipment/calculate', $body);
        $extraDays = (int)Store::setting('shipping.handling_days', '1');
        $quotes = [];
        foreach ($response as $service) {
            // Serviços que não atendem o trecho voltam na lista com "error" e sem preço.
            if (!is_array($service) || !empty($service['error']) || !isset($service['id'], $service['price'])) {
                continue;
            }
            $quotes[] = new Quote(
                'melhorenvio',
                (string)$service['id'],
                trim(($service['company']['name'] ?? '') . ' ' . ($service['name'] ?? '')),
                Money::cents($service['custom_price'] ?? $service['price']),
                (int)($service['custom_delivery_time'] ?? $service['delivery_time'] ?? 0) + $extraDays
            );
        }
        return $quotes;
    }

    /** Coloca o envio no carrinho do Melhor Envio. A compra da etiqueta, que gasta saldo, fica com o lojista. */
    public function sendToCart(object $order, array $items): string
    {
        $volume = ['weight' => 0.0, 'height' => 0.0, 'width' => 0.0, 'length' => 0.0];
        $products = [];
        foreach ($items as $item) {
            $variant = Db::one('SELECT * FROM shop_variants WHERE id=:id', ['id' => $item->variant_id]);
            if (!$variant) {
                throw new ShopException("O item {$item->sku} não existe mais no catálogo. Gere a etiqueta direto no Melhor Envio.");
            }
            $volume['weight'] += (int)$variant->weight_g * (int)$item->quantity / 1000;
            $volume['height'] += (float)$variant->height_cm * (int)$item->quantity;
            $volume['width'] = max($volume['width'], (float)$variant->width_cm);
            $volume['length'] = max($volume['length'], (float)$variant->length_cm);
            $products[] = ['name' => $item->name, 'quantity' => (int)$item->quantity, 'unitary_value' => (float)$item->unit_price];
        }
        $response = $this->call('POST', '/api/v2/me/cart', [
            'service' => (int)$order->shipping_service,
            'from' => [
                'name' => CONF_SITE_NAME, 'phone' => preg_replace('/\D/', '', CONF_SITE_PHONE), 'email' => CONF_MAIL_SUPPORT,
                'document' => preg_replace('/\D/', '', (string)Store::setting('store.document')),
                'address' => CONF_SITE_ADDR_STREET, 'number' => CONF_SITE_ADDR_NUMBER, 'complement' => CONF_SITE_ADDR_COMPLEMENT,
                'district' => CONF_SITE_ADDR_DISTRICT, 'city' => CONF_SITE_ADDR_CITY, 'state_abbr' => CONF_SITE_ADDR_STATE, 'postal_code' => $this->origin(),
            ],
            'to' => [
                'name' => $order->customer_name, 'phone' => $order->customer_phone, 'email' => $order->customer_email, 'document' => $order->customer_document,
                'address' => $order->ship_street, 'number' => $order->ship_number, 'complement' => $order->ship_complement, 'district' => $order->ship_district,
                'city' => $order->ship_city, 'state_abbr' => $order->ship_state, 'postal_code' => $order->ship_zipcode,
            ],
            'products' => $products,
            'volumes' => [$volume],
            'options' => ['insurance_value' => (float)$order->subtotal, 'receipt' => false, 'own_hand' => false],
        ]);
        return (string)($response['protocol'] ?? $response['id'] ?? '');
    }

    private function origin(): string
    {
        $zipcode = preg_replace('/\D/', '', (string)(Store::setting('shipping.origin_zipcode') ?: CONF_SITE_ADDR_ZIPCODE));
        if (strlen($zipcode) !== 8) {
            throw new \RuntimeException('CEP de origem não configurado.');
        }
        return $zipcode;
    }

    private function call(string $method, string $path, array $body): array
    {
        $token = Secrets::get('melhorenvio')['token'] ?? '';
        if ($token === '') {
            throw new \RuntimeException('Token do Melhor Envio não configurado.');
        }
        $host = Store::enabled('shipping.melhorenvio.sandbox') ? 'https://sandbox.melhorenvio.com.br' : 'https://melhorenvio.com.br';
        $contact = CONF_MAIL_SUPPORT ?: CONF_MAIL_SENDER['address'];
        $response = Http::send($method, $host . $path, ['Authorization' => "Bearer {$token}", 'User-Agent' => CONF_SITE_NAME . " ({$contact})"], $body);
        if ($response->status >= 400) {
            throw new \RuntimeException("Melhor Envio respondeu {$response->status}: " . ($response->json['message'] ?? 'sem detalhe'));
        }
        return $response->json;
    }
}
