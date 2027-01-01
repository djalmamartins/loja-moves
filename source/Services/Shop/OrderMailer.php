<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Core\View;
use Source\Support\AppLogger;
use Source\Support\Email;

final class OrderMailer
{
    private const MOMENTS = ['created', 'paid', 'shipped', 'cancelled', 'refunded'];

    /** Um e-mail que não entra na fila nunca pode derrubar a venda. */
    public static function send(object $order, string $moment): void
    {
        if (!in_array($moment, self::MOMENTS, true) || !$order->customer_email || !in_array($order->channel, Channels::OWN, true)) {
            return;
        }
        if ($order->voucher && $moment === 'paid') {
            Vouchers::announce($order); // quem comprou recebe a confirmação, e quem ganhou, o presente
            return;
        }
        try {
            [$subject, $html] = self::render($order, Orders::items((int)$order->id), $moment);
            (new Email())->bootstrap($subject, $html, $order->customer_email, $order->customer_name)->queue();
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'order_mail_failed', 'order' => $order->number]);
        }
    }

    /** @return array{0:string,1:string} assunto e HTML */
    public static function render(object $order, array $items, string $moment): array
    {
        $texts = MailTexts::get(match (true) {
            (bool)($order->voucher ?? false) && in_array($moment, ['created', 'cancelled'], true) => "voucher_{$moment}",
            $moment === 'shipped' && $order->shipping_provider === 'retirada' => 'pickup',
            default => $moment,
        }, [
            'nome' => explode(' ', $order->customer_name)[0], 'pedido' => (string)$order->number, 'prazo' => date_fmt((string)$order->expires_at, 'd/m \à\s H:i'),
        ]);
        return [$texts['subject'], (new View(moves_container_path('mail', 'default')))->render('order', $texts + [
            'order' => $order, 'items' => $items, 'moment' => $moment, 'link' => url("/pedido/{$order->public_token}"), 'footer' => MailTexts::footer(),
        ])];
    }
}
