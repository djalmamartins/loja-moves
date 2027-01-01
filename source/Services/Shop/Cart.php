<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Models\Auth;

/** Carrinho no banco, ligado ao navegador por um cookie aleatório. O banco guarda só o hash. */
final class Cart
{
    private const COOKIE = 'cart';
    private const DAYS = 30;
    public const MAX_PER_ITEM = 20;
    public const MAX_WHOLESALE = 999;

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

    /**
     * Carrinho de uma venda montada pela equipe, sem cookie nem navegador.
     *
     * @param array<int,int> $quantities variação => quantidade
     */
    public static function draft(array $quantities): self
    {
        $id = Db::insert('shop_carts', ['token_hash' => hash('sha256', random_bytes(32))]);
        foreach ($quantities as $variantId => $quantity) {
            Db::insert('shop_cart_items', ['cart_id' => $id, 'variant_id' => $variantId, 'quantity' => $quantity]);
        }
        return self::open($id);
    }

    public static function open(int $id): self
    {
        return new self(Db::one('SELECT * FROM shop_carts WHERE id=:id', ['id' => $id]) ?? throw new ShopException('Este pedido não existe mais.'));
    }

    public function discard(): void
    {
        Db::run('DELETE FROM shop_carts WHERE id=:id', ['id' => $this->id()]);
        $this->row = null;
    }

    /** Valor dos produtos combinado com o cliente, em centavos. Se os preços subirem, a diferença vira desconto. */
    public function agree(?int $products): void
    {
        $value = $products === null ? null : Money::decimal($products);
        Db::update('shop_carts', $this->id(), ['agreed_total' => $value]);
        $this->row->agreed_total = $value;
    }

    /** Reserva as peças deste carrinho antes de existir pedido. Exige transação aberta. */
    public function hold(): void
    {
        if (empty($this->row->held)) {
            Stock::reserve($this->quantities());
            $this->mark(1);
        }
    }

    /** Devolve a reserva feita por hold(). Exige transação aberta e o carrinho travado, para não devolver duas vezes. */
    public function unhold(): void
    {
        if (Db::value('SELECT held FROM shop_carts WHERE id=:id FOR UPDATE', ['id' => $this->id()])) {
            Stock::release($this->quantities());
        }
        $this->mark(0);
    }

    private function mark(int $held): void
    {
        Db::update('shop_carts', $this->id(), ['held' => $held]);
        $this->row->held = $held;
    }

    /** @return array<int,int> */
    private function quantities(): array
    {
        return array_map('intval', array_column(Db::all('SELECT variant_id, quantity FROM shop_cart_items WHERE cart_id=:c', ['c' => $this->id()]), 'quantity', 'variant_id'));
    }

    /** Resumo de uma unidade fora do carrinho, para simular o frete na página do produto. */
    public static function preview(int $variantId): object
    {
        $item = Db::one("SELECT v.*, 1 quantity FROM " . Campaigns::offers() . " v JOIN shop_products p ON p.id=v.product_id AND p.status='active' WHERE v.id=:v AND v.active=1", ['v' => $variantId]);
        $price = $item ? Money::cents($item->price) : 0;
        return (object)['items' => $item ? [$item] : [], 'total' => $price, 'reached' => $item && !Exclusions::has((int)$item->product_id) ? $price : 0, 'coupon' => null, 'gifts' => []];
    }

    public static function limit(): int
    {
        return Wholesale::active() ? self::MAX_WHOLESALE : self::MAX_PER_ITEM;
    }

    public function id(): ?int
    {
        return $this->row ? (int)$this->row->id : null;
    }

    public function zipcode(): ?string
    {
        return $this->row->zipcode ?? null;
    }

    public function add(int $variantId, int $quantity, bool $inSet = false): void
    {
        $this->persist();
        $current = (int)Db::value('SELECT quantity FROM shop_cart_items WHERE cart_id=:c AND variant_id=:v', ['c' => $this->id(), 'v' => $variantId]);
        $this->set($variantId, $current + max(1, $quantity), $inSet);
    }

    /** Peça vendida só no conjunto entra com $inSet, junto das outras. Depois a quantidade dela muda como a de qualquer item. */
    public function set(int $variantId, int $quantity, bool $inSet = false): void
    {
        if ($quantity > 0 && Wholesale::hidden()) {
            throw new ShopException('Entre com sua conta de revendedor para comprar.');
        }
        $this->persist();
        if ($quantity <= 0) {
            Db::run('DELETE FROM shop_cart_items WHERE cart_id=:c AND variant_id=:v', ['c' => $this->id(), 'v' => $variantId]);
            return;
        }
        $variant = Db::one(
            "SELECT v.stock-v.reserved available, p.status FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.id=:v AND v.active=1 AND p.status IN ('active','set')",
            ['v' => $variantId]
        );
        if ($variant && $variant->status === 'set' && !$inSet && !Db::value('SELECT 1 FROM shop_cart_items WHERE cart_id=:c AND variant_id=:v', ['c' => $this->id(), 'v' => $variantId])) {
            throw new ShopException('Esta peça só é vendida no conjunto.');
        }
        if (!$variant || $variant->available < 1) {
            throw new ShopException('Este item está sem estoque.');
        }
        $limit = min(self::limit(), (int)$variant->available);
        Db::run(
            'INSERT INTO shop_cart_items (cart_id, variant_id, quantity) VALUES (:c, :v, :q) ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)',
            ['c' => $this->id(), 'v' => $variantId, 'q' => min($quantity, $limit)]
        );
        if ($quantity > $limit) {
            throw new ShopException($limit < (int)$variant->available ? "Cada pedido leva até {$limit} unidades deste item. Ajustamos o carrinho." : "Temos {$limit} unidade(s) disponível(is) deste item. Ajustamos o carrinho.");
        }
    }

    public function applyCoupon(?string $code): void
    {
        $this->persist();
        if ($code !== null) {
            if (Wholesale::active()) {
                throw new ShopException('Os cupons não valem para compras no atacado.');
            }
            $this->coupon($code, $this->items());
        }
        Db::update('shop_carts', $this->id(), ['coupon_code' => $code]);
        $this->row->coupon_code = $code;
    }

    /**
     * Põe uma unidade de cada variação. Se faltar uma, nenhuma entra e nada sai.
     *
     * @param list<array{0:int,1:string}> $pieces variação e nome do produto
     * @param list<int> $replace variações que perdem uma unidade para estas entrarem no lugar
     */
    public function addTogether(array $pieces, array $replace = []): void
    {
        $this->persist();
        Db::transaction(function () use ($pieces, $replace): void {
            foreach ($replace as $variantId) {
                $row = ['c' => $this->id(), 'v' => $variantId];
                Db::run('DELETE FROM shop_cart_items WHERE cart_id=:c AND variant_id=:v AND quantity<=1', $row);
                Db::run('UPDATE shop_cart_items SET quantity=quantity-1 WHERE cart_id=:c AND variant_id=:v', $row);
            }
            foreach ($pieces as [$variantId, $name]) {
                try {
                    $this->add($variantId, 1, true);
                } catch (ShopException) {
                    throw new ShopException("Não temos mais uma unidade de {$name} nesta opção.");
                }
            }
        });
    }

    /** O cupom só enxerga o que participa das promoções. @param list<object> $items */
    private function coupon(string $code, array $items): object
    {
        $open = Exclusions::open($items);
        if ($items && !$open) {
            throw new ShopException('Os itens do carrinho não participam de promoções, então o cupom não vale nesta compra.');
        }
        return Coupons::check($code, array_sum(array_column($open, 'total')), null);
    }

    public function couponCode(): ?string
    {
        return $this->row->coupon_code ?? null;
    }

    public function useCredit(bool $use): void
    {
        $this->persist();
        Db::update('shop_carts', $this->id(), ['use_credit' => $use ? 1 : 0]);
        $this->row->use_credit = $use ? 1 : 0;
    }

    /** @return string número do fim do código, para a mensagem */
    public function addVoucher(string $code): string
    {
        $userId = (int)(Auth::user()->id ?? 0) ?: null;
        $voucher = Vouchers::redeem($code, $userId);
        $this->persist();
        if (count($this->vouchers()) >= Vouchers::PER_CART) {
            throw new ShopException('Cada compra leva até ' . Vouchers::PER_CART . ' vales.');
        }
        Db::run('INSERT IGNORE INTO shop_cart_vouchers (cart_id, credit_id) VALUES (:c, :v)', ['c' => $this->id(), 'v' => $voucher->credit_id]);
        return $voucher->code_end;
    }

    public function removeVoucher(int $creditId): void
    {
        Db::run('DELETE FROM shop_cart_vouchers WHERE cart_id=:c AND credit_id=:v', ['c' => $this->id() ?? 0, 'v' => $creditId]);
    }

    /** Algum vale já foi digitado, mesmo antes de ter produto no carrinho. */
    public function hasVoucher(): bool
    {
        return (bool)$this->vouchers();
    }

    /** @return list<object{id:int,end:string,left:int,why:?string}> vales digitados; "why" diz por que um deles não vale mais */
    private function vouchers(): array
    {
        $list = [];
        $userId = (int)(Auth::user()->id ?? 0) ?: null;
        foreach ($this->row ? Db::all('SELECT v.id FROM shop_cart_vouchers k JOIN shop_vouchers v ON v.credit_id=k.credit_id WHERE k.cart_id=:c ORDER BY v.id', ['c' => $this->id()]) : [] as $row) {
            $voucher = Vouchers::find((int)$row->id);
            $list[] = (object)['id' => (int)$voucher->credit_id, 'end' => $voucher->code_end, 'left' => Vouchers::left($voucher), 'why' => Vouchers::refusal($voucher, $userId)];
        }
        return $list;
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

    public function phone(): ?string
    {
        return $this->row->phone ?? null;
    }

    /** Só para quem aceitou o lembrete pelo WhatsApp. */
    public function rememberPhone(?string $phone): void
    {
        if ($this->row && $this->row->phone !== $phone) {
            Db::update('shop_carts', $this->id(), ['phone' => $phone]);
            $this->row->phone = $phone;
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
                    $this->set((int)$item->variant_id, max($current, (int)$item->quantity), true);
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

    /** @return list<object> itens com preço atual; "sellable" indica se ainda dá para comprar a quantidade pedida; "loose", a peça de conjunto que está sem as outras; "promo", se participa das promoções */
    public function items(): array
    {
        if (!$this->row || Wholesale::hidden()) {
            return [];
        }
        $items = Db::all(
            "SELECT ci.variant_id, ci.quantity, v.sku, v.options_json, v.price, v.weight_g, v.length_cm, v.width_cm, v.height_cm,
                    GREATEST(CAST(v.stock AS SIGNED)-v.reserved,0) available, v.active, p.id product_id, p.name, p.slug, p.status,
                    (SELECT path FROM shop_product_images i WHERE i.product_id=p.id
                     ORDER BY (i.option_value IS NOT NULL AND JSON_SEARCH(v.options_json, 'one', i.option_value) IS NOT NULL) DESC, position, id LIMIT 1) image,
                    (SELECT g.path FROM shop_bundle_items m JOIN shop_bundle_images g ON g.bundle_id=m.bundle_id WHERE m.product_id=p.id
                     ORDER BY (g.option_value IS NOT NULL AND JSON_SEARCH(v.options_json, 'one', g.option_value) IS NOT NULL) DESC, g.position, g.id LIMIT 1) set_image
             FROM shop_cart_items ci JOIN " . Campaigns::offers() . " v ON v.id=ci.variant_id JOIN shop_products p ON p.id=v.product_id
             WHERE ci.cart_id=:c ORDER BY ci.added_at, ci.variant_id",
            ['c' => $this->id()]
        );
        $loose = Promotions::loose($items);
        $out = $items ? Exclusions::products() : [];
        foreach ($items as $item) {
            // A reserva deste carrinho é dele: as peças continuam livres para quem tem o link.
            $item->available += empty($this->row->held) ? 0 : (int)$item->quantity;
            $item->loose = array_key_exists((int)$item->variant_id, $loose);
            $item->set = $loose[(int)$item->variant_id] ?? null;
            $item->image ??= $item->set_image; // parte cadastrada só com a foto do conjunto
            $item->promo = !isset($out[(int)$item->product_id]);
            $item->unit = Money::cents($item->price);
            $item->total = $item->unit * (int)$item->quantity;
            $item->options_label = Catalog::optionsLabel($item->options_json);
            $item->sellable = $item->active && in_array($item->status, ['active', 'set'], true) && !$item->loose && $item->available >= $item->quantity;
        }
        return $items;
    }

    public function subtotal(): int
    {
        return array_sum(array_map(static fn(object $item): int => $item->total, $this->items()));
    }

    public function count(): int
    {
        return $this->row && !Wholesale::hidden() ? (int)Db::value('SELECT COALESCE(SUM(quantity),0) FROM shop_cart_items WHERE cart_id=:c', ['c' => $this->id()]) : 0;
    }

    /** Totais sem frete. A promoção automática vem antes, e o cupom vale sobre o que sobra. O cupom que deixou de valer é retirado e o motivo volta em "notice". */
    public function summary(): object
    {
        $items = $this->items();
        $subtotal = array_sum(array_map(static fn(object $item): int => $item->total, $items));
        $coupon = null;
        $notice = null;
        // Preço de atacado já é o desconto: promoções, cupom, brinde e cashback são do varejo.
        $wholesale = Wholesale::active();
        if (!$wholesale && $code = $this->row->coupon_code ?? null) {
            try {
                $coupon = $this->coupon($code, $items);
            } catch (ShopException $exception) {
                $notice = $exception->getMessage();
                Db::update('shop_carts', $this->id(), ['coupon_code' => null]);
                $this->row->coupon_code = null;
            }
        }
        $promo = $wholesale ? ['discount' => 0, 'label' => null, 'tier' => null, 'sets' => []] : Promotions::best($items);
        foreach ($items as $item) {
            // Peça de conjunto que esgotou: o link reabre o conjunto com o resto marcado, para trocar só ela.
            $set = $item->available < 1 ? array_values(array_filter($promo['sets'], static fn(array $s): bool => in_array((int)$item->variant_id, array_column($s['pieces'], 'variant'), true)))[0] ?? null : null;
            $item->swap = $set && Bundles::find($set['slug']) ? "/kit/{$set['slug']}?trocar=" . implode(',', array_column($set['pieces'], 'variant')) : '';
        }
        $open = array_sum(array_column(Exclusions::open($items), 'total')); // o que participa das promoções
        $byCoupon = $coupon ? Coupons::discount($coupon, $open - $promo['discount']) : 0;
        $total = $subtotal - $promo['discount'] - $byCoupon;
        $share = $total > 0 ? ($open - $promo['discount'] - $byCoupon) / $total : 1.0;
        $manual = isset($this->row->agreed_total) ? max(0, $total - Money::cents($this->row->agreed_total)) : 0;
        // As metas contam o que sobra de conjuntos e cupom. O desconto progressivo é ele mesmo uma meta: ganhar uma não tira a outra.
        $reached = $open - $byCoupon - ($promo['tier'] ? 0 : $promo['discount']) - (int)round($manual * $share);
        $freeByCoupon = ($coupon->type ?? '') === 'free_shipping';
        $gifts = $wholesale ? ['gifts' => [], 'goals' => []] : Gifts::match($items, $reached, ($coupon->type ?? '') === 'gift' ? (int)$coupon->gift_variant_id : null);
        if (($coupon->type ?? '') === 'gift' && $items && !Coupons::hasGift($coupon, $gifts['gifts'])) {
            $notice = 'O brinde do seu cupom está sem estoque agora. Fale com a gente antes de fechar a compra para não perder o brinde.';
        }
        $goals = Goals::sort([...($freeByCoupon ? [] : Freight::goals($reached)), ...($wholesale ? [] : Promotions::goals($open, $promo)), ...$gifts['goals']]);
        $blocks = PurchaseRules::blocks($items, $total);
        $total -= $manual;
        $vouchers = [];
        foreach ($items ? $this->vouchers() : [] as $typed) {
            if ($typed->why === null) {
                $vouchers[] = $typed;
                continue;
            }
            $this->removeVoucher($typed->id);
            $notice ??= "Vale final {$typed->end}: {$typed->why}";
        }
        $userId = (int)(Auth::user()->id ?? 0);
        $typed = array_column($vouchers, 'id');
        $mine = $items ? Credits::vouchers($userId, $typed) : 0;
        $cashback = $items ? Credits::balance($userId) - Credits::vouchers($userId) : 0;
        $uses = !empty($this->row->use_credit);
        // O cashback é desconto e só paga produtos. O vale é dinheiro: paga o que falta deles e, com o que sobra, a entrega.
        $byCashback = $uses ? min($cashback, $total) : 0;
        $funds = array_sum(array_column($vouchers, 'left')) + ($uses ? $mine : 0);
        $byVoucher = min($funds, $total - $byCashback);
        $credit = $byCashback + $byVoucher;
        $total -= $credit;
        return (object)[
            'items' => $items,
            'count' => array_sum(array_map(static fn(object $item): int => (int)$item->quantity, $items)),
            'subtotal' => $subtotal,
            'discount' => $promo['discount'] + $byCoupon + $manual + $credit,
            'total' => $total,
            'reached' => $reached,
            'share' => $share,
            'coupon' => $coupon,
            'coupon_discount' => $byCoupon,
            'manual' => $manual,
            'held' => !empty($this->row->held),
            'promo' => (object)$promo,
            'credit' => $credit,
            'credit_balance' => $cashback + $mine,
            'by_account' => $uses,
            'vouchers' => $vouchers,
            'voucher' => $byVoucher,
            'cover' => $funds - $byVoucher, // vale que sobra para a entrega
            'cashback' => Credits::earning((int)round(($total + $byVoucher) * $share)),
            'wholesale' => $wholesale,
            'blocks' => $blocks,
            'hint' => $wholesale ? null : Promotions::hint($items, $promo['discount']),
            'gifts' => $gifts['gifts'],
            'goals' => $items ? $goals : [],
            'pix_offer' => Pricing::pixDiscount($total, Store::enabled(Exclusions::PIX) ? (int)round($total * $share) : null),
            'notice' => $notice,
            'sellable' => $items !== [] && !$blocks && !in_array(false, array_map(static fn(object $item): bool => (bool)$item->sellable, $items), true),
        ];
    }

    public function clear(): void
    {
        if ($this->row) {
            Db::run('DELETE FROM shop_cart_items WHERE cart_id=:c', ['c' => $this->id()]);
            Db::run('DELETE FROM shop_cart_vouchers WHERE cart_id=:c', ['c' => $this->id()]);
            Db::update('shop_carts', $this->id(), ['coupon_code' => null, 'email' => null, 'phone' => null, 'recover_hash' => null, 'recovered' => 0, 'use_credit' => 0, 'agreed_total' => null, 'held' => 0]);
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
