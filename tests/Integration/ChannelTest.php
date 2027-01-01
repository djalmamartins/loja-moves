<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Channels;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\Store;

/** As respostas do Mercado Livre e do Melhor Envio são simuladas: nenhum destes testes prova a API real. */
final class ChannelTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Secrets::put('mercadolivre', ['client_id' => '1', 'client_secret' => 's', 'access_token' => 'velho', 'refresh_token' => 'r1', 'expires_at' => time() + 3600, 'user_id' => '99']);
    }

    private function listing(int $variant, ?string $external = 'MLB1'): int
    {
        return Db::insert('shop_channel_listings', ['channel' => 'mercadolivre', 'variant_id' => $variant, 'external_id' => $external, 'external_category' => 'MLB31447', 'price' => '120.00']);
    }

    public function testStoreSaleUpdatesTheMarketplaceStock(): void
    {
        $variant = $this->variant(5);
        $this->listing($variant);
        $this->answer(static fn(): array => [200, []]);
        $this->order($variant, 2);
        Jobs::work();
        self::assertSame(['available_quantity' => 3, 'price' => 120], end($this->requests)['body']);
    }

    public function testMarketplaceSaleEntersOnceAndTakesStock(): void
    {
        $variant = $this->variant(1);
        $this->listing($variant);
        $this->answer(static fn(string $m, string $url): array => str_contains($url, '/orders/555')
            ? [200, ['status' => 'paid', 'buyer' => ['nickname' => 'COMPRADOR'], 'order_items' => [['item' => ['id' => 'MLB1', 'title' => 'Peça', 'seller_sku' => 'X'], 'quantity' => 1, 'unit_price' => 120]]]]
            : [200, []]);
        $first = Channels::importOrder('mercadolivre', '555');
        self::assertSame($first, Channels::importOrder('mercadolivre', '555'));
        self::assertSame([0, 0], $this->stock($variant));
        self::assertSame('120.00', Orders::find($first)->total);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM mail_queue'));
    }

    public function testOversoldMarketplaceOrderIsFlagged(): void
    {
        $variant = $this->variant(1);
        $this->listing($variant);
        $this->order($variant);
        $this->answer(static fn(): array => [200, ['status' => 'paid', 'order_items' => [['item' => ['id' => 'MLB1'], 'quantity' => 1, 'unit_price' => 120]]]]);
        $id = Channels::importOrder('mercadolivre', '556');
        self::assertSame(1, (int)Db::value("SELECT COUNT(*) FROM shop_order_events WHERE order_id=:o AND type='attention'", ['o' => $id]));
    }

    public function testRejectedListingShowsTheReason(): void
    {
        $listing = $this->listing($this->variant(), null);
        $this->answer(static fn(): array => [400, ['message' => 'Validation error', 'cause' => [['message' => 'Falta SIZE_GRID_ID']]]]);
        Channels::publish($listing);
        $row = Db::one('SELECT status, error FROM shop_channel_listings');
        self::assertSame('error', $row->status);
        self::assertStringContainsString('SIZE_GRID_ID', $row->error);
    }

    public function testPecaVendidaSoNoConjuntoNaoFicaNoMercadoLivre(): void
    {
        [$waiting, $live, $gone] = [$this->variant(), $this->variant(5), $this->variant()];
        $listings = [$this->listing($waiting, null), $this->listing($live)];
        $draft = $this->listing($gone, null);
        Db::run("UPDATE shop_products p JOIN shop_variants v ON v.product_id=p.id SET p.status=IF(v.id=:v, 'draft', 'set')", ['v' => $gone]);
        $this->answer(static fn(): array => [200, []]);
        Channels::publish($listings[0]);
        Channels::publish($draft);
        self::assertSame([], $this->requests, 'O anúncio que esperava na fila não sai.');
        self::assertStringContainsString('só é vendida no conjunto', Db::value('SELECT error FROM shop_channel_listings WHERE id=:i', ['i' => $listings[0]]));
        Channels::syncVariant($live);
        self::assertSame(0, end($this->requests)['body']['available_quantity'], 'O anúncio que já existia fica sem estoque.');
        self::assertSame('paused', Db::value('SELECT status FROM shop_channel_listings WHERE id=:i', ['i' => $listings[1]]));
    }

    public function testRenewsAnExpiredToken(): void
    {
        Secrets::put('mercadolivre', ['expires_at' => time() - 10] + Secrets::get('mercadolivre'));
        $variant = $this->variant();
        $this->listing($variant);
        $this->answer(static fn(string $m, string $url): array => [200, str_contains($url, 'oauth') ? ['access_token' => 'novo', 'refresh_token' => 'r2', 'expires_in' => 21600, 'user_id' => 99] : []]);
        Channels::syncVariant($variant);
        self::assertSame('Bearer novo', end($this->requests)['headers']['Authorization']);
        self::assertSame('r2', Secrets::get('mercadolivre')['refresh_token']);
    }

    public function testSuggestedPriceKeepsTheNetValue(): void
    {
        Store::set('channel.mercadolivre.fee_percent', '15');
        Store::set('channel.mercadolivre.fee_fixed', '6,00');
        $price = Channels::suggestedPrice(10000, 'mercadolivre');
        self::assertEqualsWithDelta(10000, $price * 0.85 - 600, 1);
    }

    public function testMelhorEnvioQuotesAndFallsBackToTheTable(): void
    {
        Store::set('shipping.melhorenvio.enabled', '1');
        Store::set('shipping.table.enabled', '0');
        Store::set('shipping.origin_zipcode', '30130010');
        Secrets::put('melhorenvio', ['token' => 't']);
        $summary = (object)['items' => [(object)['sku' => 'A', 'weight_g' => 300, 'length_cm' => 25, 'width_cm' => 20, 'height_cm' => 4, 'price' => '100.00', 'quantity' => 1]], 'total' => 10000, 'reached' => 10000, 'gifts' => [], 'coupon' => null];
        $this->answer(static fn(): array => [200, [['id' => 1, 'name' => 'PAC', 'price' => '21.50', 'delivery_time' => 6, 'company' => ['name' => 'Correios']], ['id' => 2, 'name' => 'SEDEX', 'error' => 'Trecho não atendido']]]);
        $quotes = Freight::quotes('01310100', $summary);
        self::assertSame(['Correios PAC'], array_map(static fn($q): string => $q->label, $quotes));
        self::assertSame(2150, $quotes[0]->price);
        self::assertSame(8, $quotes[0]->days);
        $this->answer(static fn(): array => [503, []]);
        self::assertSame('Econômica', Freight::quotes('01310100', $summary)[0]->label);
    }
}
