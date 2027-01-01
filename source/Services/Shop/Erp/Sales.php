<?php

declare(strict_types=1);

namespace Source\Services\Shop\Erp;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Channels;
use Source\Services\Shop\Db;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/**
 * Vendas da Shopee e do TikTok Shop, que entram na loja pelo ERP do lojista.
 *
 * O canal conversa com o ERP, e a loja só lê o ERP. Por isso o estoque precisa ser controlado lá: a venda entra aqui sem mexer
 * em quantidade (shop_orders.stock_elsewhere), e o saldo novo chega pela sincronização. O pedido já nasce ligado ao do ERP, então
 * nunca é enviado de volta.
 */
final class Sales
{
    /** Canal da loja => como reconhecer o canal correspondente na lista do ERP. */
    public const PLACES = ['shopee' => '/shopee/iu', 'tiktokshop' => '/tik\s*tok/iu'];
    public const FROM = ['shopee' => 'da Shopee', 'tiktokshop' => 'do TikTok Shop'];
    private const AT = ['shopee' => 'na Shopee', 'tiktokshop' => 'no TikTok Shop'];
    private const EVERY = 300;

    public static function active(): bool
    {
        return Store::enabled('erp.sales.enabled') && Sync::active() && Sync::fromErp() && self::chosen();
    }

    /** @return array<string,string> canal da loja => id do canal no ERP */
    public static function chosen(): array
    {
        $chosen = [];
        foreach (array_keys(self::PLACES) as $place) {
            $chosen[$place] = (string)Store::setting("erp.sales.{$place}");
        }
        return array_filter($chosen, static fn(string $id): bool => $id !== '');
    }

    /** O canal que parece ser este, para a tela já vir preenchida. */
    public static function guess(string $place): string
    {
        $account = Secrets::get(Sync::provider());
        foreach ($account['channels'] ?? [] as $id => $name) {
            if (preg_match(self::PLACES[$place], $name . ' ' . ($account['channel_types'][$id] ?? ''))) {
                return (string)$id;
            }
        }
        return '';
    }

    /** @param array<string,string> $channels canal da loja => id do canal no ERP, vazio para não receber */
    public static function start(array $channels): void
    {
        if (!Sync::active() || !Sync::fromErp()) {
            throw new ShopException('Primeiro ligue a sincronização do ' . Sync::label() . ' com o estoque controlado no ' . Sync::label() . '.');
        }
        $picked = array_filter($channels);
        if (!$picked) {
            throw new ShopException('Escolha pelo menos um canal.');
        }
        if (count(array_unique($picked)) !== count($picked)) {
            throw new ShopException('Escolha um canal diferente para cada um.');
        }
        if (in_array((string)Store::setting('erp.bling.channel'), $picked, true)) {
            throw new ShopException('Este canal já é o das vendas da própria loja. Troque lá ou escolha outro.');
        }
        foreach (array_keys(self::PLACES) as $place) {
            $id = $channels[$place] ?? '';
            if ($id !== '' && (!Store::enabled('erp.sales.enabled') || (string)Store::setting("erp.sales.{$place}") !== $id)) {
                Store::set("erp.sales.{$place}.since", date('Y-m-d'));
            }
            Store::set("erp.sales.{$place}", $id);
        }
        Store::set('erp.sales.enabled', '1');
        Store::set('erp.sales.checked_at', '');
    }

    public static function stop(): void
    {
        Store::set('erp.sales.enabled', '0');
    }

    /** Procura o que mudou no ERP desde a última vez. O aviso do ERP só adianta isto. */
    public static function sweep(Erp $erp, float $until): void
    {
        $last = (int)Store::setting('erp.sales.checked_at');
        if (!self::active() || $last > time() - self::EVERY) {
            return;
        }
        $started = time();
        $waiting = 0;
        foreach (self::chosen() as $place => $channel) {
            $since = self::since($place);
            // Um dia de folga cobre aviso perdido e diferença de relógio. Ver de novo não duplica nada.
            $from = max($since, date('Y-m-d', ($last ?: $started) - 86400));
            for ($page = 1, $more = true; $more; $page++) {
                if (microtime(true) > $until) {
                    return;
                }
                $list = $erp->sales($channel, $from, $page);
                $waiting += self::sort($place, $since, $list->items);
                $more = $list->more;
            }
        }
        Store::set('erp.sales.waiting', (string)$waiting);
        Store::set('erp.sales.checked_at', (string)$started);
    }

    /** Só entram vendas com data a partir do dia em que o canal foi ligado. */
    private static function since(string $place): string
    {
        return (string)Store::setting("erp.sales.{$place}.since") ?: '9999-12-31';
    }

    /** @return int vendas que ainda não foram pagas */
    private static function sort(string $place, string $since, array $sales): int
    {
        $waiting = 0;
        foreach ($sales as $sale) {
            $link = Db::one('SELECT o.id, o.status FROM shop_erp_orders l JOIN shop_orders o ON o.id=l.order_id WHERE l.provider=:p AND l.external_id=:x', ['p' => Sync::provider(), 'x' => $sale->id]);
            if ($link) {
                $changed = ($sale->state === 'cancelled' && $link->status !== 'refunded')
                    || ($sale->state === 'done' && Store::enabled('erp.sales.ship') && in_array($link->status, ['paid', 'processing'], true));
                $changed && Jobs::push('erp.refresh', ['order_id' => (int)$link->id], "erp.refresh:{$link->id}");
            } elseif ($sale->state === 'waiting' && $sale->day >= $since) {
                $waiting++;
            } elseif ($sale->state !== 'cancelled' && $sale->day >= $since && !self::known($place, $sale->number)) {
                Jobs::push('erp.sale', ['external_id' => $sale->id], "erp.sale:{$sale->id}");
            }
        }
        return $waiting;
    }

    private static function known(string $place, string $number): bool
    {
        return $number !== '' && Db::value('SELECT 1 FROM shop_orders WHERE channel=:c AND external_id=:e', ['c' => $place, 'e' => $number]);
    }

    /** Lê a venda no ERP e, se for paga e de um canal escolhido, cria o pedido. Repetir não cria outro. */
    public static function receive(string $externalId): ?int
    {
        if (!self::active()) {
            return null;
        }
        if ($order = Db::value('SELECT order_id FROM shop_erp_orders WHERE provider=:p AND external_id=:x', ['p' => Sync::provider(), 'x' => $externalId])) {
            return (int)$order;
        }
        $erp = Sync::client();
        $sale = $erp->sale($externalId);
        $place = array_search($sale->channel, self::chosen(), true);
        if (!$place || !in_array($sale->state, ['open', 'done'], true) || $sale->day < self::since($place) || !$sale->items) {
            return null;
        }
        $number = $sale->number !== '' ? $sale->number : $externalId;
        // Um pedido da própria loja, lançado lá com o canal trocado, não é venda nova.
        if (self::known($place, $number) || Db::value('SELECT 1 FROM shop_orders WHERE number=:n', ['n' => $number])) {
            return null;
        }
        $id = Db::transaction(static fn(): int => self::create($place, $number, $sale));
        self::warnOversold($erp, $id, $place);
        return $id;
    }

    private static function create(string $place, string $number, object $sale): int
    {
        $subtotal = array_sum(array_map(static fn(array $item): int => $item['unit'] * $item['quantity'], $sale->items));
        // O total do ERP é o que vale. A diferença para menos é desconto do canal; para mais, outras despesas, somadas à entrega.
        $gap = $subtotal + $sale->shipping - $sale->total;
        $id = Db::insert('shop_orders', $sale->customer + [
            'public_token' => bin2hex(random_bytes(20)), 'channel' => $place, 'external_id' => $number, 'stock_elsewhere' => 1, 'status' => 'paid', 'paid_at' => date('Y-m-d H:i:s'),
            'subtotal' => Money::decimal($subtotal), 'discount' => Money::decimal(max(0, $gap)), 'promo_discount' => Money::decimal(max(0, $gap)), 'promo_label' => $gap > 0 ? 'Descontos ' . self::FROM[$place] : null,
            'shipping' => Money::decimal($sale->shipping + max(0, -$gap)), 'total' => Money::decimal($sale->total), 'shipping_label' => Channels::LABELS[$place], 'tracking_code' => $sale->tracking,
        ]);
        Db::update('shop_orders', $id, ['number' => Orders::number($id)]);
        Db::insert('shop_erp_orders', ['provider' => Sync::provider(), 'order_id' => $id, 'status' => 'sent', 'external_id' => $sale->id, 'invoice_id' => $sale->invoice, 'stock_posted' => 1, 'sent_at' => date('Y-m-d H:i:s')]);
        Orders::event($id, 'paid', 'Venda recebida ' . self::FROM[$place] . ' pelo ' . Sync::label() . ". Número lá: {$number}.", null, false);
        $unknown = [];
        foreach ($sale->items as $item) {
            $variant = self::variant($item);
            $variant || $unknown[] = $item['sku'] ?: $item['name'];
            Db::insert('shop_order_items', [
                'order_id' => $id, 'variant_id' => $variant->id ?? null, 'product_id' => $variant->product_id ?? null, 'name' => mb_substr($variant->name ?? $item['name'], 0, 180),
                'sku' => mb_substr($variant->sku ?? $item['sku'], 0, 80), 'options_label' => $variant ? Catalog::optionsLabel($variant->options_json) : null, 'image' => $variant->image ?? null,
                'quantity' => $item['quantity'], 'unit_price' => Money::decimal($item['unit']), 'total' => Money::decimal($item['unit'] * $item['quantity']),
            ]);
            if (!empty($variant->erp_id)) {
                // O saldo novo vem do ERP, sem esperar a conferência de dez em dez minutos.
                Jobs::push('erp.stock', ['external_id' => $variant->erp_id], "erp.stock:{$variant->erp_id}");
            }
        }
        if ($unknown) {
            Orders::event($id, 'attention', 'A loja não tem produto com este SKU: ' . implode(', ', $unknown) . '. Confira o código no anúncio e no ' . Sync::label() . '.', null, false);
        }
        return $id;
    }

    /** Peça da loja pelo par já conhecido no ERP e, sem ele, pelo SKU. */
    private static function variant(array $item): ?object
    {
        $find = static fn(string $where, string $value): ?object => Db::one(
            "SELECT v.id, v.product_id, v.sku, v.options_json, p.name, l.external_id erp_id,
                    (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY (i.option_value IS NOT NULL AND JSON_SEARCH(v.options_json, 'one', i.option_value) IS NOT NULL) DESC, position, id LIMIT 1) image
             FROM shop_variants v JOIN shop_products p ON p.id=v.product_id LEFT JOIN shop_erp_products l ON l.variant_id=v.id AND l.provider=:p WHERE {$where}=:x ORDER BY v.id LIMIT 1",
            ['p' => Sync::provider(), 'x' => $value]
        );
        return ($item['id'] ? $find('l.external_id', $item['id']) : null) ?? ($item['sku'] !== '' ? $find('v.sku', $item['sku']) : null);
    }

    /** A venda já aconteceu lá fora: se o saldo ficou negativo, alguém precisa saber antes de prometer a peça. */
    private static function warnOversold(Erp $erp, int $orderId, string $place): void
    {
        $rows = Db::all('SELECT DISTINCT i.sku, l.external_id FROM shop_order_items i JOIN shop_erp_products l ON l.variant_id=i.variant_id AND l.provider=:p AND l.external_id IS NOT NULL WHERE i.order_id=:o', ['p' => Sync::provider(), 'o' => $orderId]);
        try {
            $balances = $rows ? $erp->balances(array_column($rows, 'external_id')) : [];
        } catch (\RuntimeException) {
            return; // O pedido já entrou. O saldo chega pela conferência comum.
        }
        $short = array_filter($rows, static fn(object $row): bool => ($balances[$row->external_id]->available ?? 0) < 0);
        if ($short) {
            Orders::event($orderId, 'attention', 'Vendido ' . self::AT[$place] . ' sem estoque suficiente: ' . implode(', ', array_column($short, 'sku')) . '. Reponha ou resolva com o cliente pelo canal.', null, false);
        }
    }

    /** O que mudou no ERP depois que a venda entrou: cancelamento, rastreio e, se o lojista quiser, a saída. */
    public static function follow(object $order, object $state): void
    {
        $id = (int)$order->id;
        if ($state->cancelled) {
            if ($order->status !== 'refunded') {
                $left = in_array($order->status, ['shipped', 'delivered'], true);
                Orders::transition($id, 'refunded', null, [], 'Venda cancelada ' . self::AT[$order->channel] . '.');
                Orders::event($id, 'attention', $left ? 'Cancelada depois da saída. Acompanhe a volta da peça pelo canal.' : 'Não envie este pedido: a venda foi cancelada.', null, false);
            }
            return;
        }
        if ($state->tracking && !$order->tracking_code) {
            Db::update('shop_orders', $id, ['tracking_code' => mb_substr($state->tracking, 0, 80)]);
        }
        if ($state->shipped && Store::enabled('erp.sales.ship') && in_array($order->status, ['paid', 'processing'], true)) {
            Orders::transition($id, 'shipped');
        }
    }

    /** Números e pendências para a tela. */
    public static function status(): array
    {
        $counts = [];
        foreach (array_keys(self::PLACES) as $place) {
            $counts[$place] = (int)Db::value('SELECT COUNT(*) FROM shop_orders WHERE channel=:c', ['c' => $place]);
        }
        $last = (int)Store::setting('erp.sales.checked_at');
        return [
            'counts' => $counts, 'waiting' => (int)Store::setting('erp.sales.waiting'), 'last' => $last ? date('Y-m-d H:i:s', $last) : null,
            'attention' => Db::all(
                "SELECT o.id, o.number, e.message FROM shop_order_events e JOIN shop_orders o ON o.id=e.order_id
                 WHERE o.stock_elsewhere=1 AND e.type='attention' AND e.created_at>DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY e.id DESC LIMIT 10"
            ),
        ];
    }
}
