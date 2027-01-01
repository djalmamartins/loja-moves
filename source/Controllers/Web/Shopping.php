<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Models\Address;
use Source\Services\Shop\Bundles;
use Source\Services\Shop\Campaigns;
use Source\Services\Shop\Cart;
use Source\Services\Shop\CartReminders;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\CheckoutForm;
use Source\Services\Shop\CheckoutLook;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Goals;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Pricing;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\ReelNumbers;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\Shipping\Quote;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\StoreMailer;
use Source\Services\Shop\Suggestions;
use Source\Services\Shop\Tracking;
use Source\Services\Shop\Vouchers;
use Source\Services\Shop\Wholesale;
use Source\Services\Shop\WhatsApp\Contacts as WhatsAppContacts;
use Source\Services\Shop\WhatsApp\Notices as WhatsAppNotices;
use Source\Services\Shop\Zipcodes;

/** Carrinho, frete e fechamento. */
class Shopping extends Base
{
    protected const MISSING_ZIPCODE = 'Não encontramos esse CEP. Confira os números.';

    public function cart(): void
    {
        $this->privatePage();
        $cart = Cart::current();
        $this->contact($cart);
        Referrals::apply($cart);
        $summary = $cart->summary();
        $before = $_SESSION['goals'] ?? [];
        $won = $_SESSION['goals'] = Goals::won($summary->goals);
        $this->page('cart', ['title' => 'Carrinho', 'index' => false], ['cart' => $summary, 'ready' => !$summary->items && $cart->hasVoucher(), 'lost' => $summary->items ? Goals::lost($before, $summary->goals) : [], 'fresh' => array_keys(array_diff_key($won, $before)), 'suggestions' => $this->suggest($summary->items, 5), 'zipcode' => $cart->zipcode()]);
    }

    public function add(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $this->sells();
            $cart = Cart::current();
            $id = (int)($data['variant_id'] ?? 0);
            $quantity = max(1, min(Cart::limit(), (int)($data['quantity'] ?? 1)));
            $cart->add($id, $quantity);
            return ['count' => $cart->count(), 'added' => true, 'goals' => $this->goals($cart), 'event' => $this->added([$id], $quantity), 'suggestions' => array_map(static fn(object $card): array => [
                'name' => $card->name, 'price' => ($card->price_max > $card->price_min ? 'a partir de ' : '') . Money::format(Money::cents($card->price_min)),
                'url' => url("/produto/{$card->slug}"), 'image' => $card->image ? image($card->image, 200, Layouts::height($card->image, 200)) : '',
            ], $this->suggest($cart->items(), 3))];
        });
    }

    public function addKit(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $this->sells();
            $cart = Cart::current();
            $list = static fn(string $key): array => array_filter((array)($data[$key] ?? []), 'is_scalar');
            $chosen = $list('variants');
            $replace = array_slice(array_values(array_filter(array_map('intval', $list('replace')))), 0, Bundles::CHOICES);
            Bundles::addToCart((int)($data['kit'] ?? 0), $chosen, $cart, $list('picked'), $replace);
            if ($replace) {
                return ['redirect' => url('/carrinho')];
            }
            return ['count' => $cart->count(), 'added' => true, 'goals' => $this->goals($cart), 'event' => $this->added(array_map('intval', array_values($chosen)), 1)];
        });
    }

    private function goals(Cart $cart): string
    {
        return $this->view->render('components/partials/goals', ['bar' => Goals::bar($cart->summary()->goals), 'short' => true]);
    }

    /** Nos modelos de serviço só com orçamento, nada entra no carrinho, nem por um endereço antigo. */
    private function sells(): void
    {
        if (Layouts::quotes()) {
            throw new ShopException('Este serviço é contratado direto com a gente. Peça um orçamento.');
        }
    }

    /** Página vazia, onde o pixel do TikTok roda sem ver a página do cliente. Só é aberta por medicao.js. */
    public function measure(): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: public, max-age=86400');
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title>Medição</title></head><body></body></html>';
    }

    private function suggest(array $items, int $limit): array
    {
        return Suggestions::for(array_map(static fn(object $item): int => (int)$item->product_id, $items), $limit);
    }

    private function added(array $variants, int $quantity): ?array
    {
        if (!Tracking::active()) {
            return null;
        }
        $rows = Db::all('SELECT v.sku, v.price, v.options_json, p.name FROM ' . Campaigns::offers() . ' v JOIN shop_products p ON p.id=v.product_id WHERE v.id IN (' . implode(',', array_map('intval', $variants)) . ')');
        return Tracking::event(
            'add_to_cart',
            $quantity * array_sum(array_map(static fn(object $r): int => Money::cents($r->price), $rows)),
            array_map(static fn(object $r): array => Tracking::item($r->sku, $r->name, Money::cents($r->price), $quantity, Catalog::optionsLabel($r->options_json)), $rows)
        );
    }

    /** Quem está na conta já deu o e-mail: o lembrete de carrinho usa esse. */
    private function contact(Cart $cart): void
    {
        if (CartReminders::enabled() && ($customer = $this->customer())) {
            $cart->rememberEmail(mb_strtolower($customer->email));
        }
    }

    /** O e-mail digitado no fechamento, para o lembrete, e o celular de quem aceitou ser lembrado pelo WhatsApp. A tela avisa ao lado dos campos. */
    public function remember(?array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            $email = mb_strtolower(trim(is_string($data['email'] ?? null) ? $data['email'] : ''));
            if (CartReminders::enabled() && is_email($email) && strlen($email) <= 190 && !RateLimit::exceeded('cart-email', 10, 3600)) {
                Cart::current()->rememberEmail($email);
            }
            if (is_string($data['phone'] ?? null) && !RateLimit::exceeded('cart-phone', 20, 3600)) {
                WhatsAppContacts::cart(Cart::current(), $data['phone'], ($data['whatsapp_cart'] ?? '') === '1');
            }
            return [];
        });
    }

    public function recover(array $data): void
    {
        $this->privatePage();
        $id = CartReminders::findByToken((string)$data['token']);
        if ($id) {
            Cart::current()->recover($id);
        }
        redirect('/carrinho');
    }

    /** O botão do lembrete que foi pelo WhatsApp. */
    public function recoverWhatsapp(array $data): void
    {
        $this->privatePage();
        if ($id = WhatsAppNotices::cartOf((string)$data['token'])) {
            Cart::current()->recover($id);
        }
        redirect('/carrinho');
    }

    /** Sair da lista pede um clique na página: programas de e-mail abrem os links sozinhos. */
    public function optout(array $data): void
    {
        $token = (string)$data['token'];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->submit($data, static function () use ($token): array {
                if (!StoreMailer::optout($token)) {
                    throw new ShopException('Este link não é válido.');
                }
                return ['success' => 'Pronto. Você não recebe mais estes e-mails.'];
            });
            return;
        }
        $this->privatePage();
        if (!StoreMailer::validOptout($token)) {
            $this->error(['errcode' => '404']);
            return;
        }
        $this->page('optout', ['title' => 'Parar de receber lembretes', 'index' => false], ['token' => $token]);
    }

    public function update(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            Cart::current()->set((int)($data['variant_id'] ?? 0), (int)($data['quantity'] ?? 0));
            return ['reload' => true];
        });
    }

    public function coupon(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            if (RateLimit::exceeded('coupon', 20, 600)) {
                throw new ShopException('Muitas tentativas de cupom. Aguarde alguns minutos.');
            }
            $code = is_string($data['code'] ?? null) ? trim($data['code']) : '';
            if (Vouchers::normalize($code) !== null) {
                Cart::current()->addVoucher($code); // digitou o vale no campo do cupom
                return ['reload' => true];
            }
            Cart::current()->applyCoupon($code === '' ? null : $code);
            $_SESSION['referral_off'] = $code === ''; // quem tirou o desconto de indicação não o recebe de volta sozinho
            return ['reload' => true];
        });
    }

    public function credit(?array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            Cart::current()->useCredit(($data['use'] ?? '') === '1');
            return ['reload' => true];
        });
    }

    /** Opções de entrega para o carrinho ou, com variant_id, para um único produto. */
    public function freight(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            if (RateLimit::exceeded('freight', 60, 600)) {
                throw new ShopException('Muitas consultas de frete. Aguarde alguns minutos.');
            }
            $zipcode = Freight::zipcode(is_string($data['zipcode'] ?? null) ? $data['zipcode'] : '');
            $cart = Cart::current();
            $variantId = (int)($data['variant_id'] ?? 0);
            $summary = $variantId ? Cart::preview($variantId) : $cart->summary();
            if (Wholesale::hidden()) {
                throw new ShopException('Entre com sua conta de revendedor para ver o frete.');
            }
            if (!$summary->items) {
                throw new ShopException('Seu carrinho está vazio.');
            }
            if (Zipcodes::missing($zipcode)) {
                throw new ShopException(self::MISSING_ZIPCODE);
            }
            $cart->rememberZipcode($zipcode);
            $quotes = Freight::quotes($zipcode, $summary);
            if (!$quotes) {
                throw new ShopException('Ainda não entregamos nesse CEP. Fale com a gente pelo atendimento.');
            }
            return [
                'state' => Freight::state($zipcode),
                'quotes' => self::options($quotes),
            ];
        });
    }

    /** @param list<Quote> $quotes */
    protected static function options(array $quotes): array
    {
        return array_map(static fn(Quote $quote): array => [
            'id' => $quote->id(), 'label' => $quote->label, 'deadline' => $quote->deadline(), 'cents' => $quote->price,
            'price' => $quote->price ? Money::format($quote->price) : 'Grátis', 'pickup' => $quote->pickup,
        ], $quotes);
    }

    /** Endereço pelo CEP. Vazio quando o CEP não existe ou o serviço não responde: a pessoa preenche à mão. */
    public function address(array $data): void
    {
        try {
            $zipcode = Freight::zipcode((string)($data['zipcode'] ?? ''));
            if (RateLimit::exceeded('zipcode', 40, 600)) {
                throw new ShopException('Muitas consultas.');
            }
            $this->json(Zipcodes::find($zipcode) ?? []);
        } catch (ShopException) {
            $this->json([]);
        }
    }

    public function checkout(): void
    {
        $this->privatePage();
        $cart = Cart::current();
        Referrals::apply($cart);
        $summary = $cart->summary();
        if (!$summary->sellable) {
            redirect('/carrinho');
        }
        $this->contact($cart);
        $customer = $this->customer();
        $address = $customer ? (new Address())->find('users_id=:u', "u={$customer->id}")->order('id DESC')->fetch() : null;
        $zipcode = $cart->zipcode() ?? $address->code ?? null;
        if ($address && preg_replace('/\D/', '', (string)$address->code) !== $zipcode) {
            // O endereço salvo é de outro CEP: misturar os dois mandaria o pedido para o lugar errado.
            $address = null;
        }
        $look = CheckoutLook::current();
        $this->page('checkout', ['title' => 'Finalizar compra', 'index' => false], [
            'look' => $look, 'bare' => $look['header'] === 'simple',
            'cart' => $summary, 'payments' => CheckoutLook::sort(Payments::options($summary->total), $look), 'zipcode' => $zipcode, 'address' => $address, 'checkoutKey' => bin2hex(random_bytes(16)),
            'reminder' => CartReminders::enabled(), 'whatsapp' => WhatsAppContacts::questions(), 'whatsappCart' => $cart->phone() !== null,
            'events' => [Tracking::event('begin_checkout', $summary->total, array_map(static fn(object $i): array => Tracking::item($i->sku, $i->name, $i->unit, (int)$i->quantity, $i->options_label), $summary->items))],
        ]);
    }

    /** O checkout de um visual em edição, com um carrinho de exemplo. Só o painel chama. */
    public function previewCheckout(array $look): void
    {
        $this->privatePage();
        $products = Db::all("SELECT p.name, MIN(v.price) price FROM shop_products p JOIN shop_variants v ON v.product_id=p.id WHERE p.status='active' GROUP BY p.id, p.name ORDER BY p.id LIMIT 2") ?: [(object)['name' => 'Produto de exemplo', 'price' => '100.00']];
        $items = array_map(static fn(object $p): object => (object)['name' => $p->name, 'options_label' => '', 'quantity' => 1, 'total' => Money::cents($p->price)], $products);
        $total = array_sum(array_column($items, 'total'));
        $payments = Payments::options() ?: ['exemplo:pix' => ['label' => 'Pix', 'hint' => 'Exemplo: nenhuma forma de pagamento está ligada']];
        $this->page('checkout', ['title' => 'Finalizar compra', 'index' => false, 'quiet' => true], [
            'look' => $look, 'bare' => $look['header'] === 'simple', 'customer' => null, 'cartCount' => count($items),
            'cart' => (object)['items' => $items, 'gifts' => [], 'subtotal' => $total, 'promo' => (object)['discount' => 0, 'label' => null], 'coupon' => null, 'coupon_discount' => 0, 'credit' => 0, 'voucher' => 0, 'cover' => 0, 'pix_offer' => Pricing::pixDiscount($total), 'total' => $total],
            'payments' => CheckoutLook::sort($payments, $look), 'zipcode' => '', 'address' => null, 'checkoutKey' => '', 'reminder' => false,
            'tracking' => self::SILENT,
        ]);
    }

    public function place(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            if (RateLimit::exceeded('checkout', 20, 600)) {
                throw new ShopException('Muitas tentativas. Aguarde alguns minutos.');
            }
            $data = array_filter($data, 'is_string');
            $key = $data['checkout_key'] ?? '';
            if (!preg_match('/^[a-f0-9]{32}$/', $key)) {
                throw new ShopException('Atualize a página e tente de novo.');
            }
            $shipping = $data['shipping'] ?? '';
            $form = new CheckoutForm($data, str_starts_with($shipping, 'retirada:'));
            if ($shipping === '') {
                $form->errors['shipping'] = 'Escolha a entrega.';
            }
            if ($form->zipcode !== '' && Zipcodes::missing($form->zipcode)) {
                $form->errors['zipcode'] = self::MISSING_ZIPCODE;
            }
            $payment = $data['payment'] ?? '';
            $cart = Cart::current();
            $summary = $cart->summary();
            // Com o vale cobrindo os produtos, ainda pode faltar a entrega.
            if (($summary->total > 0 || (int)($data['expected_total'] ?? 0) > 0) && !isset(Payments::options($summary->total)[$payment])) {
                $form->errors['payment'] = 'Escolha a forma de pagamento.';
            }
            $notices = ($data['whatsapp_orders'] ?? '') === '1';
            if ($notices && empty($form->errors['phone']) && !WhatsAppContacts::phone($form->customer['customer_phone'])) {
                $form->errors['phone'] = 'Para receber avisos no WhatsApp, informe um celular.';
            }
            if ($form->errors) {
                return ['errors' => $form->errors];
            }
            // Repetir um envio já concluído encontra o carrinho vazio, mas precisa chegar ao mesmo pedido.
            $order = Orders::byCheckoutKey($key);
            if (!$order) {
                if ($summary->notice) {
                    throw new ShopException($summary->notice . ' Confira o novo total.');
                }
                $quote = Freight::pick($shipping, $form->zipcode, $summary);
                $total = $summary->total + max(0, $quote->price - $summary->cover) - (Pricing::isPix($payment) ? $summary->pix_offer : 0);
                if ((int)($data['expected_total'] ?? -1) !== $total) {
                    throw new ShopException('O total mudou para ' . Money::format($total) . '. Atualize a página para conferir antes de fechar.');
                }
                $order = Orders::place($cart, $form->customer, $quote, $key, $this->customer()?->id ? (int)$this->customer()->id : null, $data['expected_gifts'] ?? null, $summary->total, null, $summary->cover);
                WhatsAppContacts::order($order, $notices);
                unset($_SESSION['goals']);
                $this->rememberAddress($form->customer);
                if (ReelNumbers::on() && is_array($_SESSION['reel_path'] ?? null)) {
                    ReelNumbers::sold((int)$order->id, $_SESSION['reel_path']);
                }
            }
            return ['redirect' => $this->charge($order, $payment)];
        });
    }

    /** Abre a cobrança e diz para onde o cliente vai. Falha do provedor não perde o pedido. */
    protected function charge(object $order, string $payment): string
    {
        $page = url("/pedido/{$order->public_token}");
        if ($order->status !== 'pending') {
            return $page;
        }
        if (Money::cents($order->total) === 0) {
            Orders::transition((int)$order->id, 'paid', null, [], 'Pedido sem valor a pagar.');
            return $page;
        }
        try {
            return Payments::start($order, $payment)->redirect_url ?: $page;
        } catch (ShopException) {
            return $page . '?pagamento=falhou';
        }
    }

    private function rememberAddress(array $customer): void
    {
        $user = $this->customer();
        if (!$user || empty($customer['ship_street'])) {
            return;
        }
        $address = (new Address())->find('users_id=:u', "u={$user->id}")->order('id DESC')->fetch() ?: new Address();
        $address->users_id = $user->id;
        foreach (['code' => 'ship_zipcode', 'street' => 'ship_street', 'number' => 'ship_number', 'complement' => 'ship_complement', 'district' => 'ship_district', 'city' => 'ship_city', 'state' => 'ship_state'] as $column => $field) {
            $address->$column = $customer[$field];
        }
        $address->save();
    }
}
