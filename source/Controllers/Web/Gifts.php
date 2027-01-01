<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Services\Shop\Cart;
use Source\Services\Shop\CheckoutForm;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\PurchaseRules;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Vouchers;

/** Vale-presente: a compra, a página de quem ganhou e o uso no carrinho. */
class Gifts extends Shopping
{
    public function buy(): void
    {
        if (!Vouchers::selling()) {
            $this->error(['errcode' => '404']);
            return;
        }
        header('Cache-Control: private, no-store'); // a chave do formulário é de uma pessoa só
        $this->page('voucher', ['title' => 'Vale-presente', 'description' => 'Dê um vale-presente de ' . CONF_SITE_NAME . '. Você escolhe o valor, escreve o recado e quem ganhou escolhe o presente.'], [
            'rules' => Vouchers::rules(), 'payments' => Payments::options(), 'limits' => PurchaseRules::payments(), 'checkoutKey' => bin2hex(random_bytes(16)),
        ]);
    }

    public function order(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            if (!Vouchers::selling()) {
                throw new ShopException('A loja não está vendendo vales agora.');
            }
            if (RateLimit::exceeded('checkout', 20, 600)) {
                throw new ShopException('Muitas tentativas. Aguarde alguns minutos.');
            }
            $data = array_filter($data, 'is_string');
            $key = $data['checkout_key'] ?? '';
            if (!preg_match('/^[a-f0-9]{32}$/', $key)) {
                throw new ShopException('Atualize a página e tente de novo.');
            }
            [$voucher, $errors] = Vouchers::check($data);
            $form = new CheckoutForm($data, true);
            unset($form->errors['zipcode']); // vale não tem entrega
            $errors += $form->errors;
            $payment = $data['payment'] ?? '';
            if (!isset($errors['value']) && !isset(Payments::options($voucher['amount'])[$payment])) {
                $errors['payment'] = 'Escolha a forma de pagamento.';
            }
            if ($errors) {
                return ['errors' => $errors];
            }
            $order = Vouchers::order($voucher, $form->customer, $key, $this->customer()?->id ? (int)$this->customer()->id : null);
            $_SESSION['vouchers'][(int)$order->id] = true; // quem acabou de comprar vê o código na página do pedido
            return ['redirect' => $this->charge($order, $payment)];
        });
    }

    /** O presente aberto pelo link do e-mail. */
    public function gift(array $data): void
    {
        $this->privatePage();
        header('Referrer-Policy: no-referrer');
        $voucher = Vouchers::byLink((string)$data['key']);
        if (!$voucher) {
            $this->error(['errcode' => '404']);
            return;
        }
        $this->page('gift', ['title' => 'Um presente para você', 'index' => false], ['voucher' => $voucher, 'status' => Vouchers::status($voucher), 'left' => Vouchers::left($voucher), 'mine' => Vouchers::refusal($voucher, $this->customer()?->id ? (int)$this->customer()->id : null)]);
    }

    /** Coloca um vale no carrinho, ou tira. Serve para o campo do carrinho e para o botão do presente. */
    public function apply(?array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            $cart = Cart::current();
            if (is_string($data['remove'] ?? null)) {
                $cart->removeVoucher((int)$data['remove']);
                return ['reload' => true];
            }
            $cart->addVoucher(is_string($data['voucher'] ?? null) ? $data['voucher'] : '');
            return ($data['from'] ?? '') === 'gift' ? ['redirect' => url($cart->count() ? '/carrinho' : '/loja?vale=pronto')] : ['reload' => true];
        });
    }

    /** Manda o presente de novo, para quem ganhou ou para quem comprou. Nunca para um endereço novo: isso é com a loja. */
    public function send(array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            $order = Orders::byToken((string)$data['token']);
            $voucher = $order ? Vouchers::ofOrder((int)$order->id) : null;
            if (!$voucher) {
                throw new ShopException('Pedido não encontrado.');
            }
            if (RateLimit::exceeded('voucher-send', 4, 3600, $order->public_token)) {
                throw new ShopException('O vale já foi enviado. Confira a caixa de spam ou tente de novo daqui a uma hora.');
            }
            ($data['to'] ?? '') === 'me' ? Vouchers::copy($voucher) : Vouchers::send($voucher);
            return ['success' => 'Enviado. Confira também a caixa de spam.'];
        });
    }

    /** O endereço de e-mail com o miolo escondido, para a página do pedido. */
    public static function masked(string $email): string
    {
        [$name, $host] = explode('@', $email, 2) + [1 => ''];
        return mb_substr($name, 0, 1) . '***@' . $host;
    }

    /** Quem pode ver o código na página do pedido: quem comprou agora neste navegador ou está na conta da compra. */
    public static function sees(object $order, ?object $customer): bool
    {
        return isset($_SESSION['vouchers'][(int)$order->id]) || ($customer && $order->user_id && (int)$order->user_id === (int)$customer->id);
    }
}
