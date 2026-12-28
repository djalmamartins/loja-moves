<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Carrinho no banco, ligado ao navegador por um cookie aleatório. O banco guarda só o hash. */
final class Cart
{
    private const COOKIE = 'cart';
    private const DAYS = 30;
    public const MAX_PER_ITEM = 20;

    private function __construct(private ?object $row)
    {
    }

    public static function current(): self
    {
        $token = (string)($_COOKIE[self::COOKIE] ?? '');
        $row = preg_match('/^[a-f0-9]{64}$/', $token)
            ? Db::one('SELECT * FROM shop_carts WHERE token_hash=:t', ['t' => hash('sha256', $token)])
            : null;
        return new self($row);
    }

    /** Resumo de uma unidade fora do carrinho, para simular o frete na página do produto. */
    public static function preview(int $variantId): object
    {
        $item = Db::one("SELECT v.*, 1 quantity FROM " . Campaigns::offers() . " v JOIN shop_products p ON p.id=v.product_id AND p.status='active' WHERE v.id=:v AND v.active=1", ['v' => $variantId]);
        return (object)['items' => $item ? [$item] : [], 'total' => $item ? Money::cents($item->price) : 0, 'coupon' => null, 'gift' => null];
    }

    public function id(): ?int
    {
        return $this->row ? (int)$this->row->id : null;
    }

    public function zipcode(): ?string
    {
        return $this->row->zipcode ?? null;
    }

    public function add(int $variantId, int $quantity): void
    {
        $this->persist();
        $current = (int)Db::value('SELECT quantity FROM shop_cart_items WHERE cart_id=:c AND variant_id=:v', ['c' => $this->id(), 'v' => $variantId]);
        $this->set($variantId, $current + max(1, $quantity));
    }

    public function set(int $variantId, int $quantity): void
    {
        $this->persist();
        if ($quantity <= 0) {
            Db::run('DELETE FROM shop_cart_items WHERE cart_id=:c AND variant_id=:v', ['c' => $this->id(), 'v' => $variantId]);
            return;
        }
        $variant = Db::one(
            "SELECT v.stock-v.reserved available FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.id=:v AND v.active=1 AND p.status='active'",
            ['v' => $variantId]
        );
        if (!$variant || $variant->available < 1) {
            throw new ShopException('Este item está sem estoque.');
        }
        $limit = min(self::MAX_PER_ITEM, (int)$variant->available);
        Db::run(
            'INSERT INTO shop_cart_items (cart_id, variant_id, quantity) VALUES (:c, :v, :q) ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)',
            ['c' => $this->id(), 'v' => $variantId, 'q' => min($quantity, $limit)]
        );
        if ($quantity > $limit) {
            throw new ShopException("Temos {$limit} unidade(s) disponível(is) deste item. Ajustamos o carrinho.");
        }
    }

    public function applyCoupon(?string $code): void
    {
        $this->persist();
        if ($code !== null) {
            Coupons::check($code, $this->subtotal(), null);
        }
        Db::update('shop_carts', $this->id(), ['coupon_code' => $code]);
        $this->row->coupon_code = $code;
    }

    /** Põe uma unidade de cada variação. Se faltar uma, nenhuma entra. @param array<int,string> $names variação => nome do produto */
    public function addTogether(array $names): void
    {
        $this->persist();
        Db::transaction(function () use ($names): void {
            foreach ($names as $variantId => $name) {
                try {
                    $this->add($variantId, 1);
                } catch (ShopException) {
                    throw new ShopException("Não temos mais uma unidade de {$name} nesta opção.");
                }
            }
        });
    }

    public function email(): ?string
    {
        return $this->row->email ?? null;
    }

    /** Guarda para quem mandar o lembrete se a compra parar no meio. Carrinho vazio não precisa de contato. */
    public function rememberEmail(string $email): void
    {
        if ($this->row && $this->row->email !== $email && $this->count()) {
            Db::update('shop_carts', $this->id(), ['email' => $email]);
            $this->row->email = $email;
        }
    }

    /** Traz para este navegador os itens de um carrinho lembrado por e-mail. O que esgotou fica de fora. */
    public function recover(int $fromId): void
    {
        $this->persist();
        if ($this->id() !== $fromId) {
            foreach (Db::all('SELECT variant_id, quantity FROM shop_cart_items WHERE cart_id=:c ORDER BY added_at', ['c' => $fromId]) as $item) {
                $current = (int)Db::value('SELECT quantity FROM shop_cart_items WHERE cart_id=:c AND variant_id=:v', ['c' => $this->id(), 'v' => $item->variant_id]);
                try {
                    $this->set((int)$item->variant_id, max($current, (int)$item->quantity));
                } catch (ShopException) {
                    continue;
                }
            }
        }
        Db::update('shop_carts', $this->id(), ['recovered' => 1]);
        $this->row->recovered = 1;
    }

    public function recovered(): bool
    {
        return (bool)($this->row->recovered ?? false);
    }

    public function rememberZipcode(string $zipcode): void
    {
        $this->persist();
        Db::update('shop_carts', $this->id(), ['zipcode' => $zipcode]);
        $this->row->zipcode = $zipcode;
    }

    /** @return list<object> itens com preço atual; "sellable" indica se ainda dá para comprar a quantidade pedida */
    public function items(): array
    {
        if (!$this->row) {
            return [];
        }
        $items = Db::all(
            "SELECT ci.variant_id, ci.quantity, v.sku, v.options_json, v.price, v.weight_g, v.length_cm, v.width_cm, v.height_cm,
                    GREATEST(CAST(v.stock AS SIGNED)-v.reserved,0) available, v.active, p.id product_id, p.name, p.slug, p.status,
                    (SELECT path FROM shop_product_images i WHERE i.product_id=p.id
                     ORDER BY (i.option_value IS NOT NULL AND JSON_SEARCH(v.options_json, 'one', i.option_value) IS NOT NULL) DESC, position, id LIMIT 1) image
             FROM shop_cart_items ci JOIN " . Campaigns::offers() . " v ON v.id=ci.variant_id JOIN shop_products p ON p.id=v.product_id
             WHERE ci.cart_id=:c ORDER BY ci.added_at, ci.variant_id",
            ['c' => $this->id()]
        );
        foreach ($items as $item) {
            $item->unit = Money::cents($item->price);
            $item->total = $item->unit * (int)$item->quantity;
            $item->options_label = Catalog::optionsLabel($item->options_json);
            $item->sellable = $item->active && $item->status === 'active' && $item->available >= $item->quantity;
        }
        return $items;
    }

    public function subtotal(): int
    {
        return array_sum(array_map(static fn(object $item): int => $item->total, $this->items()));
    }

    public function count(): int
    {
        return $this->row ? (int)Db::value('SELECT COALESCE(SUM(quantity),0) FROM shop_cart_items WHERE cart_id=:c', ['c' => $this->id()]) : 0;
    }

    /** Totais sem frete. A promoção automática vem antes, e o cupom vale sobre o que sobra. O cupom que deixou de valer é retirado e o motivo volta em "notice". */
    public function summary(): object
    {
        $items = $this->items();
        $subtotal = array_sum(array_map(static fn(object $item): int => $item->total, $items));
        $coupon = null;
        $notice = null;
        if ($code = $this->row->coupon_code ?? null) {
            try {
                $coupon = Coupons::check($code, $subtotal, null);
            } catch (ShopException $exception) {
                $notice = $exception->getMessage();
                Db::update('shop_carts', $this->id(), ['coupon_code' => null]);
                $this->row->coupon_code = null;
            }
        }
        $promo = Promotions::best($items);
        $byCoupon = $coupon ? Coupons::discount($coupon, $subtotal - $promo['discount']) : 0;
        $total = $subtotal - $promo['discount'] - $byCoupon;
        $gifts = Gifts::match($items, $total);
        return (object)[
            'items' => $items,
            'count' => array_sum(array_map(static fn(object $item): int => (int)$item->quantity, $items)),
            'subtotal' => $subtotal,
            'discount' => $promo['discount'] + $byCoupon,
            'total' => $total,
            'coupon' => $coupon,
            'coupon_discount' => $byCoupon,
            'promo' => (object)$promo,
            'hint' => Promotions::hint($items, $promo['discount']),
            'gift' => $gifts['gift'],
            'gift_hint' => $gifts['hint'],
            'pix_offer' => Pricing::pixDiscount($total),
            'notice' => $notice,
            'sellable' => $items !== [] && !in_array(false, array_map(static fn(object $item): bool => (bool)$item->sellable, $items), true),
        ];
    }

    public function clear(): void
    {
        if ($this->row) {
            Db::run('DELETE FROM shop_cart_items WHERE cart_id=:c', ['c' => $this->id()]);
            Db::update('shop_carts', $this->id(), ['coupon_code' => null, 'email' => null, 'recover_hash' => null, 'recovered' => 0]);
        }
    }

    private function persist(): void
    {
        if ($this->row) {
            Db::run('UPDATE shop_carts SET updated_at=NOW() WHERE id=:id', ['id' => $this->id()]);
            return;
        }
        $token = bin2hex(random_bytes(32));
        $id = Db::insert('shop_carts', ['token_hash' => hash('sha256', $token)]);
        $this->row = Db::one('SELECT * FROM shop_carts WHERE id=:id', ['id' => $id]);
        $_COOKIE[self::COOKIE] = $token;
        if (!headers_sent()) {
            setcookie(self::COOKIE, $token, [
                'expires' => time() + self::DAYS * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
                'secure' => str_starts_with(url(), 'https://'),
            ]);
        }
    }
}
