<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use PHPUnit\Framework\TestCase;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Db;
use Source\Services\Shop\Exclusions;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Http;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\Store;
use Source\Services\Sites\Sites;

abstract class ShopTestCase extends TestCase
{
    /** @var list<array{method:string,url:string,headers:array,body:mixed}> */
    protected array $requests = [];

    protected function setUp(): void
    {
        Db::run('SET FOREIGN_KEY_CHECKS=0');
        foreach (Db::all("SELECT table_name name FROM information_schema.tables WHERE table_schema=DATABASE() AND (table_name LIKE 'shop\\_%' OR table_name='mail_queue')") as $table) {
            Db::run("TRUNCATE TABLE {$table->name}");
        }
        Db::run('SET FOREIGN_KEY_CHECKS=1');
        Store::forget();
        Exclusions::forget();
        Db::run('DELETE FROM sites WHERE is_main=0');
        Db::run('DELETE FROM site_settings');
        Db::run('DELETE FROM site_domains');
        $_COOKIE = $_SESSION = [];
        Sites::forget();
        Sites::use(Sites::main()->id);
        Db::insert('shop_shipping_rates', ['name' => 'Econômica', 'price' => '20.00', 'days' => 5]);
        $this->requests = [];
        Http::fake(function (string $method, string $url): array {
            self::fail("Chamada externa inesperada: {$method} {$url}");
        });
    }

    protected function tearDown(): void
    {
        Http::fake(null);
    }

    /** @param callable(string,string,?array):array{0:int,1:array} $reply */
    protected function answer(callable $reply): void
    {
        Http::fake(function (string $method, string $url, array $headers, ?string $body) use ($reply): array {
            $decoded = $body !== null && $body !== '' ? json_decode($body, true) : null;
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $decoded ?? $body];
            [$status, $json] = $reply($method, $url, $decoded);
            return [$status, json_encode($json)];
        });
    }

    protected function variant(int $stock = 5, string $price = '100.00', array $options = ['Cor' => 'Preto', 'Tamanho' => 'M'], ?int $productId = null): int
    {
        static $n = 0;
        $n++;
        $productId ??= Db::insert('shop_products', ['name' => "Peça {$n}", 'slug' => "peca-{$n}", 'status' => 'active']);
        return Db::insert('shop_variants', ['product_id' => $productId, 'sku' => "SKU-{$n}", 'options_json' => json_encode($options), 'price' => $price, 'stock' => $stock]);
    }

    protected function order(int $variantId, int $quantity = 1, ?string $coupon = null, string $email = 'ana@example.com'): object
    {
        $_COOKIE = [];
        $cart = Cart::current();
        $cart->add($variantId, $quantity);
        if ($coupon) {
            $cart->applyCoupon($coupon);
        }
        return Orders::place($cart, self::customer($email), Freight::quotes('30130010', $cart->summary())[0], bin2hex(random_bytes(16)), null);
    }

    protected static function customer(string $email = 'ana@example.com'): array
    {
        return ['customer_name' => 'Ana Souza', 'customer_email' => $email, 'customer_document' => '52998224725', 'customer_phone' => '31987654321', 'ship_zipcode' => '30130010', 'ship_street' => 'Rua A', 'ship_number' => '1', 'ship_district' => 'Centro', 'ship_city' => 'Belo Horizonte', 'ship_state' => 'MG'];
    }

    protected function stock(int $variantId): array
    {
        $row = Db::one('SELECT stock, reserved FROM shop_variants WHERE id=:id', ['id' => $variantId]);
        return [(int)$row->stock, (int)$row->reserved];
    }

    protected function mercadoPago(): void
    {
        Store::set('payment.mercadopago.enabled', '1');
        Secrets::put('mercadopago', ['access_token' => 'TEST-token', 'webhook_secret' => 'segredo']);
    }
}
