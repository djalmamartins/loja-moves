<?php

declare(strict_types=1);

namespace Source\Services\Shop\Channel;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Http;
use Source\Services\Shop\Money;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/**
 * Mercado Livre Brasil. Cada variação vira um anúncio próprio, o que mantém
 * uma relação de um para um entre anúncio, SKU e estoque.
 */
final class MercadoLivre implements Channel
{
    private const API = 'https://api.mercadolibre.com';
    private const SITE = 'MLB';

    public function connected(): bool
    {
        return !empty(Secrets::get('mercadolivre')['refresh_token']);
    }

    public static function redirectUri(): string
    {
        return url('/painel/loja/canais/mercadolivre/retorno');
    }

    public static function authorizationUrl(string $state): string
    {
        $clientId = Secrets::get('mercadolivre')['client_id'] ?? '';
        if ($clientId === '') {
            throw new ShopException('Informe primeiro o Client ID e o Client Secret do aplicativo.');
        }
        return 'https://auth.mercadolivre.com.br/authorization?' . http_build_query([
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => self::redirectUri(), 'state' => $state,
        ]);
    }

    public function connect(string $code): void
    {
        Secrets::exchange('mercadolivre', fn(array $current): array => $this->grant($current, [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri(),
        ]));
        $me = $this->call('GET', '/users/me');
        Secrets::exchange('mercadolivre', static fn(array $current): array => [
            'nickname' => $me['nickname'] ?? '',
            // Contas migradas para User Products publicam com family_name em vez de title.
            'user_products' => in_array('user_product_seller', $me['tags'] ?? [], true),
        ] + $current);
    }

    /** Sugestão de categoria a partir do nome do produto. */
    public function suggestCategory(string $title): ?array
    {
        $found = $this->call('GET', '/sites/' . self::SITE . '/domain_discovery/search?' . http_build_query(['limit' => 1, 'q' => $title]))[0] ?? null;
        return $found ? ['id' => $found['category_id'], 'name' => $found['category_name']] : null;
    }

    public function publish(object $listing, object $product, object $variant): array
    {
        $attributes = json_decode((string)$listing->attributes_json, true) ?: [];
        $defaults = ['BRAND' => $product->brand ?: CONF_SITE_NAME, 'MODEL' => $product->name, 'SELLER_SKU' => $variant->sku, 'GTIN' => $variant->gtin];
        foreach ($variant->options as $name => $value) {
            if ($id = Store::profile("options.{$name}.mercadolivre")) {
                $defaults[$id] = $value;
            }
        }
        $values = [];
        foreach (array_filter($attributes + $defaults, static fn(mixed $value): bool => (string)$value !== '') as $id => $value) {
            $values[] = ['id' => $id, 'value_name' => (string)$value];
        }
        $title = mb_substr(trim($product->name . ' ' . Catalog::optionsLabel($variant->options)), 0, 60);
        $userProducts = !empty(Secrets::get('mercadolivre')['user_products']);
        $item = $this->call('POST', '/items', [
            $userProducts ? 'family_name' : 'title' => $userProducts ? mb_substr($product->name, 0, 60) : $title,
            'category_id' => $listing->external_category,
            'price' => (float)$listing->price,
            'currency_id' => 'BRL',
            'available_quantity' => $variant->available,
            'buying_mode' => 'buy_it_now',
            'condition' => 'new',
            'listing_type_id' => $listing->listing_type ?: 'gold_special',
            'pictures' => array_map(static fn(object $image): array => ['source' => url('/' . CONF_UPLOAD_DIR . '/' . $image->path)], array_slice($product->images, 0, 10)),
            'attributes' => $values,
        ]);
        $description = trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], "\n", (string)$product->description)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($description !== '') {
            $this->call('POST', "/items/{$item['id']}/description", ['plain_text' => $description]);
        }
        return ['external_id' => $item['id'], 'permalink' => $item['permalink'] ?? null];
    }

    public function sync(object $listing, int $available, int $priceCents): void
    {
        $this->call('PUT', '/items/' . rawurlencode($listing->external_id), ['available_quantity' => $available, 'price' => $priceCents / 100]);
    }

    public function order(string $externalId): ?array
    {
        $order = $this->call('GET', '/orders/' . rawurlencode($externalId));
        if (($order['status'] ?? '') !== 'paid') {
            return null;
        }
        $address = [];
        if ($shipmentId = $order['shipping']['id'] ?? null) {
            $address = $this->call('GET', "/shipments/{$shipmentId}")['receiver_address'] ?? [];
        }
        $items = [];
        foreach ($order['order_items'] ?? [] as $line) {
            $items[] = [
                'external_id' => (string)$line['item']['id'], 'name' => $line['item']['title'] ?? 'Item do Mercado Livre', 'sku' => $line['item']['seller_sku'] ?? $line['item']['id'],
                'quantity' => (int)$line['quantity'], 'unit' => Money::cents($line['unit_price']),
            ];
        }
        $buyer = trim(($order['buyer']['first_name'] ?? '') . ' ' . ($order['buyer']['last_name'] ?? ''));
        return [
            'items' => $items,
            'customer_name' => $address['receiver_name'] ?? ($buyer ?: ($order['buyer']['nickname'] ?? 'Cliente Mercado Livre')),
            'ship_zipcode' => preg_replace('/\D/', '', (string)($address['zip_code'] ?? '')) ?: null,
            'ship_street' => $address['street_name'] ?? null,
            'ship_number' => $address['street_number'] ?? null,
            'ship_complement' => isset($address['comment']) ? mb_substr($address['comment'], 0, 120) : null,
            'ship_district' => $address['neighborhood']['name'] ?? null,
            'ship_city' => $address['city']['name'] ?? null,
            'ship_state' => isset($address['state']['id']) ? substr($address['state']['id'], -2) : null,
        ];
    }

    private function grant(array $current, array $body): array
    {
        $response = Http::send('POST', self::API . '/oauth/token', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($body + [
            'client_id' => $current['client_id'] ?? '', 'client_secret' => $current['client_secret'] ?? '',
        ]));
        if ($response->status >= 400 || empty($response->json['access_token'])) {
            throw new \RuntimeException('O Mercado Livre recusou a autorização: ' . ($response->json['message'] ?? $response->status));
        }
        return [
            'access_token' => $response->json['access_token'], 'refresh_token' => $response->json['refresh_token'] ?? '',
            'user_id' => (string)($response->json['user_id'] ?? $current['user_id'] ?? ''), 'expires_at' => time() + (int)($response->json['expires_in'] ?? 21600),
        ] + $current;
    }

    private function token(): string
    {
        $credentials = Secrets::get('mercadolivre');
        if (($credentials['expires_at'] ?? 0) < time() + 300) {
            // O refresh token só vale uma vez; a trava impede dois processos de gastá-lo juntos.
            $credentials = Secrets::exchange('mercadolivre', function (array $current): array {
                if (($current['expires_at'] ?? 0) >= time() + 300) {
                    return $current;
                }
                if (empty($current['refresh_token'])) {
                    throw new \RuntimeException('Conecte a conta do Mercado Livre no painel.');
                }
                return $this->grant($current, ['grant_type' => 'refresh_token', 'refresh_token' => $current['refresh_token']]);
            });
        }
        return $credentials['access_token'];
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        $response = Http::send($method, self::API . $path, ['Authorization' => 'Bearer ' . $this->token()], $body);
        if ($response->status >= 400) {
            $causes = array_filter(array_map(static fn(mixed $cause): string => is_array($cause) ? (string)($cause['message'] ?? '') : (string)$cause, (array)($response->json['cause'] ?? [])));
            throw new \RuntimeException("Mercado Livre respondeu {$response->status}: " . (implode(' ', $causes) ?: ($response->json['message'] ?? 'sem detalhe')));
        }
        return $response->json;
    }
}
