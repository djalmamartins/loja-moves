<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Shop\Shipping\CarrierException;
use Source\Services\Shop\Shipping\LabelCarrier;
use Source\Services\Shop\Shipping\MelhorEnvio;
use Source\Support\AppLogger;

/**
 * Etiquetas de envio: preparar, comprar, imprimir, cancelar e acompanhar.
 *
 * A compra gasta saldo de verdade, então só acontece por ação confirmada no painel, com o preço que a pessoa viu.
 * Quando a resposta não chega, a etiqueta fica em "buying" até a transportadora dizer o que houve: nunca se compra de novo no escuro.
 */
final class Shipments
{
    public const LABELS = [
        'cart' => 'Aguardando compra', 'buying' => 'Confirmando a compra', 'paid' => 'Comprada', 'generated' => 'Pronta para imprimir',
        'posted' => 'Postada', 'delivered' => 'Entregue', 'undelivered' => 'Entrega não concluída', 'cancelled' => 'Cancelada',
    ];

    /** Ordem de avanço. Uma consulta atrasada nunca volta a etiqueta para trás. */
    private const RANK = ['cart' => 0, 'buying' => 1, 'paid' => 2, 'generated' => 3, 'posted' => 4, 'undelivered' => 5, 'delivered' => 6, 'cancelled' => 7];

    public static function supports(object $order): bool
    {
        return self::carrier((string)$order->shipping_provider) !== null;
    }

    /** Etiqueta em uso. As do ambiente de testes não contam quando a loja está no real, e vice-versa. */
    public static function current(object $order): ?object
    {
        $carrier = self::carrier((string)$order->shipping_provider);
        return $carrier ? Db::one(
            "SELECT * FROM shop_shipments WHERE order_id=:o AND provider=:p AND sandbox=:s AND status<>'cancelled' ORDER BY id DESC LIMIT 1",
            ['o' => $order->id, 'p' => $order->shipping_provider, 's' => $carrier->sandbox() ? 1 : 0]
        ) : null;
    }

    /** Põe o envio no carrinho da transportadora e guarda o preço. Não gasta nada. */
    public static function prepare(int $orderId, ?string $invoiceKey, int $userId): void
    {
        $invoiceKey = preg_replace('/\D/', '', (string)$invoiceKey) ?: null;
        if ($invoiceKey !== null && !self::validInvoiceKey($invoiceKey)) {
            throw new ShopException('A chave da nota fiscal tem 44 números. Confira se copiou inteira.');
        }
        self::locked($orderId, static function (object $order, LabelCarrier $carrier, ?object $shipment) use ($invoiceKey, $userId): void {
            if ($shipment) {
                throw new ShopException('Este pedido já tem uma etiqueta.');
            }
            self::requireOpen($order);
            $made = $carrier->prepare($order, Orders::items((int)$order->id), $invoiceKey);
            Db::insert('shop_shipments', [
                'order_id' => $order->id, 'provider' => $order->shipping_provider, 'sandbox' => $carrier->sandbox() ? 1 : 0, 'external_id' => $made->id, 'protocol' => $made->protocol ?: null,
                'service' => $order->shipping_service, 'label' => $order->shipping_label, 'price' => Money::decimal($made->price), 'invoice_key' => $invoiceKey,
            ]);
            self::event($order, "Etiqueta {$order->shipping_label} preparada por " . Money::format($made->price) . ', ainda sem compra.', $userId);
        });
    }

    /** @param int $confirmed preço em centavos que a pessoa viu ao confirmar */
    public static function buy(int $orderId, int $confirmed, int $userId): void
    {
        self::locked($orderId, static function (object $order, LabelCarrier $carrier, ?object $shipment) use ($confirmed, $userId): void {
            if (!$shipment || $shipment->status !== 'cart') {
                throw new ShopException('Não há etiqueta aguardando compra neste pedido.');
            }
            self::requireOpen($order);
            $id = (int)$shipment->id;
            $price = $carrier->price($shipment->external_id);
            if ($price !== $confirmed) {
                Db::update('shop_shipments', $id, ['price' => Money::decimal($price)]);
                throw new ShopException('O preço da etiqueta agora é ' . Money::format($price) . '. Nada foi comprado. Atualize a página e confirme de novo.');
            }
            // Gravado antes da chamada: se o servidor cair no meio, a compra não se repete.
            Db::update('shop_shipments', $id, ['status' => 'buying', 'bought_at' => date('Y-m-d H:i:s'), 'checked_at' => null]);
            try {
                $carrier->buy($shipment->external_id);
            } catch (CarrierException $exception) {
                if (!$exception->uncertain) {
                    Db::update('shop_shipments', $id, ['status' => 'cart', 'bought_at' => null]);
                    throw $exception;
                }
                self::event($order, 'A compra da etiqueta ficou sem confirmação. A loja vai consultar a transportadora.', $userId);
                AppLogger::exception($exception, 'shop', ['event_type' => 'label_purchase_uncertain', 'order' => $order->number]);
                throw new ShopException('A compra ficou sem confirmação. A loja vai consultar a transportadora em alguns minutos. Não compre outra etiqueta.');
            }
            Db::update('shop_shipments', $id, ['status' => 'paid']);
            self::event($order, "Etiqueta {$shipment->label} comprada por " . Money::format($price) . '.', $userId);
            self::finish($carrier, $id, $shipment->external_id);
        });
    }

    public static function printUrl(int $orderId): string
    {
        return self::locked($orderId, static fn(object $order, LabelCarrier $carrier, ?object $shipment): string => $carrier->printUrl(self::ready($carrier, $shipment)));
    }

    /**
     * Um link só para as etiquetas de vários pedidos. Recusa a lista inteira se algum não tiver etiqueta comprada.
     *
     * @param list<object> $orders
     */
    public static function printMany(array $orders): string
    {
        $missing = $groups = [];
        foreach ($orders as $order) {
            if (in_array(self::current($order)?->status, ['paid', 'generated', 'posted'], true)) {
                $groups[(string)$order->shipping_provider][] = (int)$order->id;
            } else {
                $missing[] = $order->number;
            }
        }
        if ($missing) {
            throw new ShopException('Sem etiqueta comprada: ' . implode(', ', $missing) . '. Desmarque ou compre a etiqueta no pedido.');
        }
        if (count($groups) !== 1) {
            throw new ShopException($groups ? 'Imprima uma transportadora integrada por vez.' : 'Marque pelo menos um pedido.');
        }
        $ids = [];
        foreach (reset($groups) as $orderId) {
            $ids[] = self::locked($orderId, static fn(object $order, LabelCarrier $carrier, ?object $shipment): string => self::ready($carrier, $shipment));
        }
        try {
            return self::carrier((string)array_key_first($groups))->printUrl(...$ids);
        } catch (CarrierException $exception) {
            throw new ShopException($exception->getMessage());
        }
    }

    /** Termina de gerar a etiqueta comprada e devolve o código dela na transportadora. */
    private static function ready(LabelCarrier $carrier, ?object $shipment): string
    {
        if (!$shipment || !in_array($shipment->status, ['paid', 'generated', 'posted'], true)) {
            throw new ShopException('Este pedido não tem etiqueta comprada.');
        }
        if ($shipment->status === 'paid') {
            $carrier->generate($shipment->external_id);
            Db::update('shop_shipments', (int)$shipment->id, ['status' => 'generated']);
        }
        return $shipment->external_id;
    }

    public static function cancel(int $orderId, int $userId): void
    {
        self::locked($orderId, static function (object $order, LabelCarrier $carrier, ?object $shipment) use ($userId): void {
            if (!$shipment || !in_array($shipment->status, ['cart', 'paid', 'generated'], true)) {
                throw new ShopException('Esta etiqueta não pode ser cancelada agora.');
            }
            $bought = $shipment->status !== 'cart';
            $bought ? $carrier->cancel($shipment->external_id) : $carrier->discard($shipment->external_id);
            Db::update('shop_shipments', (int)$shipment->id, ['status' => 'cancelled']);
            self::event($order, $bought ? 'Etiqueta cancelada. A transportadora devolve o valor ao saldo depois de conferir que o pacote não foi postado.' : 'Etiqueta descartada antes da compra.', $userId);
        });
    }

    /** Consulta a transportadora e leva a situação para a etiqueta e o pedido. */
    public static function refresh(int $orderId): void
    {
        self::locked($orderId, static function (object $order, LabelCarrier $carrier, ?object $shipment): void {
            if (!$shipment) {
                throw new ShopException('Este pedido não tem etiqueta.');
            }
            self::sync($order, $carrier, $shipment);
        });
    }

    /** Acompanha as etiquetas compradas. Chamado pelo processo de segundo plano. */
    public static function poll(int $limit = 20): int
    {
        $rows = Db::all("SELECT id, order_id, provider, sandbox FROM shop_shipments WHERE status IN ('buying','paid','generated','posted','undelivered')
            AND created_at>DATE_SUB(NOW(), INTERVAL 90 DAY)
            AND (checked_at IS NULL OR checked_at<DATE_SUB(NOW(), INTERVAL IF(status='buying',3,30) MINUTE)) ORDER BY checked_at LIMIT " . $limit);
        $count = 0;
        foreach ($rows as $row) {
            // Marcado antes: uma etiqueta com erro espera a próxima rodada em vez de travar as outras.
            Db::run('UPDATE shop_shipments SET checked_at=NOW() WHERE id=:id', ['id' => $row->id]);
            if (self::carrier($row->provider)?->sandbox() !== (bool)$row->sandbox) {
                continue;
            }
            try {
                self::refresh((int)$row->order_id);
                $count++;
            } catch (\Throwable $exception) {
                AppLogger::exception($exception, 'shop', ['event_type' => 'label_poll_failed', 'shipment' => (int)$row->id]);
            }
        }
        return $count;
    }

    private static function sync(object $order, LabelCarrier $carrier, object $shipment): void
    {
        $state = $carrier->state($shipment->external_id);
        $id = (int)$shipment->id;
        $status = $shipment->status;
        if ($status === 'buying' && $state->status === 'cart') {
            // O pagamento pode levar alguns instantes para aparecer do outro lado.
            if (strtotime((string)$shipment->bought_at) > time() - 120) {
                return;
            }
            Db::update('shop_shipments', $id, ['status' => 'cart', 'bought_at' => null, 'checked_at' => date('Y-m-d H:i:s')]);
            self::event($order, 'A compra da etiqueta não aconteceu e nada foi gasto. Você pode tentar de novo.');
            return;
        }
        $changed = $state->status !== null && self::RANK[$state->status] > self::RANK[$status];
        if ($changed) {
            $status = $state->status;
        }
        Db::update('shop_shipments', $id, [
            'status' => $status, 'checked_at' => date('Y-m-d H:i:s'),
            'tracking_code' => $state->tracking ?: $shipment->tracking_code, 'tracking_url' => $state->url ?: $shipment->tracking_url,
        ]);
        if ($changed && $shipment->status === 'buying' && $status !== 'cancelled') {
            self::event($order, 'Compra da etiqueta confirmada pela transportadora.');
        }
        if ($changed && $status === 'cancelled') {
            self::event($order, $shipment->status === 'cart' ? 'A transportadora removeu a etiqueta.' : 'A etiqueta foi cancelada ou venceu na transportadora.', null, 'attention');
            return;
        }
        if ($changed && $status === 'undelivered') {
            self::event($order, 'A transportadora não conseguiu entregar. Fale com o cliente.', null, 'attention');
        }
        self::follow($order, $status, $state->tracking, $state->url);
    }

    /** Postagem e entrega avançam o pedido, e o cliente recebe o aviso com o rastreio. */
    private static function follow(object $order, string $status, string $tracking, string $url): void
    {
        $extra = $tracking !== '' ? ['tracking_code' => $tracking, 'tracking_url' => $url] : [];
        if (in_array($status, ['posted', 'undelivered', 'delivered'], true)) {
            if (in_array($order->status, ['paid', 'processing'], true)) {
                Orders::transition((int)$order->id, 'shipped', null, $extra);
            } elseif ($extra && $order->status === 'shipped' && !$order->tracking_code) {
                Db::update('shop_orders', (int)$order->id, $extra);
            }
        }
        if ($status === 'delivered' && in_array($order->status, ['paid', 'processing', 'shipped'], true)) {
            Orders::transition((int)$order->id, 'delivered');
        }
    }

    /** A etiqueta já está paga: se gerar ou consultar falhar, imprimir ou atualizar tenta de novo. */
    private static function finish(LabelCarrier $carrier, int $id, string $externalId): void
    {
        try {
            $carrier->generate($externalId);
            Db::update('shop_shipments', $id, ['status' => 'generated']);
            $state = $carrier->state($externalId);
            if ($state->tracking !== '') {
                Db::update('shop_shipments', $id, ['tracking_code' => $state->tracking, 'tracking_url' => $state->url]);
            }
        } catch (CarrierException $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'label_generate_failed', 'shipment' => $id]);
        }
    }

    /** Uma ação por pedido de cada vez, mesmo com clique duplo ou duas pessoas no painel. */
    private static function locked(int $orderId, callable $work): mixed
    {
        $name = 'loja_etiqueta_' . md5(CONF_DB_NAME) . "_{$orderId}";
        if ((int)Db::value('SELECT GET_LOCK(:n, 0)', ['n' => $name]) !== 1) {
            throw new ShopException('A etiqueta deste pedido já está sendo processada. Aguarde e atualize a página.');
        }
        try {
            $order = Orders::find($orderId);
            $carrier = $order ? self::carrier((string)$order->shipping_provider) : null;
            if (!$carrier) {
                throw new ShopException('A entrega deste pedido não tem etiqueta pela loja.');
            }
            return $work($order, $carrier, self::current($order));
        } catch (CarrierException $exception) {
            throw new ShopException($exception->getMessage());
        } finally {
            Db::value('SELECT RELEASE_LOCK(:n)', ['n' => $name]);
        }
    }

    private static function carrier(string $provider): ?LabelCarrier
    {
        return match ($provider) {
            'melhorenvio' => new MelhorEnvio(),
            default => null,
        };
    }

    private static function requireOpen(object $order): void
    {
        if (!in_array($order->status, ['paid', 'processing'], true)) {
            throw new ShopException('A etiqueta só pode ser feita com o pedido pago e ainda não enviado.');
        }
    }

    private static function validInvoiceKey(string $key): bool
    {
        if (strlen($key) !== 44) {
            return false;
        }
        $sum = 0;
        for ($i = 42, $weight = 2; $i >= 0; $i--, $weight = $weight === 9 ? 2 : $weight + 1) {
            $sum += (int)$key[$i] * $weight;
        }
        $digit = 11 - $sum % 11;
        return (int)$key[43] === ($digit > 9 ? 0 : $digit);
    }

    private static function event(object $order, string $message, ?int $userId = null, string $type = 'label'): void
    {
        Orders::event((int)$order->id, $type, $message, $userId, false);
    }
}
