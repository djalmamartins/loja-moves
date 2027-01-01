<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Separação, conferência e saída dos pedidos.
 *
 * O estoque baixa quando o pagamento confirma (ver Orders e Stock). Daqui para a frente só se registra
 * o que foi conferido, quando o pacote saiu e quem fez: nada nesta classe mexe em quantidade de estoque.
 */
final class Dispatch
{
    public const TABS = ['separar' => 'Para separar', 'conferidos' => 'Conferidos', 'sairam' => 'Já saíram'];

    /** Pedidos por vez em documentos e saídas. */
    public const LIMIT = 100;

    private const OPEN = ['paid', 'processing'];

    private const JOIN = 'FROM shop_orders o LEFT JOIN shop_dispatches d ON d.order_id=o.id';

    /** @return array{tab:string,q:string,envio:string,de:string,ate:string} */
    public static function clean(array $input): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? mb_substr(trim($input[$key]), 0, 160) : '';
        $day = static fn(string $value): string => ($date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value)) && $date->format('Y-m-d') === $value ? $value : '';
        $tab = isset(self::TABS[$text('aba')]) ? $text('aba') : 'separar';
        return ['tab' => $tab, 'q' => $text('q'), 'envio' => $text('envio'), 'de' => $tab === 'sairam' ? $day($text('de')) : '', 'ate' => $tab === 'sairam' ? $day($text('ate')) : ''];
    }

    /** @return array{0:string,1:array<string,string>} */
    private static function where(array $filters): array
    {
        $where = [match ($filters['tab']) {
            'conferidos' => "o.status IN ('paid','processing') AND d.checked_at IS NOT NULL",
            'sairam' => 'd.left_at IS NOT NULL',
            default => "o.status IN ('paid','processing') AND d.checked_at IS NULL",
        }];
        $params = [];
        if ($filters['q'] !== '') {
            $where[] = '(o.number LIKE :q OR o.customer_name LIKE :q OR o.tracking_code LIKE :q)';
            $params['q'] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        }
        if ($filters['envio'] !== '') {
            $where[] = 'o.shipping_label=:envio';
            $params['envio'] = $filters['envio'];
        }
        if ($filters['de'] !== '') {
            $where[] = 'd.left_at>=:de';
            $params['de'] = $filters['de'];
        }
        if ($filters['ate'] !== '') {
            $where[] = 'd.left_at<DATE_ADD(:ate, INTERVAL 1 DAY)';
            $params['ate'] = $filters['ate'];
        }
        return [implode(' AND ', $where), $params];
    }

    public static function count(array $filters): int
    {
        [$where, $params] = self::where($filters);
        return (int)Db::value('SELECT COUNT(*) ' . self::JOIN . " WHERE {$where}", $params);
    }

    /** Fila com o pagamento mais antigo primeiro; saídas com a mais nova primeiro. @return list<object> */
    public static function rows(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::where($filters);
        $order = $filters['tab'] === 'sairam' ? 'd.left_at DESC, o.id DESC' : 'COALESCE(o.paid_at, o.created_at), o.id';
        return Db::all(
            "SELECT o.*, d.checked_at, d.left_at, d.left_by, COALESCE(d.volumes,1) volumes, CONCAT(u.first_name,' ',u.last_name) left_name,
                    (SELECT COALESCE(SUM(quantity),0) FROM shop_order_items i WHERE i.order_id=o.id) pieces, (SELECT COALESCE(SUM(checked),0) FROM shop_order_items i WHERE i.order_id=o.id) counted
             " . self::JOIN . " LEFT JOIN users u ON u.id=d.left_by WHERE {$where} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}",
            $params
        );
    }

    /** @return object{volumes:int,checked_at:?string,checked_name:?string,left_at:?string,left_name:?string} */
    public static function of(int $orderId): object
    {
        return Db::one(
            "SELECT d.*, CONCAT(c.first_name,' ',c.last_name) checked_name, CONCAT(l.first_name,' ',l.last_name) left_name
             FROM shop_dispatches d LEFT JOIN users c ON c.id=d.checked_by LEFT JOIN users l ON l.id=d.left_by WHERE d.order_id=:o",
            ['o' => $orderId]
        ) ?? (object)['order_id' => $orderId, 'volumes' => 1, 'checked_at' => null, 'checked_name' => null, 'left_at' => null, 'left_name' => null];
    }

    /** Itens com o código de barras da variação. @return list<object> */
    public static function items(int $orderId): array
    {
        return Db::all('SELECT i.*, v.gtin, v.weight_g FROM shop_order_items i LEFT JOIN shop_variants v ON v.id=i.variant_id WHERE i.order_id=:o ORDER BY i.id', ['o' => $orderId]);
    }

    /**
     * Pedidos escolhidos para um documento, na ordem do pagamento.
     *
     * @param list<string> $refused situações que não servem para o documento
     * @return list<object>
     */
    public static function chosen(mixed $ids, array $refused = ['pending', 'cancelled', 'refunded']): array
    {
        $ids = is_string($ids) ? explode(',', $ids) : (is_array($ids) ? $ids : []);
        $ids = array_values(array_unique(array_filter(array_map(static fn(mixed $id): int => is_scalar($id) ? (int)$id : 0, $ids), static fn(int $id): bool => $id > 0)));
        if (!$ids) {
            throw new ShopException('Marque pelo menos um pedido.');
        }
        if (count($ids) > self::LIMIT) {
            throw new ShopException('Escolha até ' . self::LIMIT . ' pedidos por vez.');
        }
        $orders = Db::all('SELECT o.*, COALESCE(d.volumes,1) volumes, d.checked_at, d.left_at ' . self::JOIN . ' WHERE o.id IN (' . implode(',', $ids) . ') ORDER BY COALESCE(o.paid_at, o.created_at), o.id');
        if (!$orders) {
            throw new ShopException('Pedido não encontrado.');
        }
        if ($wrong = array_filter($orders, static fn(object $order): bool => in_array($order->status, $refused, true))) {
            throw new ShopException('Estes pedidos não estão para envio: ' . implode(', ', array_map(static fn(object $order): string => $order->number . ' (' . mb_strtolower(Orders::LABELS[$order->status]) . ')', $wrong)) . '.');
        }
        return $orders;
    }

    /** Conta uma unidade pelo código lido. @return string nome do item contado */
    public static function scan(int $orderId, string $code, int $userId): string
    {
        $code = trim($code);
        if ($code === '') {
            throw new ShopException('Leia ou digite um código.');
        }
        return self::working($orderId, static function (array $items) use ($code): string {
            $match = array_values(array_filter($items, static fn(object $item): bool => ItemCode::matches($code, (string)$item->sku, (string)$item->gtin, (int)$item->variant_id)));
            if (!$match) {
                $other = ItemCode::find($code);
                throw new ShopException($other ? "{$other->name}" . ($other->options !== '' ? " ({$other->options})" : '') . ' não é deste pedido.' : 'Código não encontrado neste pedido.');
            }
            foreach ($match as $item) {
                if ((int)$item->checked < (int)$item->quantity) {
                    Db::run('UPDATE shop_order_items SET checked=checked+1 WHERE id=:id', ['id' => $item->id]);
                    return self::name($item);
                }
            }
            throw new ShopException(self::name($match[0]) . ' já está completo. Confira se não há uma peça a mais na caixa.');
        }, $userId);
    }

    /** Contagem à mão. */
    public static function set(int $orderId, int $itemId, int $quantity, int $userId): void
    {
        self::working($orderId, static function (array $items) use ($itemId, $quantity): string {
            foreach ($items as $item) {
                if ((int)$item->id === $itemId) {
                    Db::run('UPDATE shop_order_items SET checked=:q WHERE id=:id', ['q' => max(0, min((int)$item->quantity, $quantity)), 'id' => $itemId]);
                    return '';
                }
            }
            throw new ShopException('Este item não é deste pedido.');
        }, $userId);
    }

    /** Marca tudo como conferido, ou zera a contagem. */
    public static function all(int $orderId, bool $checked, int $userId): void
    {
        self::working($orderId, static function () use ($orderId, $checked): string {
            Db::run('UPDATE shop_order_items SET checked=' . ($checked ? 'quantity' : '0') . ' WHERE order_id=:o', ['o' => $orderId]);
            return '';
        }, $userId);
    }

    /** Uma pessoa por vez no mesmo pedido. A conferência fecha sozinha quando a última peça é contada. */
    private static function working(int $orderId, callable $work, int $userId): string
    {
        return Db::transaction(static function () use ($orderId, $work, $userId): string {
            $order = Db::one('SELECT id, status FROM shop_orders WHERE id=:id FOR UPDATE', ['id' => $orderId]);
            if (!$order || !in_array($order->status, self::OPEN, true)) {
                throw new ShopException('Só dá para conferir pedido pago que ainda não saiu.');
            }
            $result = $work(self::items($orderId));
            if ($order->status === 'paid') {
                Orders::transition($orderId, 'processing', $userId);
            }
            $complete = !Db::value('SELECT 1 FROM shop_order_items WHERE order_id=:o AND checked<quantity LIMIT 1', ['o' => $orderId]);
            $before = self::of($orderId)->checked_at;
            if ($complete && !$before) {
                Db::run('INSERT INTO shop_dispatches (order_id, checked_at, checked_by) VALUES (:o, :t, :u) ON DUPLICATE KEY UPDATE checked_at=VALUES(checked_at), checked_by=VALUES(checked_by)', ['o' => $orderId, 't' => date('Y-m-d H:i:s'), 'u' => $userId]);
                Orders::event($orderId, 'checked', 'Itens conferidos.', $userId, false);
            } elseif (!$complete && $before) {
                Db::run('UPDATE shop_dispatches SET checked_at=NULL, checked_by=NULL WHERE order_id=:o', ['o' => $orderId]);
                Orders::event($orderId, 'checked', 'Conferência reaberta.', $userId, false);
            }
            return $result;
        });
    }

    public static function volumes(int $orderId, int $volumes): void
    {
        if ($volumes < 1 || $volumes > 50) {
            throw new ShopException('Informe de 1 a 50 volumes.');
        }
        Db::run('INSERT INTO shop_dispatches (order_id, volumes) VALUES (:o, :v) ON DUPLICATE KEY UPDATE volumes=VALUES(volumes)', ['o' => $orderId, 'v' => $volumes]);
    }

    /** Registra que o pacote saiu: o pedido passa para enviado e o cliente é avisado. */
    public static function leave(int $orderId, int $userId, array $tracking = []): void
    {
        $order = Orders::find($orderId);
        if (!$order || !in_array($order->status, self::OPEN, true)) {
            throw new ShopException(($order->number ?? 'O pedido') . ' não está pago e aguardando saída.');
        }
        if (!$tracking && ($shipment = Shipments::current($order)) && $shipment->tracking_code) {
            $tracking = ['tracking_code' => $shipment->tracking_code, 'tracking_url' => $shipment->tracking_url];
        }
        Orders::transition($orderId, 'shipped', $userId, $tracking);
    }

    /** Chamado na mudança de situação, seja quem for que a fez. Só a primeira saída vale. */
    public static function left(int $orderId, ?int $userId): void
    {
        Db::run(
            'INSERT INTO shop_dispatches (order_id, left_at, left_by) VALUES (:o, :t, :u)
             ON DUPLICATE KEY UPDATE left_by=IF(left_at IS NULL, VALUES(left_by), left_by), left_at=COALESCE(left_at, VALUES(left_at))',
            ['o' => $orderId, 't' => date('Y-m-d H:i:s'), 'u' => $userId]
        );
    }

    private static function name(object $item): string
    {
        return $item->name . ($item->options_label ? " ({$item->options_label})" : '');
    }
}
