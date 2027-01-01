<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Customers;
use Source\Services\Shop\Db;
use Source\Services\Shop\Invoices;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payment\PaymentResult;
use Source\Services\Shop\Payments;
use Source\Services\Shop\PurchaseRules;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\Reviews;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Tracking;
use Source\Services\Shop\Vouchers;
use Source\Services\Shop\WhatsApp\Contacts as WhatsAppContacts;

/** Página do pedido. O endereço tem uma chave aleatória, então funciona sem conta. */
class Purchases extends Base
{
    public function show(array $data): void
    {
        $this->privatePage();
        $order = Orders::byToken((string)$data['token']);
        if (!$order) {
            $this->error(['errcode' => '404']);
            return;
        }
        $payment = Db::one('SELECT * FROM shop_payments WHERE order_id=:o ORDER BY id DESC LIMIT 1', ['o' => $order->id]);
        $items = Orders::items((int)$order->id);
        $voucher = $order->voucher ? Vouchers::ofOrder((int)$order->id) : null;
        $this->page('order', ['title' => "Pedido {$order->number}", 'index' => false], [
            'reviews' => Reviews::forOrder($order), 'events' => array_filter([Tracking::purchase($order, $items)]),
            'voucher' => $voucher, 'seesCode' => $voucher && Gifts::sees($order, $this->customer()), 'sentTo' => $voucher ? Gifts::masked($voucher->to_email ?: $order->customer_email) : '',
            'order' => $order, 'items' => $items, 'history' => Orders::events((int)$order->id), 'payment' => $payment,
            'payments' => $order->status === 'pending' ? Payments::options(PurchaseRules::products($order)) : [], 'cashback' => Credits::promised($order, PurchaseRules::products($order)), 'failed' => ($_GET['pagamento'] ?? '') === 'falhou',
            'qrcode' => $order->status === 'pending' && $payment?->status === 'pending' && $payment->pix_code ? self::qrcode($payment->pix_code) : null,
            'canRegister' => $order->customer_email && $order->customer_document && !$this->customer() && !$order->user_id && !Db::value('SELECT 1 FROM users WHERE email=:e OR document=:d', ['e' => $order->customer_email, 'd' => $order->customer_document]),
        ]);
    }

    /** Quem tem o endereço do pedido pode parar os avisos dele. */
    public function silence(array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            $order = Orders::byToken((string)$data['token']) ?? throw new ShopException('Pedido não encontrado.');
            WhatsAppContacts::leaveOrder($order);
            return ['reload' => true];
        });
    }

    /** Arquivo da nota fiscal, para quem tem o endereço do pedido. */
    public function invoice(array $data): void
    {
        $this->privatePage();
        $order = Orders::byToken((string)$data['token']);
        if (!$order || !Invoices::send($order, (string)$data['kind'])) {
            $this->error(['errcode' => '404']);
        }
    }

    /** A página do Pix pergunta aqui se o pagamento caiu. */
    public function status(array $data): void
    {
        $order = Orders::byToken((string)$data['token']);
        if (!$order) {
            $this->json([], 404);
            return;
        }
        // Garante a confirmação mesmo se o aviso do provedor atrasar, sem consultar a cada pergunta da tela.
        if ($order->status === 'pending' && !RateLimit::exceeded('order-refresh', 1, 20, $order->public_token)) {
            Payments::refreshOrder((int)$order->id);
            $order = Orders::find((int)$order->id);
        }
        $this->json(['status' => $order->status, 'label' => Orders::LABELS[$order->status]]);
    }

    public function pay(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $order = $this->pending($data);
            $payment = Payments::start($order, is_string($data['payment'] ?? null) ? $data['payment'] : '');
            return ['redirect' => $payment->redirect_url ?: url("/pedido/{$order->public_token}")];
        });
    }

    public function demo(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $order = $this->pending($data);
            $payment = Db::one("SELECT * FROM shop_payments WHERE order_id=:o AND provider='demo' AND status='pending'", ['o' => $order->id]);
            if (!$payment || !isset(Payments::gateways()['demo'])) {
                throw new ShopException('O pagamento de demonstração está desligado.');
            }
            Payments::apply((int)$payment->id, new PaymentResult('approved', $payment->external_id, Money::cents($payment->amount)));
            return ['redirect' => url("/pedido/{$order->public_token}")];
        });
    }

    public function review(array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            $order = Orders::byToken((string)$data['token']);
            if (!$order) {
                throw new ShopException('Pedido não encontrado.');
            }
            $text = static fn(string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
            Reviews::add($order, (int)$text('product_id'), (int)$text('rating'), $text('author'), $text('body'));
            return ['reload' => true];
        });
    }

    public function register(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $order = Orders::byToken((string)$data['token']);
            if (!$order || $order->user_id) {
                throw new ShopException('Pedido não encontrado.');
            }
            $user = Customers::register(
                ['name' => $order->customer_name, 'email' => $order->customer_email, 'document' => $order->customer_document, 'phone' => $order->customer_phone],
                is_string($data['password'] ?? null) ? $data['password'] : ''
            );
            // Só este pedido entra na conta: ter o link prova a compra, e o e-mail sozinho não prova as outras.
            Db::run('UPDATE shop_orders SET user_id=:u WHERE id=:o', ['u' => $user->id, 'o' => $order->id]);
            Credits::claim((int)$order->id, (int)$user->id);
            return ['redirect' => url('/conta')];
        });
    }

    public function track(?array $data): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $this->page('track', ['title' => 'Acompanhar pedido', 'index' => false]);
            return;
        }
        $this->submit($data, function () use ($data): array {
            if (RateLimit::exceeded('track', 10, 900)) {
                throw new ShopException('Muitas tentativas. Aguarde 15 minutos.');
            }
            $token = Db::value('SELECT public_token FROM shop_orders WHERE number=:n AND customer_email=:e', [
                'n' => mb_strtoupper(trim(is_string($data['number'] ?? null) ? $data['number'] : '')), 'e' => mb_strtolower(trim(is_string($data['email'] ?? null) ? $data['email'] : '')),
            ]);
            return ['redirect' => url('/pedido/' . ($token ?: throw new ShopException('Não achamos um pedido com esse número e e-mail.')))];
        });
    }

    private function pending(array $data): object
    {
        $order = Orders::byToken((string)$data['token']);
        if (!$order || $order->status !== 'pending') {
            throw new ShopException('Este pedido não está mais aguardando pagamento. Atualize a página.');
        }
        return $order;
    }

    private static function qrcode(string $code): string
    {
        return (new QRCode(new QROptions(['outputInterface' => QRMarkupSVG::class, 'outputBase64' => false, 'svgAddXmlHeader' => false, 'addQuietzone' => true])))->render($code);
    }
}
