<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Core\View;
use Source\Support\AppLogger;
use Source\Support\Email;

final class OrderMailer
{
    private const SUBJECTS = [
        'created' => 'Recebemos o pedido %s', 'paid' => 'Pagamento confirmado: pedido %s', 'shipped' => 'Seu pedido %s foi enviado',
        'cancelled' => 'Pedido %s cancelado', 'refunded' => 'Reembolso do pedido %s',
    ];

    /** Um e-mail que não entra na fila nunca pode derrubar a venda. */
    public static function send(object $order, string $moment): void
    {
        if (!isset(self::SUBJECTS[$moment]) || !$order->customer_email || $order->channel !== 'site') {
            return;
        }
        try {
            $html = (new View(moves_container_path('mail', 'default')))->render('order', [
                'order' => $order, 'items' => Orders::items((int)$order->id), 'moment' => $moment, 'link' => url("/pedido/{$order->public_token}"),
            ]);
            (new Email())->bootstrap(sprintf(self::SUBJECTS[$moment], $order->number), $html, $order->customer_email, $order->customer_name)->queue();
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'order_mail_failed', 'order' => $order->number]);
        }
    }
}
