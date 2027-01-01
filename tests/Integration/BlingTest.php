<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Erp\Bling;
use Source\Services\Shop\Erp\Sync;
use Source\Services\Shop\Invoices;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** O Bling daqui é simulado a partir da referência oficial: nenhum destes testes prova uma conta real. */
final class BlingTest extends ShopTestCase
{
    /** @var array<string,array{id:int,preco:float,saldo:int}> produtos do Bling por código */
    private array $products = [];
    /** @var array<int,array> pedidos do Bling por id */
    private array $orders = [];
    private int $contacts = 0;
    /** @var array{situacao:int,recusa:?string} */
    private array $invoice = ['situacao' => 0, 'recusa' => null];
    /** Chamadas que respondem e depois "caem", para simular a resposta perdida. */
    private string $lose = '';

    protected function setUp(): void
    {
        parent::setUp();
        Bling::$interval = 0;
        Secrets::put('bling', ['client_id' => 'app', 'client_secret' => 'segredo', 'access_token' => 'vale', 'refresh_token' => 'r1', 'expires_at' => time() + 3600, 'deposit' => '7', 'deposits' => ['7' => 'Geral']]);
        $this->answer($this->bling(...));
    }

    private function bling(string $method, string $url, ?array $body): array
    {
        $path = substr((string)parse_url($url, PHP_URL_PATH), strlen('/Api/v3'));
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $data = static fn(mixed $rows): array => [200, ['data' => $rows]];
        $answer = match (true) {
            $path === '/contatos' && $method === 'GET' => $data([]),
            $path === '/contatos' => [201, ['data' => ['id' => 500 + ++$this->contacts]]],
            $path === '/formas-pagamentos' => $data([['id' => 1, 'tipoPagamento' => 1, 'padrao' => 1], ['id' => 2, 'tipoPagamento' => 17]]),
            $path === '/produtos' && $method === 'GET' => $data(array_values(array_filter(array_map(static fn(string $sku, array $p): array => ['id' => $p['id'], 'codigo' => $sku, 'nome' => "Produto {$sku}", 'preco' => $p['preco'], 'formato' => $p['formato'] ?? 'S', 'situacao' => 'A'], array_keys($this->products), $this->products), static fn(array $row): bool => !isset($query['codigos']) || in_array($row['codigo'], $query['codigos'], true)))),
            $path === '/produtos' => $this->create($body),
            $path === '/estoques/saldos' => $data(array_values(array_map(static fn(array $p): array => ['produto' => ['id' => $p['id']], 'saldoFisicoTotal' => $p['saldo'], 'saldoVirtualTotal' => $p['saldo'], 'depositos' => []], array_filter($this->products, static fn(array $p): bool => in_array((string)$p['id'], $query['idsProdutos'], true))))),
            $path === '/estoques' => $this->balance($body),
            str_starts_with($path, '/produtos/') => $this->price((int)substr($path, 10), $body),
            $path === '/pedidos/vendas' && $method === 'GET' => $data(array_values(array_filter($this->orders, static fn(array $o): bool => in_array($o['numeroLoja'], $query['numerosLojas'], true)))),
            $path === '/pedidos/vendas' => $this->sell($body),
            (bool)preg_match('~^/pedidos/vendas/(\d+)(?:/([a-z-]+)(?:/(\d+))?)?$~', $path, $m) => $this->change((int)$m[1], $m[2] ?? '', $m[3] ?? ''),
            $path === '/nfe/900' => $data(['id' => 900, 'situacao' => $this->invoice['situacao'], 'numero' => '000077', 'chaveAcesso' => str_repeat('1', 44), 'linkPDF' => 'https://bling.test/danfe/900']),
            $path === '/nfe/900/enviar' => $this->authorize(),
            default => self::fail("Chamada inesperada: {$method} {$path}"),
        };
        if ($this->lose !== '' && $this->lose === "{$method} {$path}") {
            $this->lose = '';
            throw new \RuntimeException('Sem resposta');
        }
        return $answer;
    }

    private function create(array $body): array
    {
        self::assertArrayNotHasKey($body['codigo'], $this->products, 'Produto criado em dobro.');
        $this->products[$body['codigo']] = ['id' => 100 + count($this->products), 'preco' => $body['preco'], 'saldo' => 0];
        return [201, ['data' => ['id' => $this->products[$body['codigo']]['id']]]];
    }

    private function price(int $id, array $body): array
    {
        $this->products[$this->sku($id)]['preco'] = $body['preco'];
        return [200, []];
    }

    private function balance(array $body): array
    {
        self::assertSame('B', $body['operacao']);
        self::assertSame(7, $body['deposito']['id']);
        $this->products[$this->sku($body['produto']['id'])]['saldo'] = $body['quantidade'];
        return [201, ['data' => ['id' => 1]]];
    }

    private function sell(array $body): array
    {
        $lines = array_sum(array_map(static fn(array $i): float => $i['valor'] * $i['quantidade'], $body['itens']));
        $total = round($lines - $body['desconto']['valor'] + $body['transporte']['frete'], 2);
        self::assertEqualsWithDelta($body['parcelas'][0]['valor'], $total, 0.001, 'O total do Bling não bate com o pago.');
        $id = 800 + count($this->orders);
        $this->orders[$id] = $body + ['id' => $id, 'total' => $total, 'situacao' => ['id' => 6, 'valor' => 0], 'baixado' => false];
        return [201, ['data' => ['id' => $id]]];
    }

    private function change(int $id, string $action, string $value): array
    {
        $order = &$this->orders[$id];
        if ($action === 'lancar-estoque') {
            if ($order['baixado']) {
                return [400, ['error' => ['description' => 'O estoque deste pedido já foi lançado.']]];
            }
            $order['baixado'] = true;
            $this->shift($order, -1);
        } elseif ($action === 'estornar-estoque') {
            $order['baixado'] = false;
            $this->shift($order, 1);
        } elseif ($action === 'situacoes') {
            $order['situacao'] = ['id' => (int)$value, 'valor' => $value === '12' ? 2 : 1];
        } elseif ($action === 'gerar-nfe') {
            self::assertArrayNotHasKey('notaFiscal', $order, 'Nota gerada em dobro.');
            $order['notaFiscal'] = ['id' => 900];
            $this->invoice['situacao'] = 1;
            return [201, ['idNotaFiscal' => 900]];
        }
        return [200, ['data' => $order]];
    }

    private function shift(array $order, int $sign): void
    {
        foreach ($order['itens'] as $item) {
            $this->products[$this->sku($item['produto']['id'])]['saldo'] += $sign * $item['quantidade'];
        }
    }

    private function authorize(): array
    {
        if ($this->invoice['recusa']) {
            $this->invoice['situacao'] = 4;
            return [400, ['error' => ['type' => 'VALIDATION_ERROR', 'message' => 'Erro', 'fields' => [['msg' => $this->invoice['recusa']]]]]];
        }
        $this->invoice['situacao'] = 5;
        return [200, ['data' => ['xml' => '<x/>']]];
    }

    private function sku(int $id): string
    {
        foreach ($this->products as $sku => $product) {
            if ($product['id'] === $id) {
                return $sku;
            }
        }
        self::fail("Produto {$id} não existe no Bling.");
    }

    private function skuOf(int $variant): string
    {
        return Db::value('SELECT sku FROM shop_variants WHERE id=:v', ['v' => $variant]);
    }

    private function turnOn(string $source): void
    {
        Sync::start($source);
        // As vendas do teste acontecem no mesmo segundo em que a sincronização é ligada.
        Store::set('erp.since', date('Y-m-d H:i:s', time() - 60));
    }

    private function sold(int $variant, int $quantity = 1): int
    {
        $order = $this->order($variant, $quantity);
        Payments::confirmManually((int)$order->id, 1);
        return (int)$order->id;
    }

    /** Uma volta do processo de segundo plano. */
    private function cycle(): void
    {
        Db::run('UPDATE shop_jobs SET run_at=NOW()');
        Jobs::work();
        Sync::sweep();
        self::assertSame('', (string)Store::setting('erp.problem'));
        Jobs::work();
    }

    private function wait(): void
    {
        Db::run("UPDATE shop_erp_products SET synced_at=DATE_SUB(NOW(), INTERVAL 7 HOUR) WHERE synced_at IS NOT NULL");
    }

    public function testNothingLeavesTheStoreBeforeTurningOn(): void
    {
        $this->sold($this->variant());
        Sync::sweep();
        Jobs::work();
        self::assertSame([], $this->requests);
    }

    public function testStoreCommandsTheStockAndTheOrderEntersOnce(): void
    {
        $variant = $this->variant(5);
        $this->turnOn('loja');
        $this->cycle();
        $sku = $this->skuOf($variant);
        self::assertSame(5, $this->products[$sku]['saldo']);

        $order = $this->sold($variant, 2);
        $this->cycle();
        $this->cycle();
        self::assertCount(1, $this->orders);
        self::assertSame(3, $this->products[$sku]['saldo']);
        self::assertSame([3, 0], $this->stock($variant));
        self::assertSame('sent', Sync::find($order)->status);

        // Alguém mexeu no saldo pelo Bling: a loja, que manda, corrige.
        $this->products[$sku]['saldo'] = 40;
        $this->wait();
        $this->cycle();
        self::assertSame(3, $this->products[$sku]['saldo']);
    }

    public function testStockIsNotPushedWhileASaleIsOnTheWay(): void
    {
        $variant = $this->variant(5);
        $this->turnOn('loja');
        $this->cycle();
        $this->sold($variant, 2);
        Sync::sweep();
        self::assertSame(5, $this->products[$this->skuOf($variant)]['saldo']);
    }

    public function testErpCommandsTheStockWithoutLosingSales(): void
    {
        $variant = $this->variant(1);
        $sku = $this->skuOf($variant);
        $this->products[$sku] = ['id' => 101, 'preco' => 150.0, 'saldo' => 10];
        Store::set('erp.prices', '1');
        $this->turnOn('erp');
        Sync::sweep();
        self::assertSame([10, 0], $this->stock($variant));
        self::assertSame('150.00', Db::value('SELECT price FROM shop_variants WHERE id=:v', ['v' => $variant]));

        // Venda paga e ainda fora do Bling: receber o saldo dele não pode devolver as peças.
        $this->sold($variant, 3);
        $this->wait();
        Sync::sweep();
        self::assertSame([7, 0], $this->stock($variant));
        $this->cycle();
        self::assertSame(7, $this->products[$sku]['saldo']);
        $this->wait();
        $this->cycle();
        self::assertSame([7, 0], $this->stock($variant));

        // Venda em outro canal, avisada pelo Bling.
        $this->products[$sku]['saldo'] = 4;
        Sync::notice('stock.updated', ['produto' => ['id' => 101]]);
        Jobs::work();
        self::assertSame([4, 0], $this->stock($variant));
    }

    public function testLostAnswersDoNotDuplicate(): void
    {
        $variant = $this->variant(5);
        $this->turnOn('loja');
        $this->cycle();
        $this->sold($variant);
        $this->lose = 'POST /pedidos/vendas';
        $this->cycle();
        $this->lose = 'POST /pedidos/vendas/800/lancar-estoque';
        $this->cycle();
        $this->cycle();
        self::assertCount(1, $this->orders);
        self::assertSame(1, $this->contacts);
        self::assertSame(4, $this->products[$this->skuOf($variant)]['saldo']);
    }

    public function testRefundBeforeShippingUndoesTheOrder(): void
    {
        $variant = $this->variant(5);
        $this->products[$this->skuOf($variant)] = ['id' => 101, 'preco' => 100.0, 'saldo' => 5];
        $this->turnOn('erp');
        $order = $this->sold($variant);
        $this->cycle();
        self::assertSame(4, $this->products[$this->skuOf($variant)]['saldo']);
        Payments::refund($order, 1);
        $this->cycle();
        $this->cycle();
        self::assertSame(2, $this->orders[800]['situacao']['valor']);
        self::assertSame(5, $this->products[$this->skuOf($variant)]['saldo']);
        self::assertSame('cancelled', Sync::find($order)->status);
    }

    public function testUnknownSkuStopsWithAClearMessageAndCanBeRetried(): void
    {
        $variant = $this->variant(5);
        $this->turnOn('erp');
        $order = $this->sold($variant);
        $this->cycle();
        self::assertSame('error', Sync::find($order)->status);
        self::assertStringContainsString($this->skuOf($variant), Sync::find($order)->error);
        self::assertCount(1, Sync::status()['orders']);
        $this->products[$this->skuOf($variant)] = ['id' => 101, 'preco' => 100.0, 'saldo' => 5];
        Sync::queue($order);
        $this->cycle();
        self::assertSame('sent', Sync::find($order)->status);
    }

    public function testGiftGoesForOneCentAndTheTotalStillMatches(): void
    {
        $variant = $this->variant(5);
        $this->turnOn('loja');
        $order = $this->sold($variant);
        $gift = Db::one('SELECT * FROM shop_order_items WHERE order_id=:o', ['o' => $order]);
        Db::insert('shop_order_items', ['order_id' => $order, 'variant_id' => $variant, 'name' => 'Brinde', 'sku' => $gift->sku, 'quantity' => 1, 'unit_price' => '0.00', 'total' => '0.00', 'gift' => 1]);
        $this->cycle();
        self::assertSame(0.01, $this->orders[800]['itens'][1]['valor']);
        self::assertEqualsWithDelta((float)Orders::find($order)->total, $this->orders[800]['total'], 0.001);
    }

    public function testInvoiceIsIssuedOnceAndComesBackToTheOrder(): void
    {
        $this->turnOn('loja');
        $order = $this->sold($this->variant());
        $this->invoice['recusa'] = 'Informe o NCM do produto.';
        try {
            Sync::issue($order);
            self::fail('A recusa deveria aparecer.');
        } catch (ShopException $exception) {
            self::assertStringContainsString('NCM', $exception->getMessage());
        }
        self::assertNull(Invoices::find($order));
        $this->invoice['recusa'] = null;
        self::assertSame('Nota fiscal emitida.', Sync::issue($order));
        $invoice = Invoices::find($order);
        self::assertSame(['77', 'bling', 'https://bling.test/danfe/900'], [$invoice->number, $invoice->source, $invoice->url]);
        // Cancelada por lá, some daqui.
        $this->invoice['situacao'] = 2;
        Sync::notice('invoice.updated', ['id' => 900]);
        Jobs::work();
        self::assertNull(Invoices::find($order));
    }

    public function testRefundWithInvoiceIsLeftToThePerson(): void
    {
        $this->turnOn('loja');
        $order = $this->sold($this->variant());
        Sync::issue($order);
        Payments::refund($order, 1);
        $this->cycle();
        self::assertSame(0, $this->orders[800]['situacao']['valor']);
        self::assertSame(1, (int)Db::value("SELECT COUNT(*) FROM shop_order_events WHERE order_id=:o AND type='attention' AND message LIKE '%Cancele a nota%'", ['o' => $order]));
    }

    public function testShippingInTheErpReachesTheCustomer(): void
    {
        $this->turnOn('loja');
        $order = $this->sold($this->variant());
        $this->cycle();
        $this->orders[800]['situacao']['valor'] = 1;
        $this->orders[800]['transporte']['volumes'] = [['codigoRastreamento' => 'BR123']];
        Sync::notice('order.updated', ['id' => 800]);
        Jobs::work();
        self::assertSame(['shipped', 'BR123'], [Orders::find($order)->status, Orders::find($order)->tracking_code]);
    }

    public function testImportCreatesDraftsOnlyForNewSimpleProducts(): void
    {
        $variant = $this->variant();
        $this->products = [$this->skuOf($variant) => ['id' => 1, 'preco' => 10.0, 'saldo' => 1], 'NOVO-1' => ['id' => 2, 'preco' => 59.9, 'saldo' => 1], 'PAI' => ['id' => 3, 'preco' => 10.0, 'saldo' => 1, 'formato' => 'V']];
        Sync::import(1);
        Sync::import(1);
        self::assertSame(2, (int)Db::value('SELECT COUNT(*) FROM shop_products'));
        self::assertSame(['draft', '59.90'], array_values((array)Db::one("SELECT p.status, v.price FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.sku='NOVO-1'")));
        self::assertSame(1, Sync::imported()['variations']);
    }

    public function testRenewsTheAccessAndAsksToReconnectWhenItEnds(): void
    {
        Secrets::put('bling', ['expires_at' => time() - 10] + Secrets::get('bling'));
        $this->answer(static fn(string $m, string $url): array => [200, str_contains($url, 'oauth') ? ['access_token' => 'novo', 'refresh_token' => 'r2', 'expires_in' => 21600] : ['data' => []]]);
        (new Bling())->balances(['1']);
        self::assertSame('Basic ' . base64_encode('app:segredo'), $this->requests[0]['headers']['Authorization']);
        self::assertSame('Bearer novo', $this->requests[1]['headers']['Authorization']);

        Secrets::put('bling', ['expires_at' => time() - 10] + Secrets::get('bling'));
        $this->answer(static fn(): array => [400, ['error' => ['type' => 'invalid_grant', 'description' => 'Token vencido']]]);
        $this->turnOn('loja');
        $this->variant();
        Sync::sweep();
        self::assertStringContainsString('Conecte a conta de novo', (string)Store::setting('erp.problem'));
        self::assertFalse((new Bling())->connected());
        self::assertSame('app', Secrets::get('bling')['client_id']);
    }

    public function testNoticeNeedsTheSignatureOfTheApp(): void
    {
        self::assertTrue(Bling::validSignature('{"a":1}', 'sha256=' . hash_hmac('sha256', '{"a":1}', 'segredo')));
        self::assertFalse(Bling::validSignature('{"a":2}', 'sha256=' . hash_hmac('sha256', '{"a":1}', 'segredo')));
        Bling::disconnect();
        Secrets::put('bling', []);
        self::assertFalse(Bling::validSignature('{}', 'sha256=' . hash_hmac('sha256', '{}', '')));
    }
}
