<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Shop\Payment\AsaasGateway;
use Source\Services\Shop\Payment\DemoGateway;
use Source\Services\Shop\Payment\Gateway;
use Source\Services\Shop\Payment\MercadoPagoGateway;
use Source\Services\Shop\Payment\PaymentResult;
use Source\Services\Shop\Payment\PixKeyGateway;
use Source\Support\AppLogger;

/** Liga pedidos aos provedores de pagamento ativos na loja. */
final class Payments
{
    /** @return array<string,Gateway> */
    public static function gateways(): array
    {
        $gateways = [];
        if (Store::enabled('payment.mercadopago.enabled')) {
            $gateways['mercadopago'] = new MercadoPagoGateway();
        }
        if (Store::enabled('payment.asaas.enabled')) {
            $gateways['asaas'] = new AsaasGateway();
        }
        if (Store::enabled('payment.pix.enabled') && Store::setting('payment.pix.key')) {
            $gateways['pix'] = new PixKeyGateway();
        }
        if (Store::enabled('payment.demo.enabled') && CONF_APP_ENV !== 'production') {
            $gateways['demo'] = new DemoGateway();
        }
        return $gateways;
    }

    /**
     * @param ?int $products valor em produtos, para deixar só as formas aceitas nesse valor
     * @return array<string,array{label:string,hint:string}> chave "provedor:método"
     */
    public static function options(?int $products = null): array
    {
        $options = [];
        foreach (self::gateways() as $provider => $gateway) {
            foreach ($gateway->methods() as $method => $info) {
                // Pix com confirmação automática dispensa oferecer também o Pix manual.
                if ($provider === 'pix' && (isset($options['mercadopago:pix']) || isset($options['asaas:pix']))) {
                    continue;
                }
                $options["{$provider}:{$method}"] = $info;
            }
        }
        return $products === null ? $options : array_filter($options, static fn(string $key): bool => PurchaseRules::accepts($key, $products), ARRAY_FILTER_USE_KEY);
    }

    /** Abre uma cobrança. Reaproveita a que já existe para o mesmo pedido e método. */
    public static function start(object $order, string $option): object
    {
        if ($order->status !== 'pending') {
            throw new ShopException('Este pedido não está aguardando pagamento.');
        }
        if (!isset(self::options(PurchaseRules::products($order))[$option])) {
            throw new ShopException('Escolha uma forma de pagamento.');
        }
        [$provider, $method] = explode(':', $option, 2);
        $payment = Db::transaction(static function () use ($order, $provider, $method, $option): object {
            Db::one('SELECT id FROM shop_orders WHERE id=:id FOR UPDATE', ['id' => $order->id]);
            $open = Db::one(
                "SELECT * FROM shop_payments WHERE order_id=:o AND provider=:p AND method=:m AND status='pending' ORDER BY id DESC LIMIT 1",
                ['o' => $order->id, 'p' => $provider, 'm' => $method]
            );
            // A página de cartão do Asaas vale um dia. Depois disso, o cliente que volta precisa de outra.
            if ($open && $option === 'asaas:card' && strtotime($open->created_at) < time() - 23 * 3600) {
                Db::update('shop_payments', (int)$open->id, ['status' => 'expired']);
                $open = null;
            }
            if ($open) {
                return $open;
            }
            $id = Db::insert('shop_payments', [
                'order_id' => $order->id, 'provider' => $provider, 'method' => $method, 'idempotency_key' => self::uuid(), 'amount' => Money::decimal(Orders::due($order, $option)), 'expires_at' => $order->expires_at,
            ]);
            return Db::one('SELECT * FROM shop_payments WHERE id=:id', ['id' => $id]);
        });
        if ($payment->external_id || $payment->pix_code) {
            return $payment;
        }
        // O provedor cobra o valor desta cobrança, que no Pix pode ser menor que o total do pedido.
        $charged = clone $order;
        $charged->total = $payment->amount;
        try {
            $result = self::gateways()[$provider]->create($charged, Orders::items((int)$order->id), $method, $payment->idempotency_key);
        } catch (ShopException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'payment_create_failed', 'order' => $order->number, 'provider' => $provider]);
            throw new ShopException('O provedor de pagamento não respondeu. Seu pedido está guardado: tente de novo ou escolha outra forma.');
        }
        Db::update('shop_payments', (int)$payment->id, [
            'external_id' => $result->externalId, 'pix_code' => $result->pixCode, 'redirect_url' => $result->redirectUrl, 'detail' => $result->detail,
        ]);
        self::apply((int)$payment->id, $result);
        return Db::one('SELECT * FROM shop_payments WHERE id=:id', ['id' => $payment->id]);
    }

    /** Aplica no pedido a situação informada pelo provedor. Seguro para repetir. */
    public static function apply(int $paymentId, PaymentResult $result, ?int $userId = null): void
    {
        $payment = Db::one('SELECT * FROM shop_payments WHERE id=:id', ['id' => $paymentId]);
        if (!$payment || $payment->status === $result->status || $payment->status === 'refunded' || ($payment->status === 'approved' && $result->status !== 'refunded')) {
            return;
        }
        // Cobrança e pedido mudam juntos: uma queda no meio não deixa pagamento aprovado com pedido pendente.
        Db::transaction(static function () use ($payment, $paymentId, $result, $userId): void {
            $orderId = (int)$payment->order_id;
            // Duas cobranças do mesmo pedido aprovadas juntas: a segunda espera e é avisada como pagamento repetido.
            $order = Db::one('SELECT * FROM shop_orders WHERE id=:id FOR UPDATE', ['id' => $orderId]);
            if ($result->status === 'approved' && $result->amount !== null && $result->amount < Money::cents($payment->amount)) {
                self::flag($order, 'O valor pago (' . Money::format($result->amount) . ') é menor que o cobrado. Confira antes de enviar.');
                return;
            }
            // Só um processo consegue virar o status; os demais param aqui.
            $won = Db::run(
                "UPDATE shop_payments SET status=:new, detail=COALESCE(:detail, detail), approved_at=IF(:new='approved', NOW(), approved_at) WHERE id=:id AND status=:old",
                ['new' => $result->status, 'detail' => $result->detail, 'id' => $paymentId, 'old' => $payment->status]
            )->rowCount();
            if (!$won) {
                return;
            }
            if ($result->status === 'approved') {
                if (!in_array($order->status, ['pending', 'cancelled'], true)) {
                    self::flag($order, 'Um segundo pagamento foi aprovado para este pedido. Reembolse a diferença ao cliente.');
                    return;
                }
                Orders::settlePix($order, Money::cents($payment->amount));
                try {
                    Orders::transition($orderId, 'paid', $userId, [], 'Pagamento confirmado.');
                } catch (ShopException $exception) {
                    self::flag($order, $exception->getMessage() . ' Reembolse o cliente.');
                }
            } elseif ($result->status === 'refunded' && in_array($order->status, ['paid', 'processing', 'shipped', 'delivered'], true)) {
                Orders::transition($orderId, 'refunded', $userId, [], 'Pagamento devolvido.');
            } elseif ($result->status === 'rejected') {
                Orders::event($orderId, 'payment_rejected', 'O pagamento não foi aprovado. Tente outra forma.');
            }
        });
    }

    public static function refreshExternal(string $provider, string $externalId): void
    {
        $gateway = self::gateways()[$provider] ?? null;
        $result = $gateway?->fetch($externalId);
        if (!$result) {
            return;
        }
        // Uma parcela no cartão do Asaas leva à compra inteira, que tem outro código.
        $payment = Db::one('SELECT id FROM shop_payments WHERE provider=:p AND external_id IN (:e, :r) LIMIT 1', ['p' => $provider, 'e' => $externalId, 'r' => $result->externalId ?? $externalId]);
        if ($payment) {
            self::apply((int)$payment->id, $result);
            return;
        }
        // O aviso pode chegar antes de a loja gravar o id externo: a nova tentativa da fila resolve.
        if ($result->reference && Db::value('SELECT 1 FROM shop_orders WHERE number=:n', ['n' => $result->reference])) {
            throw new \RuntimeException("Cobrança {$externalId} ainda não registrada para o pedido {$result->reference}.");
        }
    }

    /** Consulta as cobranças abertas do pedido. False quando algum provedor não respondeu. */
    public static function refreshOrder(int $orderId): bool
    {
        $gateways = self::gateways();
        foreach (Db::all("SELECT * FROM shop_payments WHERE order_id=:o AND status='pending' AND external_id IS NOT NULL", ['o' => $orderId]) as $payment) {
            try {
                if ($result = ($gateways[$payment->provider] ?? null)?->fetch($payment->external_id)) {
                    self::apply((int)$payment->id, $result);
                }
            } catch (\Throwable $exception) {
                AppLogger::exception($exception, 'shop', ['event_type' => 'payment_refresh_failed', 'payment_id' => (int)$payment->id]);
                return false;
            }
        }
        return true;
    }

    /**
     * Cuida das cobranças do Asaas que o aviso não resolve. Chamado de minuto em minuto pelo processo de segundo plano.
     * O boleto é pago longe da loja, e uma cobrança esquecida poderia ser paga depois do cancelamento ou em dobro.
     */
    public static function tidy(): void
    {
        $gateway = self::gateways()['asaas'] ?? null;
        if (!$gateway instanceof AsaasGateway) {
            return;
        }
        $open = "SELECT p.id, p.order_id, p.external_id FROM shop_payments p JOIN shop_orders o ON o.id=p.order_id WHERE p.provider='asaas' AND p.status='pending' AND p.external_id IS NOT NULL";
        foreach (Db::all("{$open} AND o.status='pending' AND p.updated_at<DATE_SUB(NOW(), INTERVAL 30 MINUTE) ORDER BY p.updated_at LIMIT 10") as $row) {
            // Marcado antes: uma cobrança com erro espera a próxima rodada em vez de travar as outras.
            Db::run('UPDATE shop_payments SET updated_at=NOW() WHERE id=:id', ['id' => $row->id]);
            self::refreshOrder((int)$row->order_id);
        }
        foreach (Db::all("{$open} AND o.status<>'pending' AND p.updated_at<DATE_SUB(NOW(), INTERVAL 5 MINUTE) ORDER BY p.updated_at LIMIT 10") as $row) {
            Db::run('UPDATE shop_payments SET updated_at=NOW() WHERE id=:id', ['id' => $row->id]);
            try {
                $result = $gateway->fetch($row->external_id);
                if ($result->status === 'pending') {
                    $gateway->discard($row->external_id);
                    $result = new PaymentResult('cancelled', $row->external_id);
                }
                self::apply((int)$row->id, $result);
            } catch (\Throwable $exception) {
                AppLogger::exception($exception, 'shop', ['event_type' => 'payment_discard_failed', 'payment_id' => (int)$row->id]);
            }
        }
    }

    /** Confirmação feita por uma pessoa no painel, para Pix na chave ou dinheiro na retirada. */
    public static function confirmManually(int $orderId, int $userId): void
    {
        $order = Orders::find($orderId);
        $payment = Db::one("SELECT * FROM shop_payments WHERE order_id=:o AND provider IN ('pix','manual') AND status='pending' ORDER BY id DESC LIMIT 1", ['o' => $orderId]);
        if (!$payment) {
            $id = Db::insert('shop_payments', ['order_id' => $orderId, 'provider' => 'manual', 'method' => 'manual', 'idempotency_key' => self::uuid(), 'amount' => $order->total]);
            $payment = (object)['id' => $id, 'amount' => $order->total];
        }
        self::apply((int)$payment->id, new PaymentResult('approved', null, Money::cents($payment->amount), detail: 'Confirmado no painel'), $userId);
    }

    /** Venda que o lojista já recebeu por fora. O Pix leva o mesmo desconto que teria na loja. */
    public static function receive(object $order, string $method, string $detail, int $userId): void
    {
        $amount = Orders::due($order, "manual:{$method}");
        $id = Db::insert('shop_payments', ['order_id' => $order->id, 'provider' => 'manual', 'method' => $method, 'idempotency_key' => self::uuid(), 'amount' => Money::decimal($amount)]);
        self::apply($id, new PaymentResult('approved', null, $amount, detail: mb_substr($detail, 0, 255)), $userId);
    }

    /** @return bool true quando o provedor devolveu o dinheiro; false quando o lojista precisa devolver por fora */
    public static function refund(int $orderId, int $userId): bool
    {
        if (Orders::find($orderId)?->stock_elsewhere) {
            throw new ShopException('Cancele esta venda no canal em que ela foi feita. O cancelamento chega aqui sozinho.');
        }
        if ($why = Returns::refundBlock($orderId)) {
            throw new ShopException($why);
        }
        $order = Orders::find($orderId);
        if ($order && $order->voucher) {
            if ($why = Vouchers::refundBlock($order)) {
                throw new ShopException($why);
            }
            Vouchers::hold($orderId);
        }
        $payment = Db::one("SELECT * FROM shop_payments WHERE order_id=:o AND status='approved' ORDER BY id DESC LIMIT 1", ['o' => $orderId]);
        $automatic = false;
        if ($payment && isset(self::gateways()[$payment->provider])) {
            try {
                $automatic = self::gateways()[$payment->provider]->refund($payment, self::uuid($payment->idempotency_key . '|refund'));
            } catch (\Throwable $exception) {
                AppLogger::exception($exception, 'shop', ['event_type' => 'refund_failed', 'payment_id' => (int)$payment->id]);
                Vouchers::release($orderId);
                throw new ShopException('O provedor não aceitou o reembolso. Nada foi alterado: ' . $exception->getMessage());
            }
        }
        if ($payment) {
            self::apply((int)$payment->id, new PaymentResult('refunded', $payment->external_id, Money::cents($payment->amount)), $userId);
        } else {
            Orders::transition($orderId, 'refunded', $userId);
        }
        return $automatic;
    }

    private static function flag(object $order, string $message): void
    {
        Orders::event((int)$order->id, 'attention', $message, null, false);
        AppLogger::log('warning', "Pedido {$order->number}: {$message}", ['event_type' => 'payment_attention', 'order' => $order->number], 'shop');
    }

    private static function uuid(?string $seed = null): string
    {
        $bytes = $seed === null ? random_bytes(16) : substr(hash('sha256', $seed, true), 0, 16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
