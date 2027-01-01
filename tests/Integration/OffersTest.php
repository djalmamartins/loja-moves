<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Campaigns;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Promotions;
use Source\Services\Shop\Suggestions;

/** Promoção com data, brinde por valor e sugestões. */
final class OffersTest extends ShopTestCase
{
    private function productOf(int $variantId): int
    {
        return (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $variantId]);
    }

    private function campaign(string $percent, string $from = '-1 hour', string $to = '+1 hour', array $extra = []): int
    {
        return Db::insert('shop_campaigns', $extra + ['name' => 'Oferta', 'percent' => $percent, 'scope' => 'all', 'starts_at' => date('Y-m-d H:i:s', strtotime($from)), 'ends_at' => date('Y-m-d H:i:s', strtotime($to))]);
    }

    private function card(int $variantId): object
    {
        return Catalog::listing(['ids' => [$this->productOf($variantId)]])['items'][0];
    }

    public function testPriceFollowsThePeriodAndTheStoredPriceStays(): void
    {
        $id = $this->variant(5, '99.90');
        $campaign = $this->campaign('15', '+1 hour', '+2 hours');
        self::assertSame('99.90', $this->card($id)->price_min);
        Db::run('UPDATE shop_campaigns SET starts_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id=:id', ['id' => $campaign]);
        self::assertSame(['84.92', '99.90'], [$this->card($id)->price_min, $this->card($id)->compare_at]);
        self::assertTrue(Catalog::hasOffers());
        self::assertSame(1, Catalog::listing(['offers' => true, 'max' => 9000])['total']);
        self::assertSame('99.90', Catalog::productById($this->productOf($id))->variants[0]->price, 'o painel mostra o preço cadastrado');
        $cart = Cart::current();
        $cart->add($id, 2);
        self::assertSame(16984, $cart->summary()->total);
        self::assertSame(8492, Cart::preview($id)->total);
        self::assertNotNull(Campaigns::endsAt($this->productOf($id)));
        $order = Orders::place($cart, self::customer(), Freight::quotes('01310100', $cart->summary())[0], bin2hex(random_bytes(16)), null);
        self::assertSame('84.92', Orders::items((int)$order->id)[0]->unit_price);
        Db::run('UPDATE shop_campaigns SET ends_at=NOW() WHERE id=:id', ['id' => $campaign]);
        self::assertSame('99.90', $this->card($id)->price_min);
        self::assertSame('99.90', Db::value('SELECT price FROM shop_variants WHERE id=:v', ['v' => $id]));
        self::assertSame('84.92', Orders::items((int)$order->id)[0]->unit_price);
    }

    public function testNeverRaisesAPriceThatIsAlreadyLower(): void
    {
        $id = $this->variant(5, '60.00');
        Db::update('shop_variants', $id, ['compare_at' => '100.00']);
        $this->campaign('20');
        self::assertSame('60.00', $this->card($id)->price_min);
        self::assertNull(Campaigns::endsAt($this->productOf($id)));
        $this->campaign('50');
        self::assertSame(['50.00', '100.00'], [$this->card($id)->price_min, $this->card($id)->compare_at], 'vale o maior desconto, sem somar');
    }

    public function testScopesLimitTheProducts(): void
    {
        [$a, $b, $c] = [$this->variant(), $this->variant(), $this->variant()];
        $parent = Db::insert('shop_categories', ['name' => 'Roupas', 'slug' => 'roupas']);
        $child = Db::insert('shop_categories', ['name' => 'Camisetas', 'slug' => 'camisetas', 'parent_id' => $parent]);
        Db::run('INSERT INTO shop_product_categories (product_id, category_id) VALUES (:p, :c)', ['p' => $this->productOf($a), 'c' => $child]);
        $this->campaign('10', '-1 hour', '+1 hour', ['scope' => 'category', 'category_id' => $parent]);
        $picked = $this->campaign('30', '-1 hour', '+1 hour', ['scope' => 'products']);
        Db::run('INSERT INTO shop_campaign_products (campaign_id, product_id) VALUES (:c, :p)', ['c' => $picked, 'p' => $this->productOf($b)]);
        self::assertSame(['90.00', '70.00', '100.00'], [$this->card($a)->price_min, $this->card($b)->price_min, $this->card($c)->price_min]);
    }

    public function testTierRespectsItsPeriod(): void
    {
        $id = $this->variant();
        $tier = Db::insert('shop_discount_tiers', ['kind' => 'quantity', 'minimum' => '2', 'percent' => '10', 'starts_at' => date('Y-m-d H:i:s', strtotime('+1 hour'))]);
        $cart = Cart::current();
        $cart->add($id, 2);
        self::assertSame(0, $cart->summary()->discount);
        self::assertSame([], Promotions::rules($this->productOf($id)));
        Db::update('shop_discount_tiers', $tier, ['starts_at' => null, 'ends_at' => date('Y-m-d H:i:s', strtotime('+1 hour'))]);
        self::assertSame(2000, $cart->summary()->discount);
    }

    public function testGiftFollowsTheTotalAndMovesStock(): void
    {
        $shirt = $this->variant(10);
        $sticker = $this->variant(1, '15.00', ['Cor' => 'Roxo']);
        Db::update('shop_products', $this->productOf($sticker), ['status' => 'draft']);
        Db::insert('shop_gifts', ['variant_id' => $sticker, 'minimum' => '150.00']);
        $cart = Cart::current();
        $cart->add($shirt, 1);
        self::assertSame([], $cart->summary()->gifts);
        self::assertSame(5000, $cart->summary()->goals[0]['missing']);
        $cart->set($shirt, 2);
        self::assertSame($sticker, (int)$cart->summary()->gifts[0]->variant_id);
        self::assertSame(20000, $cart->summary()->total);
        $order = Orders::place($cart, self::customer(), Freight::quotes('01310100', $cart->summary())[0], bin2hex(random_bytes(16)), null);
        $items = Orders::items((int)$order->id);
        self::assertSame([1, '0.00'], [(int)$items[1]->gift, $items[1]->total]);
        self::assertSame(1, (int)Db::value('SELECT reserved FROM shop_variants WHERE id=:v', ['v' => $sticker]));

        $cart = Cart::current();
        $cart->add($shirt, 2);
        self::assertSame([], $cart->summary()->gifts, 'a última peça já está reservada');
        Orders::transition((int)$order->id, 'cancelled');
        self::assertCount(1, $cart->summary()->gifts);
    }

    public function testGiftUsesTheHighestReachedAndSkipsThePieceBeingBought(): void
    {
        $shirt = $this->variant(3);
        $small = $this->variant(5, '10.00');
        Db::insert('shop_gifts', ['variant_id' => $small, 'minimum' => '100.00']);
        Db::insert('shop_gifts', ['variant_id' => $shirt, 'minimum' => '200.00']);
        $cart = Cart::current();
        $cart->add($shirt, 2);
        self::assertSame($shirt, (int)$cart->summary()->gifts[0]->variant_id);
        $cart->set($shirt, 3);
        self::assertSame($small, (int)$cart->summary()->gifts[0]->variant_id);
        $order = Orders::place($cart, self::customer(), Freight::quotes('01310100', $cart->summary())[0], bin2hex(random_bytes(16)), null);
        self::assertSame(3, (int)Db::value('SELECT reserved FROM shop_variants WHERE id=:v', ['v' => $shirt]));
        self::assertSame(Money::cents($order->subtotal), 30000);
    }

    public function testSuggestionsPreferTheStoreThenOrdersThenCategory(): void
    {
        [$a, $picked, $bought, $similar, $soldOut] = [$this->variant(), $this->variant(), $this->variant(), $this->variant(), $this->variant(0)];
        $category = Db::insert('shop_categories', ['name' => 'Camisetas', 'slug' => 'camisetas']);
        foreach ([$a, $similar, $soldOut] as $variant) {
            Db::run('INSERT INTO shop_product_categories (product_id, category_id) VALUES (:p, :c)', ['p' => $this->productOf($variant), 'c' => $category]);
        }
        Suggestions::save($this->productOf($a), [$this->productOf($picked), $this->productOf($a), $this->productOf($soldOut), 'x', ['y']]);
        $cart = Cart::current();
        $cart->add($a, 1);
        $cart->add($bought, 1);
        $order = Orders::place($cart, self::customer(), Freight::quotes('01310100', $cart->summary())[0], bin2hex(random_bytes(16)), null);
        Db::update('shop_orders', (int)$order->id, ['status' => 'paid']);
        $found = array_map(static fn(object $p): int => (int)$p->id, Suggestions::for([$this->productOf($a)]));
        self::assertSame(array_map($this->productOf(...), [$picked, $bought, $similar]), $found);
        self::assertSame([], Suggestions::for([]));
    }
}
