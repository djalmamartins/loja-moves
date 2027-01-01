<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Services\Shop\CheckoutForm;
use Source\Services\Shop\CheckoutLook;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\SaleLinks;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\WhatsApp\Contacts as WhatsAppContacts;
use Source\Services\Shop\Wholesale;
use Source\Services\Shop\Zipcodes;

/** O pedido que a loja montou na conversa. O cliente confere, completa os dados e paga, como no fechamento de sempre. */
class SaleLink extends Shopping
{
    public function show(array $data): void
    {
        $this->privatePage();
        SaleLinks::expire(20);
        $link = SaleLinks::byToken((string)$data['token']);
        if (!$link) {
            $this->error(['errcode' => '404']);
            return;
        }
        if ($link->status === 'ordered' && $link->order_id) {
            redirect('/pedido/' . Orders::find((int)$link->order_id)->public_token);
        }
        if ($link->status !== 'open') {
            $this->page('sale-closed', ['title' => 'Link encerrado', 'index' => false], ['bare' => 'sale', 'link' => $link]);
            return;
        }
        SaleLinks::opened($link, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $look = CheckoutLook::current();
        $quote = SaleLinks::quoteOf($link);
        Wholesale::for((int)$link->user_id, function () use ($link, $look, $quote): void {
            $cart = SaleLinks::cart($link)->summary();
            $this->page('sale', ['title' => 'Seu pedido', 'description' => 'Confira os produtos e pague com segurança.', 'index' => false], [
                'bare' => 'sale', 'look' => $look, 'link' => $link, 'cart' => $cart, 'quote' => $quote, 'known' => SaleLinks::customerOf($link), 'hint' => SaleLinks::documentHint(SaleLinks::customerOf($link)['document']),
                'payments' => CheckoutLook::sort(Payments::options($cart->total), $look),
                // O lembrete de carrinho fica de fora: aqui não há carrinho para esquecer.
                'whatsapp' => array_intersect_key(WhatsAppContacts::questions(), ['orders' => true]),
            ]);
        });
    }

    public function quotes(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            if (RateLimit::exceeded('freight', 60, 600)) {
                throw new ShopException('Muitas consultas de frete. Aguarde alguns minutos.');
            }
            $link = $this->open($data);
            $zipcode = Freight::zipcode(is_string($data['zipcode'] ?? null) ? $data['zipcode'] : '');
            if (Zipcodes::missing($zipcode)) {
                throw new ShopException(self::MISSING_ZIPCODE);
            }
            $quotes = Wholesale::for((int)$link->user_id, static fn(): array => Freight::quotes($zipcode, SaleLinks::cart($link)->summary()));
            return $quotes ? ['quotes' => self::options($quotes)] : throw new ShopException('Ainda não entregamos nesse CEP. Fale com a loja.');
        });
    }

    public function order(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            if (RateLimit::exceeded('checkout', 20, 600)) {
                throw new ShopException('Muitas tentativas. Aguarde alguns minutos.');
            }
            $data = array_filter($data, 'is_string');
            $sent = SaleLinks::byToken($data['token']);
            // Repetir um envio já concluído chega ao mesmo pedido.
            if ($sent?->order_id) {
                return ['redirect' => url('/pedido/' . Orders::find((int)$sent->order_id)->public_token)];
            }
            $link = $this->open($data);
            return Wholesale::for((int)$link->user_id, fn(): array => $this->finish($link, $data));
        });
    }

    private function finish(object $link, array $data): array
    {
        $known = SaleLinks::customerOf($link);
        $quote = SaleLinks::quoteOf($link);
        if (trim($data['document'] ?? '') === '') {
            $data['document'] = $known['document'];
        }
        if ($link->delivery === 'quoted') {
            // O frete já calculado vale para este CEP.
            $data['zipcode'] = $known['zipcode'];
        }
        $shipping = $data['shipping'] ?? '';
        $form = new CheckoutForm($data, $quote ? $quote->pickup : str_starts_with($shipping, 'retirada:'));
        if ($quote?->pickup) {
            unset($form->errors['zipcode']);
        } elseif (!$quote && $shipping === '') {
            $form->errors['shipping'] = 'Escolha a entrega.';
        }
        if ($form->zipcode !== '' && Zipcodes::missing($form->zipcode)) {
            $form->errors['zipcode'] = self::MISSING_ZIPCODE;
        }
        $cart = SaleLinks::cart($link);
        $summary = $cart->summary();
        $payment = $data['payment'] ?? '';
        if ($summary->total > 0 && !isset(Payments::options($summary->total)[$payment])) {
            $form->errors['payment'] = 'Escolha a forma de pagamento.';
        }
        $notices = ($data['whatsapp_orders'] ?? '') === '1';
        if ($notices && empty($form->errors['phone']) && !WhatsAppContacts::phone($form->customer['customer_phone'])) {
            $form->errors['phone'] = 'Para receber avisos no WhatsApp, informe um celular.';
        }
        if ($form->errors) {
            return ['errors' => $form->errors];
        }
        $quote ??= Freight::pick($shipping, $form->zipcode, $summary);
        $total = $summary->total + $quote->price - (Pricing::isPix($payment) ? $summary->pix_offer : 0);
        if ((int)($data['expected_total'] ?? -1) !== $total) {
            throw new ShopException('O total mudou para ' . Money::format($total) . '. Atualize a página para conferir antes de fechar.');
        }
        // Quem abre o link pode estar na conta de outra pessoa: o pedido só entra nela quando o e-mail é o mesmo.
        $account = $link->user_id ?? ($this->customer() && mb_strtolower($this->customer()->email) === $form->customer['customer_email'] ? $this->customer()->id : null);
        $order = Orders::place($cart, $form->customer, $quote, $link->form_key, $account ? (int)$account : null, $data['expected_gifts'] ?? null, $summary->total, $link);
        WhatsAppContacts::order($order, $notices);
        return ['redirect' => $this->charge($order, $payment)];
    }

    private function open(array $data): object
    {
        $link = SaleLinks::byToken((string)($data['token'] ?? ''));
        if (!$link || $link->status !== 'open' || strtotime($link->expires_at) <= time()) {
            throw new ShopException('Este link não vale mais. Peça outro para a loja.');
        }
        return $link;
    }
}
