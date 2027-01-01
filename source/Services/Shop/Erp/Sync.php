<?php

declare(strict_types=1);

namespace Source\Services\Shop\Erp;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\Invoices;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\PlanLimits;
use Source\Services\Shop\Shipments;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Stock;
use Source\Services\Shop\Store;
use Source\Support\AppLogger;

/**
 * Mantém a loja e o ERP do lojista de acordo.
 *
 * Tudo parte da comparação entre os dois lados, feita pelo processo de segundo plano: o fechamento da compra não espera o ERP nem
 * depende dele. Um só lado manda no estoque, escolhido pelo lojista em erp.source:
 *
 *   loja: o saldo físico da loja é gravado no ERP como valor absoluto, então repetir não soma nem subtrai de novo.
 *   erp:  a loja recebe o disponível do ERP menos os pedidos pagos que o ERP ainda não baixou.
 */
final class Sync
{
    public const PROVIDERS = ['bling' => 'Bling'];
    private const PAID = "('paid','processing','shipped','delivered')";
    /** Tempo de cada volta. Com várias lojas na instalação, uma não pode segurar as outras. */
    private const BUDGET = 40;

    public static function client(): Erp
    {
        return new Bling();
    }

    public static function provider(): string
    {
        return 'bling';
    }

    public static function label(): string
    {
        return self::PROVIDERS[self::provider()];
    }

    /** Conectado e ligado pelo lojista. Antes disso nada é enviado nem recebido. */
    public static function active(): bool
    {
        return Store::enabled('erp.enabled') && self::client()->connected();
    }

    public static function fromErp(): bool
    {
        return Store::setting('erp.source') === 'erp';
    }

    /** Liga a sincronização com as escolhas da tela. Pedidos pagos antes deste momento não são enviados sozinhos. */
    public static function start(string $source): void
    {
        $changed = !Store::enabled('erp.enabled') || Store::setting('erp.source') !== $source;
        if (!Store::enabled('erp.enabled')) {
            Store::set('erp.since', date('Y-m-d H:i:s'));
        }
        Store::set('erp.source', $source);
        Store::set('erp.enabled', '1');
        if ($changed) {
            self::recheck();
        }
    }

    /** Esquece os saldos combinados: a próxima volta confere tudo de novo. */
    public static function recheck(): void
    {
        Db::run('UPDATE shop_erp_products SET stock=NULL, price=NULL, synced_at=NULL WHERE provider=:p', ['p' => self::provider()]);
    }

    /** Chamado de minuto em minuto pelo processo de segundo plano. */
    public static function sweep(): void
    {
        $erp = self::client();
        if (!$erp->connected()) {
            return;
        }
        try {
            if ($erp instanceof Bling) {
                $erp->keepAlive();
            }
            if (!self::active()) {
                return;
            }
            $until = microtime(true) + self::BUDGET;
            self::enqueue();
            self::follow($until);
            self::fromErp() && self::seed($erp, $until);
            self::link($erp, $until);
            Sales::sweep($erp, $until);
            self::fromErp() ? self::pull($erp, $until) : self::push($erp, $until);
            self::problem('');
        } catch (\Throwable $exception) {
            self::problem($exception->getMessage());
            AppLogger::log('warning', self::label() . ': ' . $exception->getMessage(), ['event_type' => 'erp_sweep_failed'], 'shop');
        }
    }

    // Pedidos

    private static function enqueue(): void
    {
        $scope = Store::enabled('erp.marketplaces') ? '' : " AND o.channel IN ('site','conversa')";
        $rows = Db::all(
            'SELECT o.id FROM shop_orders o LEFT JOIN shop_erp_orders l ON l.order_id=o.id AND l.provider=:p
             WHERE o.stock_elsewhere=0 AND o.voucher=0 AND o.status IN ' . self::PAID . " AND o.paid_at>=:s{$scope} AND (l.order_id IS NULL OR (l.status='queued' AND l.updated_at<DATE_SUB(NOW(), INTERVAL 3 HOUR))) ORDER BY o.paid_at LIMIT 50",
            ['p' => self::provider(), 's' => self::since()]
        );
        foreach ($rows as $row) {
            self::queue((int)$row->id);
        }
        foreach (Db::all("SELECT l.order_id FROM shop_erp_orders l JOIN shop_orders o ON o.id=l.order_id WHERE l.provider=:p AND l.status IN ('queued','sent','error') AND o.stock_elsewhere=0 AND o.status='refunded' AND o.shipped_at IS NULL LIMIT 50", ['p' => self::provider()]) as $row) {
            Jobs::push('erp.cancel', ['order_id' => (int)$row->order_id], "erp.cancel:{$row->order_id}");
        }
    }

    public static function queue(int $orderId): void
    {
        Db::run("INSERT INTO shop_erp_orders (provider, order_id) VALUES (:p, :o) ON DUPLICATE KEY UPDATE status='queued', error=NULL, updated_at=NOW()", ['p' => self::provider(), 'o' => $orderId]);
        Jobs::push('erp.order', ['order_id' => $orderId], "erp.order:{$orderId}");
    }

    /** O lojista lançou este pedido no ERP por conta própria. */
    public static function skip(int $orderId): void
    {
        Db::run("UPDATE shop_erp_orders SET status='skipped', error=NULL WHERE provider=:p AND order_id=:o AND external_id IS NULL", ['p' => self::provider(), 'o' => $orderId]);
    }

    public static function find(int $orderId): ?object
    {
        return Db::one('SELECT * FROM shop_erp_orders WHERE provider=:p AND order_id=:o', ['p' => self::provider(), 'o' => $orderId]);
    }

    /** Envia o pedido e baixa o estoque lá. Cada passo fica gravado, e a repetição continua de onde parou. */
    public static function send(int $orderId): void
    {
        self::locked($orderId, static function () use ($orderId): void {
            $link = self::find($orderId);
            if (!$link || $link->status !== 'queued') {
                return;
            }
            try {
                self::deliver($orderId, $link);
            } catch (ErpException $exception) {
                self::mark($orderId, ['status' => 'error', 'error' => mb_substr($exception->getMessage(), 0, 500)]);
                Orders::event($orderId, 'attention', self::label() . ' não aceitou o pedido. ' . $exception->getMessage(), null, false);
            } catch (\Throwable $exception) {
                self::mark($orderId, ['error' => mb_substr($exception->getMessage(), 0, 500)]);
                throw $exception;
            }
        });
    }

    private static function deliver(int $orderId, object $link): void
    {
        $order = Orders::find($orderId);
        if (!$order || !in_array($order->status, ['paid', 'processing', 'shipped', 'delivered'], true)) {
            $link->external_id || self::mark($orderId, ['status' => 'cancelled', 'error' => null]);
            return;
        }
        $erp = self::client();
        $external = $link->external_id;
        if (!$external) {
            $order->payment_method = Db::value("SELECT IF(provider='asaas' AND method='card', 'credit', method) FROM shop_payments WHERE order_id=:o AND status='approved' ORDER BY id DESC LIMIT 1", ['o' => $orderId]);
            $lines = self::lines($erp, $orderId);
            // Uma resposta perdida pode ter deixado o pedido criado: procurar antes evita o segundo.
            $external = $erp->findOrder($order);
            if (!$external) {
                if (!($customer = $link->customer_id)) {
                    self::mark($orderId, ['customer_id' => $customer = $erp->customer($order)]);
                }
                $external = $erp->createOrder($order, $customer, $lines);
            }
            self::mark($orderId, ['external_id' => $external, 'sent_at' => date('Y-m-d H:i:s')]);
        }
        // Venda anterior à ligação já estava fora do saldo informado no ERP.
        if (!$link->stock_posted && self::counts($order)) {
            $erp->takeStock($external);
            self::mark($orderId, ['stock_posted' => 1]);
            self::disturb($orderId);
        }
        self::mark($orderId, ['status' => 'sent', 'error' => null]);
        Orders::event($orderId, 'erp', 'Pedido enviado ao ' . self::label() . '.', null, false);
    }

    /** @return list<array{id:?string,sku:string,name:string,quantity:int,unit:int}> */
    private static function lines(Erp $erp, int $orderId): array
    {
        $items = Orders::items($orderId);
        $ids = array_filter(array_map(static fn(object $item): int => (int)$item->variant_id, $items));
        $linked = $ids ? self::ensure($erp, $ids) : [];
        $lines = [];
        foreach ($items as $item) {
            if ($item->variant_id && empty($linked[(int)$item->variant_id])) {
                throw new ErpException("O SKU {$item->sku} não existe no " . self::label() . '. Cadastre lá com o mesmo código e tente de novo.');
            }
            $lines[] = [
                'id' => $linked[(int)$item->variant_id] ?? null, 'sku' => $item->sku, 'name' => trim($item->name . ' ' . $item->options_label), 'quantity' => (int)$item->quantity,
                // Nota fiscal não aceita item de graça: o brinde vai por um centavo, devolvido no desconto do pedido.
                'unit' => max(1, Money::cents($item->unit_price)),
            ];
        }
        return $lines;
    }

    public static function cancel(int $orderId): void
    {
        self::locked($orderId, static function () use ($orderId): void {
            $link = self::find($orderId);
            if (!$link || !in_array($link->status, ['queued', 'sent', 'error'], true)) {
                return;
            }
            if (!$link->external_id) {
                self::mark($orderId, ['status' => 'cancelled', 'error' => null]);
                return;
            }
            $erp = self::client();
            try {
                $invoice = $erp->order($link->external_id)->invoice;
                if ($invoice && in_array($erp->invoice($invoice)->status, ['issued', 'waiting'], true)) {
                    self::mark($orderId, ['status' => 'skipped', 'error' => null]);
                    Orders::event($orderId, 'attention', 'O pedido foi reembolsado, mas já tem nota fiscal. Cancele a nota e o pedido no ' . self::label() . '.', null, false);
                    return;
                }
                $erp->cancelOrder($link->external_id, (bool)$link->stock_posted);
            } catch (ErpException $exception) {
                self::mark($orderId, ['status' => 'skipped', 'error' => null]);
                Orders::event($orderId, 'attention', 'O pedido foi reembolsado, mas o ' . self::label() . ' não aceitou cancelar. Cancele por lá. ' . $exception->getMessage(), null, false);
                return;
            }
            self::mark($orderId, ['status' => 'cancelled', 'stock_posted' => 0, 'error' => null]);
            self::disturb($orderId);
            Orders::event($orderId, 'erp', 'Pedido cancelado no ' . self::label() . '.', null, false);
        });
    }

    // Nota fiscal e rastreio

    /** Emite a nota pelo ERP, a pedido de alguém no painel. @return string o que contar para a pessoa */
    public static function issue(int $orderId): string
    {
        if (!self::client()->connected()) {
            throw new ShopException('Conecte a conta do ' . self::label() . ' em Integrações.');
        }
        $order = Orders::find($orderId);
        if (!$order || !in_array($order->status, ['paid', 'processing', 'shipped', 'delivered'], true)) {
            throw new ShopException('A nota fiscal só pode ser emitida com o pedido pago.');
        }
        if ($order->stock_elsewhere) {
            throw new ShopException('A nota desta venda sai pelo ' . self::label() . ', que também a envia ao canal. Ela aparece aqui sozinha.');
        }
        if (Invoices::find($orderId)) {
            throw new ShopException('Este pedido já tem nota fiscal.');
        }
        try {
            return self::locked($orderId, static function () use ($orderId): string {
                $link = self::find($orderId);
                if ($link?->status === 'skipped') {
                    throw new ShopException('Este pedido foi lançado no ' . self::label() . ' por você. Emita a nota por lá e registre aqui.');
                }
                if (!$link?->external_id) {
                    if (!$link) {
                        Db::run('INSERT INTO shop_erp_orders (provider, order_id) VALUES (:p, :o)', ['p' => self::provider(), 'o' => $orderId]);
                    }
                    self::deliver($orderId, self::find($orderId));
                    $link = self::find($orderId);
                }
                $erp = self::client();
                // A nota pode já existir, feita lá ou numa tentativa cuja resposta se perdeu.
                $id = $erp->order($link->external_id)->invoice ?? $erp->draftInvoice($link->external_id);
                self::mark($orderId, ['invoice_id' => $id, 'checked_at' => null]);
                if ($erp->invoice($id)->status === 'draft') {
                    try {
                        $erp->sendInvoice($id);
                    } catch (ErpException $exception) {
                        throw new ErpException('A nota foi criada, mas não foi autorizada. ' . $exception->getMessage() . ' Corrija no ' . self::label() . ' e emita de novo.');
                    }
                }
                return self::apply($orderId, $erp->invoice($id))
                    ? 'Nota fiscal emitida.'
                    : 'A nota foi enviada e a Sefaz ainda não respondeu. A loja consulta sozinha e mostra aqui quando sair.';
            });
        } catch (ErpException $exception) {
            throw new ShopException($exception->getMessage());
        } catch (ShopException $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'erp_invoice_failed', 'order' => $order->number]);
            throw new ShopException('O ' . self::label() . ' não respondeu a tempo. Espere um minuto e tente de novo: a loja confere antes, e a nota não sai duas vezes.');
        }
    }

    /** Traz a nota e o rastreio que surgiram no ERP. */
    public static function refresh(int $orderId): void
    {
        $link = self::find($orderId);
        if (!$link?->external_id || $link->status === 'cancelled') {
            return;
        }
        self::mark($orderId, ['checked_at' => date('Y-m-d H:i:s')]);
        $erp = self::client();
        $state = $erp->order($link->external_id);
        if ($state->invoice) {
            if ($state->invoice !== $link->invoice_id) {
                self::mark($orderId, ['invoice_id' => $state->invoice]);
            }
            self::apply($orderId, $erp->invoice($state->invoice));
        }
        $order = Orders::find($orderId);
        if ($order->stock_elsewhere) {
            Sales::follow($order, $state);
            return;
        }
        // Quem posta pela etiqueta da loja já tem o rastreio certo.
        if ($state->shipped && $state->tracking && in_array($order->status, ['paid', 'processing'], true) && !Shipments::current($order)) {
            Orders::transition($orderId, 'shipped', null, ['tracking_code' => mb_substr($state->tracking, 0, 80)]);
        }
    }

    private static function apply(int $orderId, object $invoice): bool
    {
        if ($invoice->status === 'issued') {
            Invoices::receive($orderId, self::provider(), $invoice->number, $invoice->key, $invoice->url);
            return true;
        }
        if ($invoice->status === 'cancelled' && Invoices::find($orderId)?->source === self::provider()) {
            Invoices::remove($orderId, null, 'A nota fiscal foi cancelada no ' . self::label() . '.');
        }
        return false;
    }

    private static function follow(float $until): void
    {
        $rows = Db::all(
            "SELECT l.order_id FROM shop_erp_orders l JOIN shop_orders o ON o.id=l.order_id LEFT JOIN shop_invoices i ON i.order_id=o.id
             WHERE l.provider=:p AND l.status='sent' AND l.sent_at>DATE_SUB(NOW(), INTERVAL 45 DAY) AND (o.status IN ('paid','processing') OR (o.status IN ('shipped','delivered') AND i.order_id IS NULL))
             AND (l.checked_at IS NULL OR l.checked_at<DATE_SUB(NOW(), INTERVAL IF(l.invoice_id IS NOT NULL AND i.order_id IS NULL, 5, 30) MINUTE)) ORDER BY l.checked_at LIMIT 20",
            ['p' => self::provider()]
        );
        foreach ($rows as $row) {
            if (microtime(true) > $until) {
                return;
            }
            try {
                self::refresh((int)$row->order_id);
            } catch (ErpException $exception) {
                AppLogger::log('warning', self::label() . ': ' . $exception->getMessage(), ['event_type' => 'erp_refresh_failed', 'order_id' => (int)$row->order_id], 'shop');
            }
        }
    }

    // Produtos e estoque

    /** Liga pelo SKU as variações que ainda não têm par. */
    private static function link(Erp $erp, float $until): void
    {
        while (microtime(true) < $until) {
            // Um SKU que o ERP não tem volta a ser procurado a cada seis horas.
            $ids = array_column(Db::all(
                "SELECT v.id FROM shop_variants v JOIN shop_products p ON p.id=v.product_id LEFT JOIN shop_erp_products l ON l.variant_id=v.id AND l.provider=:p
                 WHERE p.status<>'archived' AND v.active=1 AND l.external_id IS NULL AND COALESCE(l.seed,0)=0 AND (l.synced_at IS NULL OR l.synced_at<DATE_SUB(NOW(), INTERVAL 6 HOUR)) ORDER BY v.id LIMIT 50",
                ['p' => self::provider()]
            ), 'id');
            if (!$ids) {
                return;
            }
            self::ensure($erp, array_map('intval', $ids), $until);
        }
    }

    /**
     * @param list<int> $variantIds
     * @return array<int,string> id no ERP por variação; as que faltam ficam com o motivo gravado
     */
    private static function ensure(Erp $erp, array $variantIds, float $until = INF): array
    {
        $linked = [];
        $missing = [];
        $rows = Db::all('SELECT v.*, p.name product_name, p.brand, p.ncm, l.external_id FROM shop_variants v JOIN shop_products p ON p.id=v.product_id LEFT JOIN shop_erp_products l ON l.variant_id=v.id AND l.provider=:p WHERE v.id IN (' . implode(',', array_unique($variantIds)) . ')', ['p' => self::provider()]);
        foreach ($rows as $row) {
            $row->external_id ? $linked[(int)$row->id] = $row->external_id : $missing[mb_strtoupper($row->sku)] = $row;
        }
        $found = $missing ? $erp->products(array_map(static fn(object $row): string => $row->sku, array_values($missing))) : [];
        foreach ($missing as $sku => $row) {
            $id = $found[$sku]->id ?? null;
            $error = null;
            if (!$id && self::fromErp()) {
                $error = "O SKU {$row->sku} não existe no " . self::label() . '. Cadastre lá com o mesmo código.';
            } elseif (!$id) {
                if (microtime(true) > $until) {
                    break;
                }
                $row->label = Catalog::optionsLabel($row->options_json);
                try {
                    $id = $erp->createProduct($row);
                } catch (ErpException $exception) {
                    $error = $exception->getMessage();
                }
            }
            Db::run(
                'INSERT INTO shop_erp_products (provider, variant_id, external_id, error, synced_at) VALUES (:p, :v, :x, :e, :t) ON DUPLICATE KEY UPDATE external_id=VALUES(external_id), stock=NULL, price=NULL, error=VALUES(error), synced_at=VALUES(synced_at)',
                ['p' => self::provider(), 'v' => $row->id, 'x' => $id, 'e' => $error === null ? null : mb_substr($error, 0, 500), 't' => $id ? null : date('Y-m-d H:i:s')]
            );
            if ($id) {
                $linked[(int)$row->id] = $id;
            }
        }
        return $linked;
    }

    /** Leva ao ERP, com o saldo de agora, os produtos que ele ainda não tem. Só para quem controla o estoque por lá. */
    public static function export(): int
    {
        if (!self::active() || !self::fromErp()) {
            throw new ShopException('Ligue primeiro a sincronização com o estoque controlado no ' . self::label() . '.');
        }
        $ids = array_column(Db::all(
            "SELECT v.id FROM shop_variants v JOIN shop_products p ON p.id=v.product_id LEFT JOIN shop_erp_products l ON l.variant_id=v.id AND l.provider=:p
             WHERE p.status<>'archived' AND v.active=1 AND l.external_id IS NULL AND COALESCE(l.seed,0)=0",
            ['p' => self::provider()]
        ), 'id');
        foreach ($ids as $id) {
            Db::run('INSERT INTO shop_erp_products (provider, variant_id, seed) VALUES (:p, :v, 1) ON DUPLICATE KEY UPDATE seed=1, error=NULL, synced_at=NULL', ['p' => self::provider(), 'v' => $id]);
        }
        return count($ids);
    }

    /**
     * Cadastro e saldo são dois passos no ERP. Entre um e outro o produto existe lá com zero, e receber esse zero tiraria a peça de
     * venda aqui: enquanto seed não volta a zero, o saldo do ERP não é lido.
     */
    private static function seed(Erp $erp, float $until): void
    {
        while (microtime(true) < $until && ($rows = Db::all(
            'SELECT l.variant_id, l.external_id, l.seed, v.*, p.name product_name, p.brand, p.ncm FROM shop_erp_products l JOIN shop_variants v ON v.id=l.variant_id JOIN shop_products p ON p.id=v.product_id WHERE l.provider=:p AND l.seed<>0 AND (l.error IS NULL OR l.synced_at<DATE_SUB(NOW(), INTERVAL 1 HOUR)) ORDER BY v.id LIMIT 50',
            ['p' => self::provider()]
        ))) {
            $found = $erp->products(array_column($rows, 'sku'));
            foreach ($rows as $row) {
                if (microtime(true) > $until) {
                    return;
                }
                self::plant($erp, $row, $row->external_id ?? $found[mb_strtoupper($row->sku)]->id ?? null);
            }
        }
    }

    private static function plant(Erp $erp, object $row, ?string $id): void
    {
        $variant = (int)$row->variant_id;
        if ($id && (int)$row->seed === 1) {
            // Já existia lá: vale o saldo de lá.
            self::note($variant, ['external_id' => $id, 'seed' => 0, 'stock' => null, 'error' => null, 'synced_at' => null]);
            return;
        }
        try {
            if (!$id) {
                self::note($variant, ['seed' => 2]);
                $row->label = Catalog::optionsLabel($row->options_json);
                $id = $erp->createProduct($row);
            }
            self::note($variant, ['external_id' => $id]);
            // Venda paga que ainda não chegou lá vai ser descontada pelo ERP quando chegar.
            $erp->setBalance($id, max(0, (int)Db::value('SELECT stock FROM shop_variants WHERE id=:v', ['v' => $variant])) + self::waiting($variant));
        } catch (ErpException $exception) {
            // Criado lá sem o saldo, o produto segue marcado: ler o zero dele tiraria a peça de venda aqui.
            self::note($variant, ['seed' => $id ? 2 : 0, 'error' => mb_substr($exception->getMessage(), 0, 500), 'synced_at' => date('Y-m-d H:i:s')]);
            return;
        }
        self::note($variant, ['seed' => 0, 'stock' => null, 'error' => null, 'synced_at' => null]);
    }

    private static function waiting(int $variantId): int
    {
        return (int)Db::value(self::unposted(':v', 'COALESCE(SUM(oi.quantity),0)'), ['v' => $variantId, 'p2' => self::provider(), 's' => self::since()]);
    }

    /** A loja manda: grava no ERP o saldo físico e o preço que mudaram. */
    private static function push(Erp $erp, float $until): void
    {
        // De hora em hora confere se alguém mudou o saldo por lá.
        foreach (self::due(60, ' AND l.stock IS NOT NULL') as $rows) {
            if (microtime(true) > $until) {
                return;
            }
            $balances = $erp->balances(array_map(static fn(object $row): string => $row->external_id, $rows));
            foreach ($rows as $row) {
                $same = ($balances[$row->external_id]->physical ?? null) === (int)$row->stock;
                self::note((int)$row->variant_id, ['synced_at' => date('Y-m-d H:i:s')] + ($same ? [] : ['stock' => null]));
            }
        }
        $prices = Store::enabled('erp.prices') ? ' OR l.price IS NULL OR l.price<>v.price' : '';
        // Enquanto uma venda não chega ao ERP, o saldo dela ainda não pode ir: a baixa do pedido descontaria de novo.
        $rows = Db::all(
            "SELECT l.*, v.stock now_stock, v.price now_price FROM shop_erp_products l JOIN shop_variants v ON v.id=l.variant_id
             WHERE l.provider=:p AND l.external_id IS NOT NULL AND (l.stock IS NULL OR l.stock<>v.stock{$prices}) AND (l.error IS NULL OR l.synced_at<DATE_SUB(NOW(), INTERVAL 1 HOUR))
             AND NOT EXISTS (" . self::unposted('l.variant_id') . ') ORDER BY l.synced_at LIMIT 200',
            ['p' => self::provider(), 'p2' => self::provider(), 's' => self::since()]
        );
        foreach ($rows as $row) {
            if (microtime(true) > $until) {
                return;
            }
            $done = ['error' => null];
            try {
                if ($row->stock === null || (int)$row->stock !== (int)$row->now_stock) {
                    $erp->setBalance($row->external_id, max(0, (int)$row->now_stock));
                    $done['stock'] = (int)$row->now_stock;
                }
                if ($prices && $row->price !== $row->now_price) {
                    $erp->setPrice($row->external_id, Money::cents($row->now_price));
                    $done['price'] = $row->now_price;
                }
            } catch (ErpException $exception) {
                $done['error'] = mb_substr($exception->getMessage(), 0, 500);
            }
            self::note((int)$row->variant_id, $done + ['synced_at' => date('Y-m-d H:i:s')]);
        }
    }

    /** O ERP manda: a loja recebe o saldo e, se o lojista quiser, o preço. */
    private static function pull(Erp $erp, float $until): void
    {
        foreach (self::due(10) as $rows) {
            if (microtime(true) > $until) {
                return;
            }
            self::receive($erp, $rows);
        }
    }

    /** Aviso do ERP, já com a assinatura conferida. */
    public static function notice(string $event, array $data): void
    {
        [$subject] = explode('.', $event);
        $id = (string)($subject === 'stock' ? $data['produto']['id'] ?? '' : $data['id'] ?? '');
        if (!preg_match('/^\d{1,20}$/', $id)) {
            return;
        }
        if ($subject === 'stock') {
            self::active() && self::fromErp() && Jobs::push('erp.stock', ['external_id' => $id], "erp.stock:{$id}");
        } elseif (in_array($subject, ['order', 'invoice'], true)) {
            $order = Db::value('SELECT order_id FROM shop_erp_orders WHERE provider=:p AND ' . ($subject === 'order' ? 'external_id' : 'invoice_id') . '=:x LIMIT 1', ['p' => self::provider(), 'x' => $id]);
            if ($order) {
                Jobs::push('erp.refresh', ['order_id' => (int)$order], "erp.refresh:{$order}");
            } elseif ($subject === 'order' && Sales::active()) {
                // Pode ser venda de um canal. Quem decide é a leitura do pedido, e não o aviso.
                Jobs::push('erp.sale', ['external_id' => $id], "erp.sale:{$id}");
            }
        }
    }

    /** Aviso de que o saldo de um produto mudou no ERP. */
    public static function stockChanged(string $externalId): void
    {
        if (self::active() && self::fromErp()) {
            $rows = Db::all('SELECT l.*, v.sku FROM shop_erp_products l JOIN shop_variants v ON v.id=l.variant_id WHERE l.provider=:p AND l.external_id=:x AND l.seed=0', ['p' => self::provider(), 'x' => $externalId]);
            $rows && self::receive(self::client(), $rows);
        }
    }

    /** @param list<object> $rows */
    private static function receive(Erp $erp, array $rows): void
    {
        // O saldo é lido antes de travar a peça: uma venda paga nesse intervalo ainda aparece como não baixada.
        $balances = $erp->balances(array_map(static fn(object $row): string => $row->external_id, $rows));
        $products = Store::enabled('erp.prices') ? $erp->products(array_map(static fn(object $row): string => $row->sku, $rows)) : [];
        foreach ($rows as $row) {
            $done = ['synced_at' => date('Y-m-d H:i:s')];
            if ($balance = $balances[$row->external_id] ?? null) {
                $done += ['stock' => self::adopt((int)$row->variant_id, $balance->available), 'error' => null];
            } else {
                // Sem resposta para este id, o produto saiu do ERP: volta a ser procurado pelo SKU.
                $done += ['external_id' => null, 'error' => "O produto {$row->sku} não está mais no " . self::label() . '.'];
            }
            $price = $products[mb_strtoupper($row->sku)]->price ?? 0;
            if ($price > 0) {
                Db::run('UPDATE shop_variants SET price=:v, compare_at=IF(compare_at>:v, compare_at, NULL) WHERE id=:id AND price<>:v', ['v' => Money::decimal($price), 'id' => $row->variant_id]);
                $done['price'] = Money::decimal($price);
            }
            self::note((int)$row->variant_id, $done);
        }
    }

    private static function adopt(int $variantId, int $available): int
    {
        return Db::transaction(static function () use ($variantId, $available): int {
            Db::one('SELECT id FROM shop_variants WHERE id=:v FOR UPDATE', ['v' => $variantId]);
            $stock = max(0, $available - self::waiting($variantId));
            Stock::adjust($variantId, $stock, null, self::provider());
            return $stock;
        });
    }

    /** Vendas pagas desta peça que o ERP ainda não baixou. */
    private static function unposted(string $variant, string $select = '1'): string
    {
        $scope = Store::enabled('erp.marketplaces') ? '' : " AND o.channel IN ('site','conversa')";
        return "SELECT {$select} FROM shop_order_items oi JOIN shop_orders o ON o.id=oi.order_id LEFT JOIN shop_erp_orders e ON e.order_id=o.id AND e.provider=:p2
            WHERE o.stock_elsewhere=0 AND oi.variant_id={$variant} AND o.status IN " . self::PAID . " AND o.paid_at>=:s{$scope} AND (e.order_id IS NULL OR (e.stock_posted=0 AND e.status IN ('queued','sent','error')))";
    }

    /** @return iterable<list<object>> grupos de até cem ligações para conferir */
    private static function due(int $minutes, string $where = ''): iterable
    {
        do {
            $rows = Db::all(
                "SELECT l.*, v.sku FROM shop_erp_products l JOIN shop_variants v ON v.id=l.variant_id WHERE l.provider=:p AND l.external_id IS NOT NULL AND l.seed=0{$where} AND (l.synced_at IS NULL OR l.synced_at<DATE_SUB(NOW(), INTERVAL {$minutes} MINUTE)) ORDER BY l.synced_at LIMIT 100",
                ['p' => self::provider()]
            );
            if ($rows) {
                yield $rows;
            }
        } while (count($rows) === 100);
    }

    /** Cria como rascunho, na loja, os produtos simples do ERP que ela ainda não tem. */
    public static function import(int $page): void
    {
        $result = $page === 1 ? ['created' => 0, 'variations' => 0, 'skipped' => 0] : self::imported();
        $catalog = self::client()->catalog($page);
        $stop = '';
        foreach ($catalog->items as $item) {
            if (!$item->simple) {
                $result['variations']++;
                continue;
            }
            if ($item->sku === '' || mb_strlen($item->sku) > 80 || mb_strlen($item->name) < 3 || $item->price <= 0) {
                $result['skipped']++;
                continue;
            }
            if (Db::value('SELECT 1 FROM shop_variants WHERE sku=:s', ['s' => $item->sku])) {
                continue;
            }
            try {
                PlanLimits::products();
            } catch (ShopException $exception) {
                $stop = $exception->getMessage();
                break;
            }
            Db::transaction(static function () use ($item): void {
                $name = mb_substr(strip_tags($item->name), 0, 180);
                $id = Db::insert('shop_products', ['name' => $name, 'slug' => Catalog::uniqueSlug('shop_products', $name), 'status' => 'draft']);
                Db::insert('shop_variants', ['product_id' => $id, 'sku' => $item->sku, 'gtin' => strlen($item->gtin) <= 14 ? ($item->gtin ?: null) : null, 'price' => Money::decimal($item->price)]);
            });
            $result['created']++;
        }
        $more = $catalog->more && $stop === '';
        Store::set('erp.import', json_encode(['running' => $more, 'stop' => $stop, 'at' => time()] + $result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if ($more) {
            Jobs::push('erp.import', ['page' => $page + 1], 'erp.import');
        }
    }

    public static function imported(): array
    {
        return json_decode((string)Store::setting('erp.import'), true) ?: [];
    }

    /** Números e pendências para a tela. */
    public static function status(): array
    {
        $p = ['p' => self::provider()];
        return [
            'linked' => (int)Db::value('SELECT COUNT(*) FROM shop_erp_products WHERE provider=:p AND external_id IS NOT NULL', $p),
            'variants' => (int)Db::value("SELECT COUNT(*) FROM shop_variants v JOIN shop_products s ON s.id=v.product_id WHERE s.status<>'archived' AND v.active=1"),
            'sent' => (int)Db::value("SELECT COUNT(*) FROM shop_erp_orders WHERE provider=:p AND status='sent'", $p),
            'queued' => (int)Db::value("SELECT COUNT(*) FROM shop_erp_orders WHERE provider=:p AND status='queued'", $p),
            'last' => Db::value('SELECT MAX(synced_at) FROM shop_erp_products WHERE provider=:p', $p),
            'orders' => Db::all("SELECT o.id, o.number, l.error, l.external_id FROM shop_erp_orders l JOIN shop_orders o ON o.id=l.order_id WHERE l.provider=:p AND l.status='error' ORDER BY o.id DESC LIMIT 20", $p),
            'products' => Db::all('SELECT v.product_id, v.sku, s.name, l.error FROM shop_erp_products l JOIN shop_variants v ON v.id=l.variant_id JOIN shop_products s ON s.id=v.product_id WHERE l.provider=:p AND l.error IS NOT NULL ORDER BY l.synced_at DESC LIMIT 20', $p),
            'problem' => (string)Store::setting('erp.problem'), 'import' => self::imported(),
        ];
    }

    public static function problem(string $message): void
    {
        if ((string)Store::setting('erp.problem') !== $message) {
            Store::set('erp.problem', mb_substr($message, 0, 250));
        }
    }

    /** Esta venda entra na conta do estoque? Só as pagas depois de ligar a sincronização. */
    private static function counts(object $order): bool
    {
        return Store::enabled('erp.enabled') && $order->paid_at && $order->paid_at >= self::since();
    }

    private static function since(): string
    {
        return Store::setting('erp.since') ?: '9999-12-31 00:00:00';
    }

    /** O ERP mexeu no saldo destas peças por conta do pedido: o combinado precisa ser conferido. */
    private static function disturb(int $orderId): void
    {
        Db::run('UPDATE shop_erp_products SET stock=NULL WHERE provider=:p AND variant_id IN (SELECT variant_id FROM shop_order_items WHERE order_id=:o)', ['p' => self::provider(), 'o' => $orderId]);
    }

    private static function mark(int $orderId, array $data): void
    {
        self::write('shop_erp_orders', 'order_id', $orderId, $data);
    }

    private static function note(int $variantId, array $data): void
    {
        self::write('shop_erp_products', 'variant_id', $variantId, $data);
    }

    private static function write(string $table, string $key, int $id, array $data): void
    {
        $set = implode(',', array_map(static fn(string $column): string => "{$column}=:{$column}", array_keys($data)));
        Db::run("UPDATE {$table} SET {$set} WHERE provider=:row_provider AND {$key}=:row_id", $data + ['row_provider' => self::provider(), 'row_id' => $id]);
    }

    /** O painel e o processo de segundo plano nunca mexem no mesmo pedido ao mesmo tempo. */
    private static function locked(int $orderId, callable $work): mixed
    {
        $name = 'loja_erp_' . md5(CONF_DB_NAME) . "_{$orderId}";
        if ((int)Db::value('SELECT GET_LOCK(:n, 5)', ['n' => $name]) !== 1) {
            throw new ShopException('Este pedido está sendo enviado agora. Espere alguns segundos e atualize a página.');
        }
        try {
            return $work();
        } finally {
            Db::value('SELECT RELEASE_LOCK(:n)', ['n' => $name]);
        }
    }
}
