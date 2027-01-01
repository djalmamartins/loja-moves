<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Shop\Shipping\Quote;

/**
 * Venda pela conversa: a equipe monta o pedido no painel e manda um link, ou registra o que já recebeu por fora.
 *
 * O link guarda um carrinho próprio e fecha em Orders::place, com as mesmas contas da loja. O pedido só existe
 * depois que o cliente confirma; até lá, as peças podem ficar reservadas pelo prazo do link.
 */
final class SaleLinks
{
    public const LABELS = ['open' => 'Esperando o cliente', 'ordered' => 'Virou pedido', 'cancelled' => 'Cancelado', 'expired' => 'Venceu'];
    public const ORIGINS = ['whatsapp' => 'WhatsApp', 'instagram' => 'Instagram', 'telefone' => 'Telefone', 'balcao' => 'Balcão', 'outro' => 'Outro'];
    public const METHODS = ['pix' => 'Pix direto', 'cash' => 'Dinheiro', 'terminal' => 'Maquininha', 'transfer' => 'Transferência', 'other' => 'Outro meio'];
    /** Prazos do link, em horas. */
    public const HOURS = [2 => '2 horas', 12 => '12 horas', 24 => '1 dia', 48 => '2 dias', 72 => '3 dias', 168 => '7 dias'];
    /** choose: o cliente calcula no link. quoted: a equipe já escolheu. agreed: valor combinado. handed: o cliente já levou. */
    public const DELIVERIES = ['choose', 'quoted', 'agreed', 'pickup', 'handed'];
    public const MAX_PIECES = 999;
    private const DEFAULT_DISCOUNT = '10';
    private const ADDRESS = ['street', 'number', 'complement', 'district', 'city'];

    // Limite de desconto

    public static function maxDiscount(): float
    {
        return min(100.0, Pricing::percent(Store::setting('sales.max_discount', self::DEFAULT_DISCOUNT)));
    }

    public static function setMaxDiscount(string $typed): void
    {
        $percent = Money::parse($typed);
        if ($percent === null || $percent < 0 || $percent > 10000) {
            throw new ShopException('Informe um desconto de 0 a 100%.');
        }
        Store::set('sales.max_discount', Money::decimal($percent));
    }

    // Montagem

    /**
     * As contas da venda enquanto ela é montada. Nada fica gravado.
     *
     * @param bool $free quem pode passar do limite de desconto
     */
    public static function preview(array $data, bool $free): array
    {
        $quantities = self::quantities($data);
        if (!$quantities) {
            return ['empty' => true];
        }
        return Wholesale::for(self::account($data), static function () use ($data, $quantities, $free): array {
            self::sells();
            $cart = Cart::draft($quantities);
            try {
                $problem = '';
                try {
                    self::discount($cart, $data, $free);
                } catch (ShopException $exception) {
                    $problem = $exception->getMessage();
                }
                $sum = $cart->summary();
                $quotes = [];
                $freight = null;
                $delivery = self::text($data, 'delivery', 20);
                if ($delivery === 'quoted') {
                    try {
                        foreach (Freight::quotes(Freight::zipcode(self::text($data, 'zipcode', 10)), $sum) as $quote) {
                            if (!$quote->pickup) {
                                $quotes[] = ['id' => $quote->id(), 'label' => $quote->label, 'deadline' => $quote->deadline(), 'price' => $quote->price ? Money::format($quote->price) : 'Grátis'];
                                $freight = $quote->id() === self::text($data, 'quote', 120) ? $quote->price : $freight;
                            }
                        }
                    } catch (ShopException) {
                        // O CEP ainda está sendo digitado.
                    }
                } elseif ($delivery === 'agreed') {
                    $freight = $free ? max(0, Money::parse(self::text($data, 'agreed_price', 20)) ?? 0) : null;
                } elseif (in_array($delivery, ['pickup', 'handed'], true)) {
                    $freight = 0;
                }
                $pix = self::text($data, 'mode', 10) === 'paid' && self::text($data, 'received', 20) === 'pix' ? $sum->pix_offer : 0;
                $rows = array_filter([$sum->promo->label ?: 'Promoção' => $sum->promo->discount, 'Desconto combinado' => $sum->manual, 'Desconto no Pix' => $pix]);
                return [
                    'lines' => array_map(static fn(object $i): array => ['id' => (int)$i->variant_id, 'total' => Money::format($i->total), 'free' => max(0, (int)$i->available), 'problem' => self::problem($i)], $sum->items),
                    'subtotal' => Money::format($sum->subtotal), 'discounts' => array_map(static fn(string $label, int $cents): array => [$label, '-' . Money::format($cents)], array_keys($rows), $rows),
                    'freight' => $freight === null ? 'a calcular' : ($freight ? Money::format($freight) : 'Grátis'), 'total' => Money::format($sum->total - $pix + (int)$freight),
                    'pix' => !$pix && $sum->pix_offer ? Money::format($sum->total - $sum->pix_offer + (int)$freight) : '', 'gift' => implode(', ', array_column($sum->gifts, 'name')),
                    'problem' => $problem ?: ($sum->blocks[0] ?? ''), 'quotes' => $quotes,
                ];
            } finally {
                $cart->discard();
            }
        });
    }

    /** Cria o link ou, com mode=paid, o pedido já pago. Repetir o envio do mesmo formulário devolve a mesma venda. */
    public static function create(array $data, int $userId, string $seller, bool $free): object
    {
        $key = self::text($data, 'form_key', 32);
        if (!preg_match('/^[a-f0-9]{32}$/', $key)) {
            throw new ShopException('Atualize a página e tente de novo.');
        }
        if ($existing = Db::one('SELECT * FROM shop_sale_links WHERE form_key=:k', ['k' => $key])) {
            return $existing;
        }
        $quantities = self::quantities($data);
        if (!$quantities) {
            throw new ShopException('Escolha pelo menos um produto.');
        }
        $paid = self::text($data, 'mode', 10) === 'paid';
        $method = self::text($data, 'received', 20);
        if ($paid && !isset(self::METHODS[$method])) {
            throw new ShopException('Diga como o cliente pagou.');
        }
        $origin = self::text($data, 'origin', 20);
        if (!isset(self::ORIGINS[$origin])) {
            throw new ShopException('Diga de onde veio a venda.');
        }
        $account = self::account($data);
        return Wholesale::for($account, static function () use ($data, $userId, $seller, $free, $key, $quantities, $paid, $method, $origin, $account): object {
            self::sells();
            $cart = Cart::draft($quantities);
            try {
                self::discount($cart, $data, $free);
                $summary = $cart->summary();
                self::check($summary);
                $delivery = self::text($data, 'delivery', 20);
                // O frete pode consultar a transportadora, então fica fora da transação que trava o estoque.
                $quote = self::freight($delivery, $data, $summary, $free, $paid);
                $customer = self::customer($data, $paid, $quote);
                $hours = (int)($data['hours'] ?? 0);
                $id = Db::transaction(static function () use ($data, $userId, $seller, $key, $cart, $summary, $delivery, $quote, $customer, $hours, $paid, $method, $origin, $account): int {
                    if (!$paid && !empty($data['hold'])) {
                        $cart->hold();
                    }
                    $id = Db::insert('shop_sale_links', [
                        'token' => bin2hex(random_bytes(20)), 'form_key' => $key, 'origin' => $origin, 'cart_id' => $cart->id(), 'user_id' => $account ?: null, 'created_by' => $userId,
                        'customer_json' => self::json($customer), 'delivery' => $delivery, 'quote_json' => $quote ? self::json(get_object_vars($quote)) : null,
                        'items_json' => self::json(array_map(static fn(object $i): array => ['variant' => (int)$i->variant_id, 'quantity' => (int)$i->quantity, 'name' => $i->name, 'options' => $i->options_label, 'image' => $i->image, 'total' => $i->total], $summary->items)),
                        'products_total' => Money::decimal($summary->total), 'manual_discount' => Money::decimal($summary->manual),
                        'message' => self::text($data, 'message', 500) ?: null, 'note' => self::text($data, 'internal', 500) ?: null,
                        'expires_at' => date('Y-m-d H:i:s', time() + (isset(self::HOURS[$hours]) ? $hours : 24) * 3600),
                    ]);
                    if ($paid) {
                        $link = self::find($id);
                        $link->received = true;
                        self::sell($link, $cart, $customer, $quote, $userId, $seller, $method);
                    }
                    return $id;
                });
                return self::find($id);
            } catch (\Throwable $exception) {
                $cart->discard();
                throw $exception;
            }
        });
    }

    private static function sell(object $link, Cart $cart, array $customer, Quote $quote, int $userId, string $seller, string $method): void
    {
        $fields = ['customer_name' => $customer['name'], 'customer_email' => $customer['email'] ?: null, 'customer_document' => $customer['document'] ?: null, 'customer_phone' => $customer['phone'] ?: null, 'customer_note' => $link->message];
        if (!$quote->pickup) {
            $fields += ['ship_zipcode' => $customer['zipcode'], 'ship_state' => Freight::state($customer['zipcode'])];
            foreach (self::ADDRESS as $field) {
                $fields["ship_{$field}"] = $customer[$field] ?: null;
            }
        }
        $order = Orders::place($cart, $fields, $quote, $link->form_key, $link->user_id ? (int)$link->user_id : null, null, null, $link);
        Payments::receive($order, $method, self::METHODS[$method] . ', recebido por fora. Registrado por ' . $seller, $userId);
        if ($link->delivery === 'handed') {
            Orders::transition((int)$order->id, 'delivered', $userId, [], 'Entregue na hora.');
        }
    }

    // Link

    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM shop_sale_links WHERE id=:id', ['id' => $id]);
    }

    public static function byToken(string $token): ?object
    {
        return preg_match('/^[a-f0-9]{40}$/', $token) ? Db::one('SELECT * FROM shop_sale_links WHERE token=:t', ['t' => $token]) : null;
    }

    public static function url(object $link): string
    {
        return url("/comprar/{$link->token}");
    }

    public static function customerOf(object $link): array
    {
        return (json_decode($link->customer_json, true) ?: []) + array_fill_keys(['name', 'email', 'document', 'phone', 'zipcode', ...self::ADDRESS], '');
    }

    /** @return list<array{variant:int,quantity:int,name:string,options:string,image:?string,total:int}> */
    public static function itemsOf(object $link): array
    {
        return json_decode($link->items_json, true) ?: [];
    }

    /** O frete que a equipe definiu. Null quando o cliente escolhe no link. */
    public static function quoteOf(object $link): ?Quote
    {
        return $link->quote_json ? new Quote(...json_decode($link->quote_json, true)) : null;
    }

    /** O documento que a loja já tem, só com o fim à mostra, para a pessoa reconhecer. */
    public static function documentHint(string $document): string
    {
        return $document === '' ? '' : (strlen($document) > 11 ? 'CNPJ' : 'CPF') . ' final ' . substr($document, -2);
    }

    /** O texto que o lojista manda. Ele pode mudar antes de enviar. */
    public static function invite(object $link): string
    {
        $customer = self::customerOf($link);
        $lines = array_map(static fn(array $i): string => "• {$i['quantity']}x {$i['name']}" . ($i['options'] !== '' ? " ({$i['options']})" : ''), self::itemsOf($link));
        $quote = self::quoteOf($link);
        $total = Money::format(Money::cents($link->products_total) + (int)$quote?->price) . ($quote ? ($quote->pickup ? '' : ', com a entrega') : ' + entrega');
        return 'Oi' . ($customer['name'] !== '' ? ', ' . explode(' ', $customer['name'])[0] : '') . '! Seu pedido na ' . CONF_SITE_NAME . " está pronto:\n\n" . implode("\n", $lines) . "\n\nTotal: {$total}\n\nConfira e pague por aqui:\n" . self::url($link)
            . "\n\nO link vale até " . date('d/m \à\s H:i', strtotime($link->expires_at)) . '.';
    }

    public static function whatsapp(object $link): string
    {
        $phone = self::customerOf($link)['phone'];
        return 'https://wa.me/' . ($phone !== '' ? "55{$phone}" : '') . '?text=' . rawurlencode(self::invite($link));
    }

    public static function cart(object $link): Cart
    {
        return Cart::open((int)$link->cart_id);
    }

    /** O aplicativo de conversa abre o link sozinho para montar a prévia, e isso não é o cliente. */
    public static function opened(object $link, string $agent): void
    {
        if (!$link->opened_at && !preg_match('/bot|crawl|spider|whatsapp|facebookexternalhit|telegram|preview/i', $agent)) {
            Db::run('UPDATE shop_sale_links SET opened_at=NOW() WHERE id=:id AND opened_at IS NULL', ['id' => $link->id]);
        }
    }

    /** Chamado por Orders::place com o carrinho já travado: confere o link e libera a reserva dele, que o pedido refaz em seguida. */
    public static function claim(object $link, Cart $cart): void
    {
        $now = Db::one('SELECT status, expires_at<=NOW() late FROM shop_sale_links WHERE id=:id FOR UPDATE', ['id' => $link->id]);
        if (!$now || $now->status !== 'open' || $now->late) {
            throw new ShopException('Este link não vale mais. Peça outro para a loja.');
        }
        $cart->unhold();
    }

    public static function ordered(object $link, int $orderId): void
    {
        Db::run("UPDATE shop_sale_links SET status='ordered', order_id=:o, closed_at=NOW() WHERE id=:id", ['o' => $orderId, 'id' => $link->id]);
        $seller = $link->created_by ? (string)Db::value("SELECT TRIM(CONCAT(first_name,' ',last_name)) FROM users WHERE id=:id", ['id' => $link->created_by]) : '';
        $discount = Money::cents($link->manual_discount);
        Orders::event($orderId, 'sale', 'Venda montada por ' . (html_entity_decode($seller, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: 'alguém da equipe') . ', por ' . (self::ORIGINS[$link->origin] ?? $link->origin) . ($discount ? ', com ' . Money::format($discount) . ' de desconto combinado' : '') . '.' . ($link->note ? " Anotação: {$link->note}" : ''), $link->created_by ? (int)$link->created_by : null, false);
    }

    public static function cancel(int $id, int $userId): void
    {
        if (!self::close($id, 'cancelled', $userId)) {
            throw new ShopException('Este link já foi usado, cancelado ou venceu. Atualize a página.');
        }
    }

    /** Fecha os links vencidos e devolve as peças reservadas. Chamado de minuto em minuto. */
    public static function expire(int $limit = 100): int
    {
        $count = 0;
        foreach (Db::all("SELECT id FROM shop_sale_links WHERE status='open' AND expires_at<=NOW() ORDER BY expires_at LIMIT {$limit}") as $row) {
            $count += (int)self::close((int)$row->id, 'expired', null);
        }
        return $count;
    }

    /** A pessoa pediu para apagar os dados: o link aberto fecha, o que não virou pedido some e o resto perde os dados dela. Exige transação aberta. */
    public static function forget(int $userId, string $email): void
    {
        foreach (Db::all("SELECT id, order_id, status FROM shop_sale_links WHERE user_id=:u OR JSON_VALUE(customer_json, '$.email')=:e", ['u' => $userId, 'e' => mb_strtolower($email)]) as $link) {
            if ($link->status === 'open') {
                self::close((int)$link->id, 'cancelled', null);
            }
            Db::run($link->order_id ? "UPDATE shop_sale_links SET customer_json='{}' WHERE id=:id" : 'DELETE FROM shop_sale_links WHERE id=:id', ['id' => $link->id]);
        }
    }

    private static function close(int $id, string $status, ?int $userId): bool
    {
        return Db::transaction(static function () use ($id, $status, $userId): bool {
            // Carrinho antes do link, a mesma ordem do fechamento, para os dois nunca se esperarem.
            $cartId = (int)Db::value('SELECT cart_id FROM shop_sale_links WHERE id=:id', ['id' => $id]);
            $cart = Db::one('SELECT id FROM shop_carts WHERE id=:id FOR UPDATE', ['id' => $cartId]);
            if (Db::value('SELECT status FROM shop_sale_links WHERE id=:id FOR UPDATE', ['id' => $id]) !== 'open') {
                return false;
            }
            if ($cart) {
                Cart::open($cartId)->unhold();
            }
            Db::run('UPDATE shop_sale_links SET status=:s, closed_at=NOW(), closed_by=:u WHERE id=:id', ['s' => $status, 'u' => $userId, 'id' => $id]);
            return true;
        });
    }

    // Busca do formulário

    /** @return list<array<string,mixed>> conjuntos e variações à venda, com o preço deste cliente */
    public static function search(string $text, int $account): array
    {
        return Wholesale::for($account, static function () use ($text): array {
            $found = [];
            foreach (mb_strlen($text) < 2 ? [] : Db::all('SELECT slug FROM shop_bundles WHERE active=1 AND name LIKE :q ORDER BY id DESC LIMIT 5', ['q' => '%' . addcslashes($text, '%_\\') . '%']) as $row) {
                if (($bundle = Bundles::find($row->slug, true)) && !$bundle->out) {
                    $found[] = self::bundle($bundle);
                }
            }
            $rows = ItemCode::search($text, 30);
            if (!$rows) {
                return $found;
            }
            $offers = [];
            foreach (Db::all("SELECT v.id, v.price, v.active, p.status, (SELECT path FROM shop_product_images i WHERE i.product_id=p.id ORDER BY (i.option_value IS NOT NULL AND JSON_SEARCH(v.options_json, 'one', i.option_value) IS NOT NULL) DESC, position, id LIMIT 1) image
                FROM " . Campaigns::offers() . ' v JOIN shop_products p ON p.id=v.product_id WHERE v.id IN (' . implode(',', array_map(static fn(object $r): int => (int)$r->id, $rows)) . ')') as $offer) {
                $offers[(int)$offer->id] = $offer;
            }
            foreach ($rows as $row) {
                $offer = $offers[(int)$row->id];
                if ($offer->active && $offer->status === 'active') {
                    $found[] = ['id' => (int)$row->id, 'name' => $row->name, 'detail' => implode(' · ', array_filter([$row->options, $row->sku])), 'price' => Money::format(Money::cents($offer->price)),
                        'free' => max(0, (int)$row->available), 'image' => $offer->image ? image($offer->image, 120, 120) : '', 'exact' => (bool)$row->exact];
                }
            }
            return $found;
        });
    }

    /** As partes de um conjunto, cada uma com as opções que dá para levar. "match" é a opção igual em todas as peças, como a cor. */
    private static function bundle(object $bundle): array
    {
        $parts = [];
        $option = static fn(object $product, object $variant, string $name, int $cents): array => [
            'id' => (int)$variant->id, 'name' => $product->name, 'detail' => implode(' / ', $variant->options), 'text' => trim(($name !== '' ? "{$name} · " : '') . implode(' / ', $variant->options), ' ·') ?: $product->name,
            'match' => (string)($variant->options[(string)$bundle->match_option] ?? ''), 'price' => Money::format($cents), 'free' => (int)$variant->available, 'image' => ($path = $product->photos[$variant->options['Cor'] ?? ''] ?? $product->image ?? $product->images[0]->path ?? '') ? image($path, 120, 120) : '',
        ];
        foreach ($bundle->slots as $slot) {
            $part = ['label' => $slot->label, 'options' => []];
            foreach ($slot->products as $product) {
                foreach ($product->variants as $variant) {
                    $part['options'][] = $option($product, $variant, $product->name, $variant->cents);
                }
            }
            $parts[] = $part;
        }
        foreach ($bundle->products as $product) {
            $parts[] = ['label' => $product->label, 'options' => array_map(static fn(object $v): array => $option($product, $v, '', Money::cents($v->price)), $product->variants)];
        }
        foreach ($parts as &$part) {
            $part['options'] = array_values(array_filter($part['options'], static fn(array $o): bool => $o['free'] > 0));
        }
        return ['bundle' => (int)$bundle->id, 'name' => $bundle->name, 'detail' => 'Conjunto com ' . Promotions::percentLabel($bundle->percent) . ' de desconto', 'price' => 'a partir de ' . Money::format($bundle->price), 'parts' => $parts];
    }

    /** @return list<array<string,mixed>> clientes com conta ou que já compraram, com o endereço do último pedido */
    public static function customers(string $text): array
    {
        if (mb_strlen($text) < 3) {
            return [];
        }
        $found = [];
        foreach (CustomerList::rows(['q' => $text, 'filtro' => '', 'ordem' => 'recentes'], 8, 0) as $row) {
            $full = CustomerList::find((string)$row->ref) ?? $row;
            $customer = ['account' => (int)$full->account, 'name' => $full->name, 'email' => (string)$full->email, 'document' => (string)($full->document ?: $full->customer_document), 'phone' => (string)$full->phone, 'zipcode' => (string)($full->ship_zipcode ?? '')];
            foreach (self::ADDRESS as $field) {
                $customer[$field] = (string)($full->{"ship_{$field}"} ?? '');
            }
            $found[] = $customer;
        }
        return $found;
    }

    // Conferências

    private static function sells(): void
    {
        if (Wholesale::hidden()) {
            throw new ShopException('Esta loja vende só no atacado. Escolha um cliente que seja revendedor aprovado.');
        }
    }

    private static function check(object $summary): void
    {
        foreach ($summary->items as $item) {
            if ($problem = self::problem($item)) {
                throw new ShopException("{$item->name}: {$problem}.");
            }
        }
        if ($summary->blocks) {
            throw new ShopException($summary->blocks[0]);
        }
    }

    private static function problem(object $item): string
    {
        return match (true) {
            !$item->active || !in_array($item->status, ['active', 'set'], true) => 'não está à venda',
            $item->loose => 'só é vendido no conjunto, com as outras peças',
            $item->available < $item->quantity => $item->available > 0 ? "só há {$item->available} livre(s)" : 'sem estoque livre',
            default => '',
        };
    }

    /** Desconto manual, sobre o que sobra das promoções. O combinado fica no carrinho. Sem desconto, o preço de hoje também vale até o fim. */
    private static function discount(Cart $cart, array $data, bool $free): void
    {
        $base = $cart->summary()->total;
        $typed = self::text($data, 'discount', 20);
        $value = Money::parse($typed) ?? 0;
        if ($value < 0) {
            throw new ShopException('O desconto não pode ser negativo.');
        }
        $cut = self::text($data, 'discount_kind', 10) === 'fixed' ? $value : Money::percent($base, $value / 100);
        if ($cut > $base) {
            throw new ShopException('O desconto é maior que o valor dos produtos.');
        }
        $limit = self::maxDiscount();
        if (!$free && $cut > Money::percent($base, $limit)) {
            throw new ShopException('Seu limite de desconto é de ' . Promotions::percentLabel($limit) . ', até ' . Money::format(Money::percent($base, $limit)) . ' nesta venda.');
        }
        $cart->agree($base - $cut);
    }

    private static function freight(string $delivery, array $data, object $summary, bool $free, bool $paid): ?Quote
    {
        switch ($delivery) {
            case 'choose':
                return $paid ? throw new ShopException('Como a venda já foi paga, escolha a entrega agora.') : null;
            case 'quoted':
                $quote = Freight::pick(self::text($data, 'quote', 120), Freight::zipcode(self::text($data, 'zipcode', 10)), $summary);
                return $quote->pickup ? throw new ShopException('Escolha uma opção de entrega.') : $quote;
            case 'agreed':
                $price = Money::parse(self::text($data, 'agreed_price', 20));
                if (!$free) {
                    throw new ShopException('Seu perfil não pode combinar o valor do frete. Calcule pelo CEP.');
                }
                if ($price === null || $price < 0) {
                    throw new ShopException('Informe o valor combinado do frete. Use 0 para frete grátis.');
                }
                return new Quote('combinada', 'loja', self::text($data, 'agreed_label', 120) ?: 'Entrega combinada', $price, max(1, min(90, (int)($data['agreed_days'] ?? 1))));
            case 'pickup':
                return new Quote('retirada', 'loja', (string)(Store::setting('shipping.pickup.label') ?: 'Retirar na loja'), 0, 1, true);
            case 'handed':
                return $paid ? new Quote('retirada', 'loja', 'Entregue na hora', 0, 1, true) : throw new ShopException('"Já levou" vale só para venda que já foi paga.');
        }
        throw new ShopException('Escolha como o pedido chega ao cliente.');
    }

    /** No link quase tudo é opcional, porque o cliente completa. Na venda paga, o que faltar não vem mais. */
    private static function customer(array $data, bool $paid, ?Quote $quote): array
    {
        $digits = static fn(string $key): string => preg_replace('/\D/', '', self::text($data, $key, 30));
        $customer = ['name' => self::text($data, 'name', 200), 'email' => mb_strtolower(self::text($data, 'email', 190)), 'document' => clean_document(self::text($data, 'document', 20)), 'phone' => $digits('phone'), 'zipcode' => $digits('zipcode')];
        foreach (self::ADDRESS as $field) {
            $customer[$field] = self::text($data, $field, $field === 'number' ? 30 : 120);
        }
        if ($customer['email'] !== '' && !is_email($customer['email'])) {
            throw new ShopException('Confira o e-mail do cliente.');
        }
        if ($customer['document'] !== '' && !is_document($customer['document'])) {
            throw new ShopException('O CPF ou CNPJ do cliente não é válido.');
        }
        // O número colado da conversa costuma vir com o código do país.
        if (preg_match('/^55([1-9]\d{9,10})$/', $customer['phone'], $local)) {
            $customer['phone'] = $local[1];
        }
        if ($customer['phone'] !== '' && !preg_match('/^[1-9]\d{9,10}$/', $customer['phone'])) {
            throw new ShopException('Informe o celular do cliente com DDD.');
        }
        if ($customer['zipcode'] !== '') {
            $customer['zipcode'] = Freight::zipcode($customer['zipcode']);
        }
        if ($paid && !$quote->pickup) {
            foreach (['name' => 'o nome do cliente', 'zipcode' => 'o CEP', 'street' => 'a rua', 'number' => 'o número do endereço', 'district' => 'o bairro', 'city' => 'a cidade'] as $field => $label) {
                if ($customer[$field] === '') {
                    throw new ShopException("Falta {$label} para entregar este pedido.");
                }
            }
        }
        if ($paid && $customer['name'] === '') {
            $customer['name'] = 'Cliente do balcão';
        }
        return $customer;
    }

    private static function account(array $data): int
    {
        $id = (int)($data['account'] ?? 0);
        return $id > 0 && Db::value("SELECT 1 FROM users WHERE id=:id AND status<>'trash'", ['id' => $id]) ? $id : 0;
    }

    /** @return array<int,int> */
    private static function quantities(array $data): array
    {
        $wanted = [];
        foreach (is_array($data['items'] ?? null) ? array_slice($data['items'], 0, 100, true) : [] as $id => $quantity) {
            $quantity = is_scalar($quantity) ? min(self::MAX_PIECES, (int)$quantity) : 0;
            if ((int)$id > 0 && $quantity > 0) {
                $wanted[(int)$id] = $quantity;
            }
        }
        if (!$wanted) {
            return [];
        }
        $known = array_map('intval', array_column(Db::all('SELECT id FROM shop_variants WHERE id IN (' . implode(',', array_keys($wanted)) . ')'), 'id'));
        return array_intersect_key($wanted, array_flip($known));
    }

    private static function text(array $data, string $key, int $limit): string
    {
        $value = $data[$key] ?? '';
        return is_scalar($value) ? mb_substr(trim(strip_tags((string)$value)), 0, $limit) : '';
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
