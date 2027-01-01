<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Erp\Bling;
use Source\Services\Shop\Erp\Sales;
use Source\Services\Shop\Erp\Sync;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Returns;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\WhatsApp\Notices as WhatsAppNotices;

/** Shopee e TikTok Shop pelo Bling. O Bling daqui é simulado: nenhum destes testes prova uma conta real. */
final class ErpSalesTest extends ShopTestCase
{
    private const OPEN = ['id' => 6, 'valor' => 0];
    private const GOING = ['id' => 15, 'valor' => 3];
    private const DONE = ['id' => 9, 'valor' => 1];
    private const CANCELLED = ['id' => 12, 'valor' => 2];

    /** @var array<string,array{id:int,saldo:int}> */
    private array $products = [];
    /** @var array<int,array> */
    private array $orders = [];
    /** Trecho de chamada que o Bling recusa. */
    private string $refuse = '';
    /** Chamada que o Bling atende, mas cuja resposta se perde. */
    private string $lose = '';

    protected function setUp(): void
    {
        parent::setUp();
        Bling::$interval = 0;
        Secrets::put('bling', ['client_id' => 'app', 'client_secret' => 'segredo', 'access_token' => 'vale', 'refresh_token' => 'r1', 'expires_at' => time() + 3600, 'deposit' => '7', 'channels' => ['20' => 'Minha Shopee', '30' => 'Loja 2', '40' => 'Site'], 'channel_types' => ['30' => 'TikTokShop']]);
        $this->answer(function (string $method, string $url, ?array $body): array {
            $path = substr((string)parse_url($url, PHP_URL_PATH), strlen('/Api/v3'));
            parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
            if ($this->refuse !== '' && "{$method} {$path}" === $this->refuse) {
                return [400, ['error' => ['description' => 'Recusado']]];
            }
            $answer = $this->bling($method, $path, $query, $body);
            if ($this->lose !== '' && "{$method} {$path}" === $this->lose) {
                $this->lose = '';
                throw new \RuntimeException('Sem resposta');
            }
            return $answer;
        });
    }

    private function bling(string $method, string $path, array $query, ?array $body): array
    {
        $data = static fn(mixed $rows): array => [200, ['data' => $rows]];
        if ($path === '/pedidos/vendas' && $method === 'GET') {
            if (isset($query['numerosLojas'])) {
                return $data([]);
            }
            self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d 00:00:00$/', $query['dataAlteracaoInicial']);
            return $data(array_values(array_filter($this->orders, static fn(array $o): bool => (string)($o['loja']['id'] ?? '') === $query['idLoja'])));
        }
        if ($path === '/pedidos/vendas') {
            $this->orders[900] = $body + ['id' => 900, 'situacao' => self::OPEN];
            return [201, ['data' => ['id' => 900]]];
        }
        if (preg_match('~^/pedidos/vendas/(\d+)(/lancar-estoque)?~', $path, $m)) {
            if (isset($m[2])) {
                self::assertSame(900, (int)$m[1], 'A loja mexeu no estoque de uma venda do canal.');
                foreach ($this->orders[900]['itens'] as $item) {
                    $this->shift($item['codigo'], -$item['quantidade']);
                }
                return [200, []];
            }
            self::assertSame('GET', $method, 'A loja alterou um pedido que veio do Bling.');
            return $data($this->orders[(int)$m[1]]);
        }
        return match (true) {
            $path === '/contatos' && $method === 'GET' => $data([]),
            $path === '/contatos' => [201, ['data' => ['id' => 5]]],
            $path === '/formas-pagamentos' => $data([]),
            $path === '/produtos' && $method === 'GET' => $data(array_values(array_map(static fn(string $sku, array $p): array => ['id' => $p['id'], 'codigo' => $sku, 'preco' => 10], array_keys(array_intersect_key($this->products, array_flip($query['codigos']))), array_intersect_key($this->products, array_flip($query['codigos']))))),
            $path === '/produtos' => $this->create($body),
            $path === '/estoques/saldos' => $data(array_values(array_map(static fn(array $p): array => ['produto' => ['id' => $p['id']], 'saldoFisicoTotal' => $p['saldo'], 'saldoVirtualTotal' => $p['saldo']], array_filter($this->products, static fn(array $p): bool => in_array((string)$p['id'], $query['idsProdutos'], true))))),
            $path === '/estoques' => $this->balance($body),
            default => self::fail("Chamada inesperada: {$method} {$path}"),
        };
    }

    private function create(array $body): array
    {
        self::assertArrayNotHasKey($body['codigo'], $this->products, 'Produto criado em dobro.');
        $this->products[$body['codigo']] = ['id' => 100 + count($this->products), 'saldo' => 0];
        return [201, ['data' => ['id' => $this->products[$body['codigo']]['id']]]];
    }

    private function balance(array $body): array
    {
        foreach ($this->products as $sku => $product) {
            if ($product['id'] === $body['produto']['id']) {
                $this->products[$sku]['saldo'] = $body['quantidade'];
            }
        }
        return [201, ['data' => ['id' => 1]]];
    }

    private function shift(string $sku, int|float $by): void
    {
        $this->products[$sku]['saldo'] += (int)$by;
    }

    /** O canal vendeu: o Bling cria o pedido e reserva a peça. */
    private function sells(int $id, string $sku, int $quantity = 1, array $status = self::GOING, int $channel = 20): void
    {
        $this->orders[$id] = [
            'id' => $id, 'numeroLoja' => "2701ABC{$id}", 'data' => date('Y-m-d'), 'total' => 95 * $quantity + 8, 'situacao' => $status, 'loja' => ['id' => $channel],
            'contato' => ['id' => 9, 'nome' => 'Bia Lima', 'numeroDocumento' => '52998224725'],
            'itens' => [['codigo' => $sku, 'descricao' => 'Anúncio', 'quantidade' => $quantity, 'valor' => 100, 'produto' => ['id' => $this->products[$sku]['id'] ?? 0]]],
            'transporte' => ['frete' => 8, 'etiqueta' => ['nome' => 'Bia Lima', 'endereco' => 'Rua B', 'numero' => '2', 'bairro' => 'Centro', 'municipio' => 'Recife', 'uf' => 'PE', 'cep' => '50.010-000'], 'volumes' => []],
        ];
        if (isset($this->products[$sku]) && $status !== self::CANCELLED) {
            $this->shift($sku, -$quantity);
        }
    }

    /** @return array{0:int,1:string} variação com par e saldo no Bling, recebendo vendas dos dois canais */
    private function ready(int $stock = 5): array
    {
        $variant = $this->variant($stock);
        $sku = (string)Db::value('SELECT sku FROM shop_variants WHERE id=:v', ['v' => $variant]);
        $this->products[$sku] = ['id' => 100, 'saldo' => $stock];
        $this->turnOn();
        Sales::start(['shopee' => '20', 'tiktokshop' => '30']);
        $this->cycle();
        return [$variant, $sku];
    }

    private function turnOn(): void
    {
        Sync::start('erp');
        Store::set('erp.since', date('Y-m-d H:i:s', time() - 60));
    }

    private function cycle(): void
    {
        Store::set('erp.sales.checked_at', '');
        Db::run("UPDATE shop_erp_products SET synced_at=DATE_SUB(NOW(), INTERVAL 7 HOUR) WHERE synced_at IS NOT NULL");
        Sync::sweep();
        self::assertSame('', (string)Store::setting('erp.problem'));
        Db::run('UPDATE shop_jobs SET run_at=NOW()');
        Jobs::work();
        self::assertSame(0, (int)Db::value("SELECT COUNT(*) FROM shop_jobs WHERE error IS NOT NULL"));
    }

    private function sale(string $channel = 'shopee'): ?object
    {
        return Db::one('SELECT * FROM shop_orders WHERE channel=:c ORDER BY id DESC LIMIT 1', ['c' => $channel]);
    }

    public function testASaleEntersOnceWithItsOriginAndTheStockDropsOnce(): void
    {
        [$variant, $sku] = $this->ready();
        // Mesmo com a opção do Mercado Livre ligada, a venda que veio do Bling não volta para ele.
        Store::set('erp.marketplaces', '1');
        $this->sells(700, $sku, 2);
        $this->cycle();
        $this->cycle();
        $this->cycle();
        $order = $this->sale();
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_orders'));
        self::assertSame(['paid', '2701ABC700', 'Bia Lima', 'Recife', 'PE', '50010000'], [$order->status, $order->external_id, $order->customer_name, $order->ship_city, $order->ship_state, $order->ship_zipcode]);
        self::assertSame(['200.00', '10.00', '8.00', '198.00'], [$order->subtotal, $order->discount, $order->shipping, $order->total]);
        self::assertSame($variant, (int)Orders::items((int)$order->id)[0]->variant_id);
        self::assertSame([3, 0], $this->stock($variant));
        self::assertSame(3, $this->products[$sku]['saldo']);
        self::assertSame([700], array_keys($this->orders));
        // Nada nosso chega a quem comprou no canal.
        self::assertSame([null, null, null], [$order->customer_email, $order->customer_phone, $order->customer_document]);
        foreach (WhatsAppNotices::SWITCHES as $moment) {
            Store::set("whatsapp.{$moment}.enabled", '1');
        }
        Orders::transition((int)$order->id, 'shipped');
        WhatsAppNotices::sweep();
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_whatsapp_notices'));
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM mail_queue'));
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_payments'));
    }

    public function testStoreAndChannelSalesShareTheSameStock(): void
    {
        [$variant, $sku] = $this->ready(5);
        $mine = $this->order($variant, 1);
        Payments::confirmManually((int)$mine->id, 1);
        $this->sells(700, $sku, 2);
        $this->sells(701, $sku, 1, self::DONE, 30);
        $this->cycle();
        $this->cycle();
        self::assertSame([1, 0], $this->stock($variant));
        self::assertSame(1, $this->products[$sku]['saldo']);
        self::assertSame('tiktokshop', $this->sale('tiktokshop')->channel);
        self::assertSame('paid', $this->sale('tiktokshop')->status, 'Atendido no Bling não é pacote enviado.');
    }

    public function testUnpaidSaleWaits(): void
    {
        [, $sku] = $this->ready();
        $this->sells(700, $sku, 1, self::OPEN);
        $this->cycle();
        self::assertNull($this->sale());
        self::assertSame(1, Sales::status()['waiting']);
        $this->orders[700]['situacao'] = self::GOING;
        $this->cycle();
        self::assertSame('paid', $this->sale()->status);
        self::assertSame(0, Sales::status()['waiting']);
    }

    public function testCancelledInTheChannelComesBackWithoutRestockingTwice(): void
    {
        [$variant, $sku] = $this->ready();
        $this->sells(700, $sku, 2);
        $this->cycle();
        self::assertSame([3, 0], $this->stock($variant));
        $this->orders[700]['situacao'] = self::CANCELLED;
        $this->shift($sku, 2);
        $this->cycle();
        self::assertSame('refunded', $this->sale()->status);
        $this->cycle();
        self::assertSame([5, 0], $this->stock($variant));
        self::assertStringContainsString('Não envie', Sales::status()['attention'][0]->message);
        // Cancelada antes de entrar, nem aparece.
        $this->sells(701, $sku, 1, self::CANCELLED);
        $this->cycle();
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_orders'));
    }

    public function testNoticeBringsOnlySalesOfTheChosenChannels(): void
    {
        [, $sku] = $this->ready();
        $this->sells(700, $sku);
        $this->sells(701, $sku, 1, self::GOING, 40);
        foreach ([700, 701, 700] as $id) {
            Sync::notice('order.created', ['id' => $id]);
        }
        Jobs::work();
        self::assertSame(1, (int)Db::value('SELECT COUNT(*) FROM shop_orders'));
        self::assertSame('2701ABC700', $this->sale()->external_id);
    }

    public function testOldSalesStayOut(): void
    {
        [, $sku] = $this->ready();
        $this->sells(700, $sku);
        $this->orders[700]['data'] = date('Y-m-d', time() - 3 * 86400);
        $this->cycle();
        Sync::notice('order.updated', ['id' => 700]);
        Jobs::work();
        self::assertNull($this->sale());
    }

    public function testWarnsAboutUnknownSkuAndOversold(): void
    {
        [$variant, $sku] = $this->ready(1);
        $this->sells(700, $sku, 2);
        $this->sells(701, 'OUTRO');
        $this->cycle();
        $this->cycle();
        $messages = implode(' ', array_column(Sales::status()['attention'], 'message'));
        self::assertStringContainsString("sem estoque suficiente: {$sku}", $messages);
        self::assertStringContainsString('SKU: OUTRO', $messages);
        self::assertSame([0, 0], $this->stock($variant));
    }

    public function testShippingFollowsTheErpOnlyWhenAsked(): void
    {
        [, $sku] = $this->ready();
        $this->sells(700, $sku);
        $this->cycle();
        $this->orders[700]['situacao'] = self::DONE;
        $this->orders[700]['transporte']['volumes'] = [['codigoRastreamento' => 'BR123']];
        Sync::refresh((int)$this->sale()->id);
        self::assertSame(['paid', 'BR123'], [$this->sale()->status, $this->sale()->tracking_code]);
        Store::set('erp.sales.ship', '1');
        $this->cycle();
        self::assertSame('shipped', $this->sale()->status);
    }

    public function testMoneyAndInvoiceOfTheChannelAreNotOurs(): void
    {
        [, $sku] = $this->ready();
        $this->sells(700, $sku);
        $this->cycle();
        $id = (int)$this->sale()->id;
        self::assertNotContains('refunded', Orders::nextStatuses(Orders::find($id)));
        // A troca também é no canal: por aqui ela mexeria em estoque e dinheiro que não são da loja.
        self::assertStringContainsString('outro site', (string)Returns::blocked(Orders::find($id)));
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_credits') + (int)Db::value('SELECT COUNT(*) FROM shop_referrals'));
        foreach ([static fn() => Payments::refund($id, 1), static fn() => Sync::issue($id)] as $work) {
            try {
                $work();
                self::fail('Deveria recusar.');
            } catch (ShopException) {
                self::assertSame('paid', Orders::find($id)->status);
            }
        }
    }

    public function testNeedsTheStockInTheErpAndSeparateChannels(): void
    {
        self::assertSame(['20', '30'], [Sales::guess('shopee'), Sales::guess('tiktokshop')]);
        Store::set('erp.bling.channel', '40');
        Sync::start('loja');
        $refused = 0;
        foreach ([[], ['shopee' => '20', 'tiktokshop' => '20'], ['shopee' => '40'], ['shopee' => '20']] as $i => $channels) {
            try {
                Sales::start($channels);
            } catch (ShopException) {
                $refused++;
            }
            $i === 2 || $this->turnOn();
            $i === 2 && Sync::start('loja');
        }
        self::assertSame(4, $refused);
        self::assertFalse(Sales::active());
    }

    public function testMissingProductsGoWithTheirStock(): void
    {
        $variant = $this->variant(5);
        $this->turnOn();
        Sync::sweep();
        self::assertSame([], $this->products);
        self::assertSame(1, Sync::export());
        // A criação foi feita, mas a resposta se perdeu; depois o saldo é recusado. O zero de lá nunca chega à loja.
        $this->lose = 'POST /produtos';
        Sync::sweep();
        self::assertNotSame('', (string)Store::setting('erp.problem'));
        $this->refuse = 'POST /estoques';
        Sync::sweep();
        Sync::sweep();
        self::assertSame([5, 0], $this->stock($variant));
        $this->refuse = '';
        $this->cycle();
        self::assertSame(5, array_values($this->products)[0]['saldo']);
        $this->cycle();
        self::assertSame([5, 0], $this->stock($variant));
        self::assertSame(0, Sync::export());
    }

    public function testExportKeepsTheBalanceOfWhatAlreadyExistsThere(): void
    {
        $variant = $this->variant(5);
        $this->turnOn();
        Sync::sweep();
        $this->products[(string)Db::value('SELECT sku FROM shop_variants WHERE id=:v', ['v' => $variant])] = ['id' => 100, 'saldo' => 9];
        Sync::export();
        $this->cycle();
        self::assertSame([9, 0], $this->stock($variant));
    }

    public function testExportCountsTheSaleThatIsStillOnTheWay(): void
    {
        $variant = $this->variant(5);
        $this->turnOn();
        $order = $this->order($variant, 2);
        Payments::confirmManually((int)$order->id, 1);
        Sync::export();
        $this->cycle();
        $this->cycle();
        self::assertSame(3, array_values($this->products)[0]['saldo']);
        self::assertSame([3, 0], $this->stock($variant));
    }
}
