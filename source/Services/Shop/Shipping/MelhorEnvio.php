<?php

declare(strict_types=1);

namespace Source\Services\Shop\Shipping;

use Source\Services\Shop\Db;
use Source\Services\Shop\Http;
use Source\Services\Shop\Money;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** Jadlog, Correios e outras transportadoras pelo Melhor Envio, sem contrato próprio. */
final class MelhorEnvio implements LabelCarrier
{
    /** Serviços conhecidos, usados até a lista atual ser buscada com o token. */
    private const SERVICES = [
        3 => 'Jadlog .Package', 4 => 'Jadlog .Com', 27 => 'Jadlog .Package Centralizado', 1 => 'Correios PAC', 2 => 'Correios SEDEX', 17 => 'Correios Mini Envios',
        31 => 'Loggi Express', 32 => 'Loggi Coleta', 33 => 'JeT Standard', 35 => 'Total Express Standard',
        12 => 'LATAM Cargo éFácil', 15 => 'Azul Cargo Express Expresso', 16 => 'Azul Cargo Express e-commerce', 22 => 'Buslog Rodoviário',
    ];

    /** Exigem escolher a agência de postagem, o que a loja ainda não faz. */
    private const NEEDS_AGENCY = '/centralizado|latam|azul|buslog/i';

    private const SINGLE_VOLUME = '/correios|j&t|jet|loggi|total express|imile/i';

    private const STATUS = [
        'pending' => 'cart', 'paid' => 'paid', 'released' => 'paid', 'generated' => 'generated', 'posted' => 'posted', 'delivered' => 'delivered',
        'undelivered' => 'undelivered', 'canceled' => 'cancelled', 'cancelled' => 'cancelled', 'expired' => 'cancelled',
    ];

    public function sandbox(): bool
    {
        return Store::enabled('shipping.melhorenvio.sandbox');
    }

    /** @return array<int,string> serviços para escolher no painel */
    public static function services(): array
    {
        $saved = json_decode((string)Store::setting('shipping.melhorenvio.catalog'), true);
        return is_array($saved) && $saved ? $saved : self::SERVICES;
    }

    public static function sellsLabel(string $service): bool
    {
        return !preg_match(self::NEEDS_AGENCY, self::services()[(int)$service] ?? self::SERVICES[(int)$service] ?? '');
    }

    /** Guarda a lista atual de serviços do Melhor Envio. */
    public function refreshServices(): void
    {
        $services = [];
        foreach ($this->call('GET', '/api/v2/me/shipment/services') as $service) {
            if (is_array($service) && isset($service['id'], $service['name'])) {
                $services[(int)$service['id']] = trim(strip_tags(($service['company']['name'] ?? '') . ' ' . $service['name']));
            }
        }
        if ($services) {
            asort($services);
            Store::set('shipping.melhorenvio.catalog', json_encode($services, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
    }

    public function quote(string $zipcode, string $state, array $items): array
    {
        $extraDays = (int)Store::setting('shipping.handling_days', '1');
        $quotes = [];
        foreach ($this->calculate($zipcode, $items, preg_replace('/[^\d,]/', '', (string)Store::setting('shipping.melhorenvio.services'))) as $service) {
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

    /** @return list<array> só os serviços que atendem o trecho */
    private function calculate(string $zipcode, array $items, string $services): array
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
        if ($services !== '') {
            $body['services'] = $services;
        }
        $response = $this->call('POST', '/api/v2/me/shipment/calculate', $body);
        // Com um serviço só, a resposta pode vir sem a lista em volta.
        $response = isset($response['id']) ? [$response] : $response;
        // Serviços que não atendem o trecho voltam na lista com "error" e sem preço.
        return array_values(array_filter($response, static fn($service): bool => is_array($service) && empty($service['error']) && isset($service['id'], $service['price'])));
    }

    public function prepare(object $order, array $items, ?string $invoiceKey): object
    {
        if (!self::sellsLabel((string)$order->shipping_service)) {
            throw new ShopException("{$order->shipping_label} pede a escolha de uma agência. Gere esta etiqueta no site do Melhor Envio.");
        }
        $measured = $products = [];
        foreach ($items as $item) {
            $variant = Db::one('SELECT sku, price, weight_g, length_cm, width_cm, height_cm FROM shop_variants WHERE id=:id', ['id' => $item->variant_id]);
            if (!$variant) {
                throw new ShopException("O item {$item->sku} não existe mais no catálogo. Gere a etiqueta direto no Melhor Envio.");
            }
            // O brinde sai de graça para o cliente, mas viaja com o valor que tem.
            $variant->price = $item->gift ? $variant->price : $item->unit_price;
            $variant->quantity = $item->quantity;
            $measured[] = $variant;
            $products[] = ['name' => $item->name, 'quantity' => (int)$item->quantity, 'unitary_value' => (float)$variant->price];
        }
        $from = $this->sender($invoiceKey !== null);
        $to = $this->recipient($order);
        $service = $this->calculate($order->ship_zipcode, $measured, (string)(int)$order->shipping_service)[0]
            ?? throw new ShopException("{$order->shipping_label} não atende mais este trecho com o peso e as medidas do pedido.");
        // Os volumes são os mesmos da cotação, para o preço não mudar na etiqueta.
        $volumes = [];
        foreach ($service['packages'] ?? [] as $package) {
            $size = $package['dimensions'] ?? [];
            if (isset($size['height'], $size['width'], $size['length'], $package['weight'])) {
                $volumes[] = ['height' => (float)$size['height'], 'width' => (float)$size['width'], 'length' => (float)$size['length'], 'weight' => (float)$package['weight']];
            }
        }
        $volumes = $volumes ?: [self::stack($measured)];
        if (count($volumes) > 1 && preg_match(self::SINGLE_VOLUME, (string)$order->shipping_label)) {
            throw new ShopException("Este pedido precisa de " . count($volumes) . " pacotes, e {$order->shipping_label} aceita um por etiqueta. Gere as etiquetas no site do Melhor Envio.");
        }
        $options = ['insurance_value' => (float)$order->subtotal, 'receipt' => false, 'own_hand' => false, 'reverse' => false, 'non_commercial' => $invoiceKey === null, 'platform' => CONF_SITE_NAME, 'tags' => [['tag' => $order->number, 'url' => url("/painel/loja/pedido/{$order->id}")]]];
        if ($invoiceKey !== null) {
            $options['invoice'] = ['key' => $invoiceKey];
        }
        $response = $this->call('POST', '/api/v2/me/cart', [
            'service' => (int)$order->shipping_service, 'from' => $from, 'to' => $to, 'products' => $products, 'volumes' => $volumes, 'options' => $options,
        ]);
        if (empty($response['id']) || !isset($response['price'])) {
            throw new CarrierException('O Melhor Envio não devolveu a etiqueta. Confira o carrinho no site deles.', true);
        }
        return (object)['id' => (string)$response['id'], 'protocol' => (string)($response['protocol'] ?? ''), 'price' => Money::cents($response['price'])];
    }

    /** Pilha simples, para quando a cotação não diz como embalou. */
    private static function stack(array $items): array
    {
        $volume = ['height' => 0.0, 'width' => 0.0, 'length' => 0.0, 'weight' => 0.0];
        foreach ($items as $item) {
            $volume['weight'] += (int)$item->weight_g * (int)$item->quantity / 1000;
            $volume['height'] += (float)$item->height_cm * (int)$item->quantity;
            $volume['width'] = max($volume['width'], (float)$item->width_cm);
            $volume['length'] = max($volume['length'], (float)$item->length_cm);
        }
        return $volume;
    }

    private function sender(bool $commercial): array
    {
        $document = preg_replace('/\D/', '', (string)Store::setting('store.document'));
        $register = preg_replace('/[^\dA-Za-z]/', '', (string)Store::setting('store.state_register'));
        $from = [
            'name' => CONF_SITE_NAME, 'phone' => preg_replace('/\D/', '', CONF_SITE_PHONE), 'email' => CONF_MAIL_SUPPORT,
            'address' => CONF_SITE_ADDR_STREET, 'number' => CONF_SITE_ADDR_NUMBER, 'complement' => CONF_SITE_ADDR_COMPLEMENT,
            'district' => CONF_SITE_ADDR_DISTRICT, 'city' => CONF_SITE_ADDR_CITY, 'state_abbr' => CONF_SITE_ADDR_STATE, 'postal_code' => $this->origin(),
        ] + self::document($document);
        $missing = [];
        foreach (['phone' => 'telefone', 'email' => 'e-mail de suporte', 'address' => 'rua', 'number' => 'número', 'district' => 'bairro', 'city' => 'cidade', 'state_abbr' => 'estado'] as $field => $name) {
            if (trim((string)$from[$field]) === '') {
                $missing[] = $name;
            }
        }
        if ($missing) {
            throw new ShopException('Complete os dados da loja em Configurações: ' . implode(', ', $missing) . '.');
        }
        if (!in_array(strlen($document), [11, 14], true)) {
            throw new ShopException('Informe o CNPJ ou CPF do remetente em Integrações, na parte de Entrega.');
        }
        if ($commercial) {
            if (strlen($document) !== 14 || $register === '') {
                throw new ShopException('O envio com nota fiscal precisa do CNPJ e da inscrição estadual da loja, em Integrações, na parte de Entrega.');
            }
            $from['state_register'] = $register;
        }
        return $from;
    }

    private function recipient(object $order): array
    {
        return [
            'name' => $order->customer_name, 'phone' => $order->customer_phone, 'email' => $order->customer_email,
            'address' => $order->ship_street, 'number' => $order->ship_number, 'complement' => $order->ship_complement, 'district' => $order->ship_district,
            'city' => $order->ship_city, 'state_abbr' => $order->ship_state, 'postal_code' => $order->ship_zipcode, 'country_id' => 'BR',
        ] + self::document((string)$order->customer_document);
    }

    private static function document(string $document): array
    {
        $document = preg_replace('/\D/', '', $document);
        return strlen($document) === 14 ? ['company_document' => $document] : ['document' => $document];
    }

    public function price(string $id): int
    {
        $response = $this->call('GET', '/api/v2/me/cart/' . rawurlencode($id));
        if (!isset($response['price'])) {
            throw new CarrierException('O Melhor Envio não informou o preço atual da etiqueta.');
        }
        return Money::cents($response['price']);
    }

    public function discard(string $id): void
    {
        try {
            $this->call('DELETE', '/api/v2/me/cart/' . rawurlencode($id));
        } catch (CarrierException $exception) {
            // Já não está no carrinho: era isso mesmo que se queria.
            if ($exception->status !== 404) {
                throw $exception;
            }
        }
    }

    public function buy(string $id): void
    {
        $response = $this->call('POST', '/api/v2/me/shipment/checkout', ['orders' => [$id]]);
        if (($response['purchase']['status'] ?? '') !== 'paid') {
            throw new CarrierException('O Melhor Envio recebeu a compra, mas não confirmou o pagamento.', true);
        }
    }

    public function generate(string $id): void
    {
        self::accepted($this->call('POST', '/api/v2/me/shipment/generate', ['orders' => [$id]]), $id, 'status');
    }

    /** O link é o privado: abre só para quem está conectado no Melhor Envio, porque a etiqueta traz dados do cliente. */
    public function printUrl(string $id): string
    {
        $url = (string)($this->call('POST', '/api/v2/me/shipment/print', ['mode' => 'private', 'orders' => [$id]])['url'] ?? '');
        if (!preg_match('~^https://([a-z0-9-]+\.)*melhorenvio\.com\.br/~i', $url)) {
            throw new CarrierException('O Melhor Envio não devolveu o link de impressão.');
        }
        return $url;
    }

    public function cancel(string $id): void
    {
        self::accepted($this->call('POST', '/api/v2/me/shipment/cancel', ['order' => ['id' => $id, 'reason_id' => 2, 'description' => 'Cancelado pela loja']]), $id, 'canceled');
    }

    /** A resposta 200 ainda pode trazer a recusa de uma etiqueta. */
    private static function accepted(array $response, string $id, string $field): void
    {
        if (($response[$id][$field] ?? true) === false) {
            throw new CarrierException('O Melhor Envio recusou: ' . ($response[$id]['message'] ?? 'sem detalhe'));
        }
    }

    public function state(string $id): object
    {
        try {
            $response = $this->call('GET', '/api/v2/me/orders/' . rawurlencode($id));
        } catch (CarrierException $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
            $response = ['status' => 'pending'] + $this->call('GET', '/api/v2/me/cart/' . rawurlencode($id));
        }
        $status = self::STATUS[$response['status'] ?? ''] ?? null;
        $tracking = (string)(($response['tracking'] ?? '') ?: ($response['self_tracking'] ?? ''));
        return (object)[
            'status' => $status === 'paid' && !empty($response['generated_at']) ? 'generated' : $status,
            'tracking' => mb_substr($tracking, 0, 80),
            'url' => $tracking === '' ? '' : 'https://melhorrastreio.com.br/rastreio/' . rawurlencode($tracking),
        ];
    }

    private function origin(): string
    {
        $zipcode = preg_replace('/\D/', '', (string)(Store::setting('shipping.origin_zipcode') ?: CONF_SITE_ADDR_ZIPCODE));
        if (strlen($zipcode) !== 8) {
            throw new CarrierException('CEP de origem não configurado.');
        }
        return $zipcode;
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        $token = Secrets::get('melhorenvio')['token'] ?? '';
        if ($token === '') {
            throw new CarrierException('Token do Melhor Envio não configurado.');
        }
        $host = $this->sandbox() ? 'https://sandbox.melhorenvio.com.br' : 'https://melhorenvio.com.br';
        $contact = CONF_MAIL_SUPPORT ?: CONF_MAIL_SENDER['address'];
        try {
            $response = Http::send($method, $host . $path, ['Authorization' => "Bearer {$token}", 'User-Agent' => CONF_SITE_NAME . " ({$contact})"], $body);
        } catch (\RuntimeException $exception) {
            throw new CarrierException($exception->getMessage(), true);
        }
        if ($response->status < 200 || $response->status >= 300) {
            $detail = match ($response->status) {
                401 => 'token inválido, vencido ou de outro ambiente',
                403 => 'o token não tem permissão para esta ação',
                default => self::detail($response->json),
            };
            throw new CarrierException("Melhor Envio respondeu {$response->status}: {$detail}", $response->status >= 500 || $response->status === 408, $response->status);
        }
        return $response->json;
    }

    private static function detail(array $json): string
    {
        $errors = [];
        foreach ((array)($json['errors'] ?? []) as $error) {
            $errors[] = implode(' ', array_filter((array)$error, 'is_string'));
        }
        $text = implode(' ', array_filter($errors)) ?: ($json['message'] ?? $json['error'] ?? '');
        return is_string($text) && $text !== '' ? mb_substr(strip_tags($text), 0, 300) : 'sem detalhe';
    }
}
