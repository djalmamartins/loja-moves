<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Support\AppLogger;

/**
 * Trocas e devoluções pedidas pelo cliente na página do pedido.
 *
 * O cliente pede, a loja aprova e manda o código de postagem, a peça volta e a loja conclui com troca, vale ou dinheiro.
 * Nada aqui paga nem compra etiqueta: o código é digitado e o dinheiro devolvido é registrado por quem devolveu.
 * O vale entra no mesmo saldo do cashback (ver Credits), e a conta de cada peça está em ReturnMath.
 */
final class Returns
{
    public const REASONS = ['regret' => 'Desisti da compra', 'size' => 'Quero outro tamanho ou cor', 'defect' => 'Veio com defeito', 'wrong' => 'Veio diferente do que pedi'];
    public const RESOLUTIONS = ['exchange' => 'Trocar a peça', 'credit' => 'Vale na loja', 'refund' => 'Dinheiro de volta'];
    public const LABELS = ['requested' => 'Pedida', 'approved' => 'Aprovada', 'posted' => 'A caminho da loja', 'received' => 'Chegou na loja', 'done' => 'Concluída', 'refused' => 'Recusada', 'cancelled' => 'Cancelada'];
    public const OPEN = ['requested', 'approved', 'posted', 'received'];

    /** Como o lojista devolveu o dinheiro. */
    public const PAID_BY = ['pix' => 'Pix', 'estorno' => 'Estorno no meio de pagamento', 'transferencia' => 'Transferência', 'dinheiro' => 'Dinheiro'];

    public const PHOTOS = 4;
    private const PHOTO_BYTES = 12582912;
    private const PHOTO_SIDE = 1600;

    /** Situações que ainda prendem as peças do pedido. */
    private const ALIVE = "r.status NOT IN ('refused','cancelled')";

    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM shop_returns WHERE id=:id', ['id' => $id]);
    }

    /** @return list<object> da mais nova para a mais antiga */
    public static function of(int $orderId): array
    {
        return Db::all('SELECT * FROM shop_returns WHERE order_id=:o ORDER BY id DESC', ['o' => $orderId]);
    }

    /** @return list<object> peças com nome, opção e foto do pedido */
    public static function items(int $returnId): array
    {
        return Db::all('SELECT t.*, i.name, i.sku, i.options_label, i.image, i.gift, i.variant_id FROM shop_return_items t JOIN shop_order_items i ON i.id=t.order_item_id WHERE t.return_id=:r ORDER BY i.gift, i.id', ['r' => $returnId]);
    }

    /** @return list<int> */
    public static function photos(int $returnId): array
    {
        return array_map('intval', array_column(Db::all('SELECT id FROM shop_return_photos WHERE return_id=:r ORDER BY id', ['r' => $returnId]), 'id'));
    }

    /** Mostra uma foto. False quando ela não é desta devolução. */
    public static function sendPhoto(int $returnId, int $photoId): bool
    {
        $content = Db::value('SELECT content FROM shop_return_photos WHERE id=:p AND return_id=:r', ['p' => $photoId, 'r' => $returnId]);
        if ($content === null) {
            return false;
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $content;
        return true;
    }

    /** Dinheiro que sai do caixa ou entra no vale: peças, frete da ida e o acerto da loja. */
    public static function total(object $return): int
    {
        return Money::cents($return->money) + Money::cents($return->shipping) + Money::cents($return->adjustment);
    }

    public static function unsent(object $order): bool
    {
        return $order->voucher || in_array($order->status, ['paid', 'processing'], true); // vale-presente não tem peça para voltar
    }

    /** Por que este pedido não aceita pedido de troca. Null quando aceita. */
    public static function blocked(object $order): ?string
    {
        if (!in_array($order->channel, Channels::OWN, true)) {
            return 'Esta compra foi feita em outro site. Peça a troca por lá.';
        }
        if (!in_array($order->status, ['paid', 'processing', 'shipped', 'delivered'], true)) {
            return 'Este pedido não tem peças para devolver.';
        }
        if ($why = Vouchers::refundBlock($order)) {
            return $order->status === 'delivered' ? 'Este vale já foi usado. Para receber de volta o que sobrou, fale com a gente.' : $why;
        }
        if (self::unsent($order) && self::of((int)$order->id) && array_filter(self::of((int)$order->id), static fn(object $r): bool => in_array($r->status, self::OPEN, true))) {
            return 'Seu pedido de desistência já está com a loja.';
        }
        if (!self::left($order)) {
            return 'Todas as peças deste pedido já estão em uma troca ou devolução.';
        }
        return self::reasons($order) ? null : 'O prazo para pedir pelo site terminou. Se apareceu um defeito que não dava para ver antes, fale com a gente.';
    }

    /** @return array<string,string> motivos que ainda estão no prazo */
    public static function reasons(object $order): array
    {
        $open = [
            'regret' => self::protects($order),
            'size' => !self::unsent($order) && ReturnRules::open($order, ReturnRules::sizeDays()),
            'defect' => !self::unsent($order) && ReturnRules::open($order, ReturnRules::defectDays()),
            'wrong' => !self::unsent($order) && ReturnRules::open($order, ReturnRules::defectDays()),
        ];
        return array_filter(self::REASONS, static fn(string $reason): bool => $open[$reason], ARRAY_FILTER_USE_KEY);
    }

    /** Dentro do prazo de arrependimento, o cliente tem direito ao dinheiro e ao frete da ida, seja qual for o motivo marcado. Revenda não é consumo, e a venda no balcão não é compra à distância. */
    private static function protects(object $order): bool
    {
        return !$order->wholesale && $order->sale_origin !== 'balcao' && ReturnRules::open($order, ReturnRules::regretDays());
    }

    /** @return array<string,string> o que pode ser escolhido para o motivo */
    public static function resolutions(object $order, string $reason): array
    {
        if (self::unsent($order)) {
            return ['refund' => self::RESOLUTIONS['refund']];
        }
        // Fora do arrependimento, trocar o tamanho é uma cortesia da loja, e o dinheiro não entra nela.
        $list = $reason === 'size' && !self::protects($order) ? array_diff_key(self::RESOLUTIONS, ['refund' => 1]) : self::RESOLUTIONS;
        return $order->wholesale ? array_diff_key($list, ['credit' => 1]) : $list;
    }

    /** @return array<int,int> item do pedido => unidades que ainda podem entrar numa devolução, sem os brindes */
    public static function left(object $order): array
    {
        $taken = self::taken((int)$order->id);
        $left = [];
        foreach (Orders::items((int)$order->id) as $item) {
            $free = (int)$item->quantity - ($taken[(int)$item->id] ?? 0);
            if ($free > 0 && !$item->gift) {
                $left[(int)$item->id] = $free;
            }
        }
        return $left;
    }

    /** @return array<int,int> unidades presas em devoluções que valem. Com $before, só as anteriores a ela. */
    private static function taken(int $orderId, ?int $before = null, string $only = ''): array
    {
        $rows = Db::all('SELECT t.order_item_id item, SUM(t.quantity) total FROM shop_return_items t JOIN shop_returns r ON r.id=t.return_id WHERE r.order_id=:o AND ' . self::ALIVE . ($before ? ' AND r.id<:b' : '') . $only . ' GROUP BY t.order_item_id', ['o' => $orderId] + ($before ? ['b' => $before] : []));
        return array_map('intval', array_column($rows, 'total', 'item'));
    }

    /**
     * Opções para trocar: o mesmo produto em outra variação de mesmo preço e com estoque. Com defeito ou erro, a mesma opção também serve.
     *
     * @return array<int,string> variação => opções escritas
     */
    public static function swaps(object $item, bool $same): array
    {
        if (!$item->product_id) {
            return [];
        }
        $variants = Db::all("SELECT v.id, v.options_json, v.price, v.stock-v.reserved available FROM shop_variants v JOIN shop_products p ON p.id=v.product_id AND p.status IN ('active','set') WHERE v.product_id=:p AND v.active=1 ORDER BY v.position, v.id", ['p' => $item->product_id]);
        $price = null;
        foreach ($variants as $variant) {
            if ((int)$variant->id === (int)$item->variant_id) {
                $price = $variant->price;
            }
        }
        $price ??= $item->unit_price;
        $list = [];
        foreach ($variants as $variant) {
            if ($variant->available > 0 && Money::cents($variant->price) === Money::cents($price) && ($same || (int)$variant->id !== (int)$item->variant_id)) {
                $list[(int)$variant->id] = Catalog::optionsLabel($variant->options_json) ?: 'A mesma peça';
            }
        }
        return $list;
    }

    /**
     * A conta de uma devolução, sem gravar nada.
     *
     * @param array<int,int> $pieces item do pedido => unidades
     * @param ?object $own devolução já gravada que está sendo refeita
     * @return object{lines:list<object>,money:int,credit:int,shipping:int,cashback:int,protected:bool,freight_by:string,unsent:bool}
     */
    public static function quote(object $order, string $reason, string $resolution, array $pieces, ?object $own = null): object
    {
        $id = (int)$order->id;
        $items = array_column(Orders::items($id), null, 'id');
        $units = ReturnMath::units($order, array_values($items));
        $own ? $own = (int)$own->id : null;
        $before = self::taken($id, $own);
        $others = Db::all('SELECT t.order_item_id item, r.resolution, SUM(t.quantity) quantity, SUM(t.money) money, SUM(t.credit) credit FROM shop_return_items t JOIN shop_returns r ON r.id=t.return_id WHERE r.order_id=:o AND ' . self::ALIVE . ' AND r.id<>:own GROUP BY t.order_item_id, r.resolution', ['o' => $id, 'own' => $own ?? 0]);
        $lines = [];
        $gone = []; // unidades que deixam de ser do cliente, contando as outras devoluções
        foreach ($others as $other) {
            if ($other->resolution !== 'exchange') {
                $gone[(int)$other->item] = ($gone[(int)$other->item] ?? 0) + (int)$other->quantity;
            }
        }
        foreach ($pieces as $itemId => $quantity) {
            $mine = array_slice($units[$itemId], $before[$itemId] ?? 0, $quantity);
            $line = (object)['item' => $items[$itemId], 'quantity' => $quantity, 'price' => array_sum(array_column($mine, 'price')), 'money' => array_sum(array_column($mine, 'money')), 'credit' => array_sum(array_column($mine, 'credit'))];
            $rest = array_filter($others, static fn(object $o): bool => (int)$o->item === $itemId);
            if ($quantity + array_sum(array_column($rest, 'quantity')) === count($units[$itemId])) {
                // A última unidade leva o que falta, para a soma bater mesmo se uma devolução do meio foi cancelada.
                foreach (['money', 'credit'] as $part) {
                    $line->$part = array_sum(array_column($units[$itemId], $part)) - array_sum(array_map(static fn(object $o): int => Money::cents($o->$part), $rest));
                }
            }
            $lines[] = $line;
            $gone[$itemId] = ($gone[$itemId] ?? 0) + $quantity;
        }
        $unsent = self::unsent($order);
        $fault = in_array($reason, ['defect', 'wrong'], true);
        $returns = $resolution !== 'exchange';
        $kept = 0;
        $full = true;
        foreach ($items as $itemId => $item) {
            if (!$item->gift) {
                $stay = array_slice($units[$itemId], $gone[$itemId] ?? 0);
                $kept += array_sum(array_column($stay, 'base'));
                $full = $full && !$stay;
            }
        }
        foreach ($returns ? $items : [] as $itemId => $item) {
            if ($item->gift && empty($gone[$itemId]) && ($full || (!$fault && ($minimum = self::giftMinimum($order, $item)) !== null && $kept < $minimum))) {
                $lines[] = (object)['item' => $item, 'quantity' => (int)$item->quantity, 'price' => 0, 'money' => 0, 'credit' => 0];
            }
        }
        $protected = $own ? (bool)Db::value('SELECT protected FROM shop_returns WHERE id=:id', ['id' => $own]) : self::protects($order);
        $money = $returns ? array_sum(array_column($lines, 'money')) : 0;
        $shipping = $returns && $full && ($protected || $fault) ? Money::cents($order->shipping) - Money::cents($order->voucher_shipping) - Money::cents(Db::value('SELECT COALESCE(SUM(shipping),0) FROM shop_returns r WHERE order_id=:o AND ' . self::ALIVE . ' AND id<>:own', ['o' => $id, 'own' => $own ?? 0])) : 0;
        // A entrega paga com vale volta ao vale, uma vez só.
        $freight = $returns && $full && ($protected || $fault) ? Money::cents($order->voucher_shipping) - Money::cents(Db::value('SELECT COALESCE(SUM(r.credit-(SELECT COALESCE(SUM(t.credit),0) FROM shop_return_items t WHERE t.return_id=r.id)),0) FROM shop_returns r WHERE order_id=:o AND ' . self::ALIVE . ' AND id<>:own', ['o' => $id, 'own' => $own ?? 0])) : 0;
        $credit = Money::cents($order->credit_used);
        $paid = $credit ? Money::cents($order->voucher_products) / $credit : 0; // parte do saldo usado que era vale, e por isso gerou cashback
        return (object)[
            'lines' => $lines, 'money' => $money, 'credit' => $returns ? array_sum(array_column($lines, 'credit')) + max(0, $freight) : 0, 'shipping' => max(0, $shipping),
            'cashback' => Money::percent($returns ? array_sum(array_map(static fn(object $line): int => $line->item->promo ? $line->money + (int)round($line->credit * $paid) : 0, $lines)) : 0, (string)$order->cashback_percent), 'protected' => $protected, 'unsent' => $unsent,
            'freight_by' => $reason !== 'size' || ($protected && $returns) ? 'store' : ReturnRules::sizeFreight(),
        ];
    }

    /** O valor que dava direito ao brinde. Null quando não se sabe, e aí ele só volta se tudo voltar. */
    private static function giftMinimum(object $order, object $item): ?int
    {
        if ($item->gift_id) {
            $minimum = Db::value('SELECT minimum FROM shop_gifts WHERE id=:g', ['g' => $item->gift_id]);
            return $minimum === null ? null : Money::cents($minimum);
        }
        if ($order->coupon_code && Db::value("SELECT 1 FROM shop_coupons WHERE code=:c AND type='gift' AND gift_variant_id=:v", ['c' => $order->coupon_code, 'v' => $item->variant_id])) {
            return null;
        }
        $minimum = Db::value('SELECT MIN(minimum) FROM shop_gifts WHERE variant_id=:v', ['v' => $item->variant_id]);
        return $minimum === null ? null : Money::cents($minimum);
    }

    /**
     * Confere o que o cliente marcou.
     *
     * @return array{0:string,1:string,2:array<int,int>} motivo, solução e peças
     */
    public static function check(object $order, array $input): array
    {
        if ($why = self::blocked($order)) {
            throw new ShopException($why);
        }
        $reason = (string)($input['reason'] ?? '');
        $resolution = (string)($input['resolution'] ?? '');
        $left = self::left($order);
        if (self::unsent($order)) {
            [$reason, $resolution, $pieces] = ['regret', 'refund', $left];
        } else {
            $pieces = [];
            foreach ((array)($input['pieces'] ?? []) as $id => $quantity) {
                if (is_scalar($quantity) && (int)$quantity > 0) {
                    $pieces[(int)$id] = (int)$quantity;
                }
            }
        }
        if (!$pieces) {
            throw new ShopException('Marque pelo menos uma peça.');
        }
        foreach ($pieces as $id => $quantity) {
            if ($quantity > ($left[$id] ?? 0)) {
                throw new ShopException('Uma das peças já está em outra troca ou devolução. Atualize a página.');
            }
        }
        if (!isset(self::reasons($order)[$reason])) {
            throw new ShopException('Escolha o motivo.');
        }
        if (!isset(self::resolutions($order, $reason)[$resolution])) {
            throw new ShopException('Escolha o que você prefere receber.');
        }
        return [$reason, $resolution, $pieces];
    }

    /**
     * @param array{reason?:mixed,resolution?:mixed,pieces?:mixed,swap?:mixed,note?:mixed,pay_key?:mixed} $input
     * @param list<string> $photos conteúdo dos arquivos enviados
     */
    public static function request(object $order, array $input, array $photos = []): object
    {
        $text = static fn(string $key, int $limit): ?string => is_string($input[$key] ?? null) ? (mb_substr(trim(strip_tags($input[$key])), 0, $limit) ?: null) : null;
        if (count($photos) > self::PHOTOS) {
            throw new ShopException('Mande até ' . self::PHOTOS . ' fotos.');
        }
        $photos = array_map(self::photo(...), $photos);
        $id = Db::transaction(static function () use ($order, $input, $photos, $text): int {
            // A trava no pedido faz o segundo clique esperar o primeiro terminar.
            $order = Db::one('SELECT * FROM shop_orders WHERE id=:id FOR UPDATE', ['id' => $order->id]);
            [$reason, $resolution, $pieces] = self::check($order, $input);
            $quote = self::quote($order, $reason, $resolution, $pieces);
            $count = (int)Db::value('SELECT COUNT(*) FROM shop_returns WHERE order_id=:o', ['o' => $order->id]);
            $id = Db::insert('shop_returns', [
                'order_id' => $order->id, 'number' => "{$order->number}-T" . ($count + 1), 'reason' => $reason, 'resolution' => $resolution, 'unsent' => $quote->unsent ? 1 : 0, 'protected' => $quote->protected ? 1 : 0,
                'note' => $text('note', 1000), 'pay_key' => $resolution === 'refund' ? $text('pay_key', 140) : null, 'moved_at' => date('Y-m-d H:i:s'),
            ] + self::amounts($quote));
            foreach ($quote->lines as $line) {
                $swap = null;
                if ($resolution === 'exchange') {
                    $list = self::swaps($line->item, $reason !== 'size' && $reason !== 'regret');
                    $swap = is_scalar($input['swap'][$line->item->id] ?? null) ? (int)$input['swap'][$line->item->id] : 0;
                    if (!isset($list[$swap])) {
                        throw new ShopException($list ? "Escolha a nova opção de {$line->item->name}." : "{$line->item->name} não tem outra opção em estoque agora. Escolha vale ou dinheiro de volta.");
                    }
                }
                self::writeItem($id, $line, $swap, $swap ? $list[$swap] : null);
            }
            foreach ($photos as $content) {
                Db::insert('shop_return_photos', ['return_id' => $id, 'content' => $content]);
            }
            $number = "{$order->number}-T" . ($count + 1);
            Orders::event((int)$order->id, 'return', $quote->unsent ? "Desistência {$number} pedida. A loja vai cancelar o envio e devolver o valor." : ($resolution === 'exchange' ? 'Troca' : 'Devolução') . " {$number} pedida.");
            return $id;
        });
        $return = self::find($id);
        self::mail($return, 'return_requested', ['Você pediu: ' . mb_strtolower(self::RESOLUTIONS[$return->resolution]) . '.']);
        return $return;
    }

    private static function amounts(object $quote): array
    {
        return ['money' => Money::decimal($quote->money), 'credit' => Money::decimal($quote->credit), 'shipping' => Money::decimal($quote->shipping), 'cashback' => Money::decimal($quote->cashback), 'freight_by' => $quote->freight_by];
    }

    private static function writeItem(int $id, object $line, ?int $swap, ?string $label): void
    {
        Db::insert('shop_return_items', [
            'return_id' => $id, 'order_item_id' => $line->item->id, 'quantity' => $line->quantity, 'price' => Money::decimal($line->price), 'money' => Money::decimal($line->money), 'credit' => Money::decimal($line->credit),
            'swap_variant_id' => $swap, 'swap_label' => $label === null ? null : mb_substr($label, 0, 255),
        ]);
    }

    /** Refaz a imagem: menor, sempre JPEG e sem os dados que o celular grava junto, como o lugar da foto. */
    private static function photo(string $content): string
    {
        $size = strlen($content) <= self::PHOTO_BYTES ? @getimagesizefromstring($content) : false;
        if (!$size || $size[0] * $size[1] > 50_000_000 || !($image = @imagecreatefromstring($content))) {
            throw new ShopException('Uma das fotos não abriu. Use JPG, PNG ou WebP de até 12 MB.');
        }
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(@exif_read_data('data://image/jpeg;base64,' . base64_encode($content)) ?: [])['Orientation'] ?? 0] ?? 0;
            $image = $turn ? imagerotate($image, $turn, 0) : $image;
        }
        $scale = min(1, self::PHOTO_SIDE / max(imagesx($image), imagesy($image)));
        $canvas = imagecreatetruecolor(max(1, (int)(imagesx($image) * $scale)), max(1, (int)(imagesy($image) * $scale)));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, imagesx($canvas), imagesy($canvas), imagesx($image), imagesy($image));
        ob_start();
        imagejpeg($canvas, null, 82);
        return (string)ob_get_clean();
    }

    /** O cliente desistiu do pedido de troca antes de a peça chegar. */
    public static function cancel(int $id, ?int $userId = null): void
    {
        self::step($id, ['requested', 'approved'], 'cancelled', static function (object $return) use ($userId): array {
            self::freeSwaps($return);
            Orders::event((int)$return->order_id, 'return', "{$return->number}: cancelada" . ($userId ? ' pela loja, a pedido do cliente.' : ' pelo cliente.'), $userId);
            return ['pay_key' => null];
        });
    }

    /** @param array{send_code?:string,send_until?:string,instructions?:string} $how */
    public static function approve(int $id, array $how, int $userId): void
    {
        $code = trim($how['send_code'] ?? '');
        $until = trim($how['send_until'] ?? '');
        $text = trim(str_replace("\r\n", "\n", $how['instructions'] ?? ''));
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $until);
        if ($until !== '' && (!$day || $day < new \DateTimeImmutable('today'))) {
            throw new ShopException('Confira a validade do código.');
        }
        $return = self::step($id, ['requested'], 'approved', static function (object $return) use ($code, $until, $text, $userId): array {
            if ($return->unsent) {
                throw new ShopException('Este pedido ainda não saiu: é só registrar o dinheiro devolvido.');
            }
            if ($code === '' && $text === '') {
                throw new ShopException('Diga como o cliente manda a peça: o código de postagem ou as instruções.');
            }
            if ($return->resolution === 'exchange') {
                try {
                    Stock::reserve(self::swapped($return));
                } catch (ShopException) {
                    throw new ShopException('A nova opção ficou sem estoque. Combine com o cliente e mude para vale ou dinheiro.');
                }
            }
            Orders::event((int)$return->order_id, 'return', "{$return->number}: aprovada.", $userId);
            return ['send_code' => mb_substr($code, 0, 80) ?: null, 'send_until' => $until ?: null, 'instructions' => mb_substr($text, 0, 1000) ?: null];
        });
        self::mail($return, 'return_approved', self::how($return));
    }

    /** @return list<string> como mandar a peça, para o e-mail e para a página */
    public static function how(object $return): array
    {
        return array_values(array_filter([
            $return->send_code ? "Código de postagem: {$return->send_code}" . ($return->send_until ? '. Use até ' . date_fmt($return->send_until, 'd/m/Y') : '') . '.' : '',
            (string)$return->instructions,
            $return->freight_by === 'store' ? 'A volta é por conta da loja.' : 'Nesta troca, a volta é por sua conta.',
        ]));
    }

    public static function posted(int $id, string $code, ?int $userId = null): void
    {
        $return = self::step($id, ['approved'], 'posted', static function (object $return) use ($code, $userId): array {
            Orders::event((int)$return->order_id, 'return', "{$return->number}: peça enviada para a loja.", $userId);
            return ['tracking_code' => mb_substr(trim($code), 0, 80) ?: null];
        });
        self::mail($return, 'return_posted', $return->tracking_code ? ["Rastreio: {$return->tracking_code}."] : []);
    }

    /** @param array<int,mixed> $restock peça da devolução => unidades que voltam para a venda. As outras ficam fora do estoque. */
    public static function receive(int $id, array $restock, int $userId): void
    {
        $return = self::step($id, ['approved', 'posted'], 'received', static function (object $return) use ($restock, $userId): array {
            $back = [];
            foreach (self::items((int)$return->id) as $item) {
                $quantity = is_scalar($restock[$item->id] ?? null) ? (int)$restock[$item->id] : 0;
                if ($quantity < 0 || $quantity > (int)$item->quantity) {
                    throw new ShopException("Confira quantas unidades de {$item->name} voltam ao estoque.");
                }
                if ($quantity && $item->variant_id) {
                    $back[(int)$item->variant_id] = ($back[(int)$item->variant_id] ?? 0) + $quantity;
                    Db::update('shop_return_items', (int)$item->id, ['restocked' => $quantity]);
                }
            }
            $back && Stock::restock($back, $return->number, 'return', $userId);
            Orders::event((int)$return->order_id, 'return', "{$return->number}: a peça chegou na loja.", $userId);
            return ['received_at' => date('Y-m-d H:i:s')];
        });
        self::mail($return, 'return_received');
    }

    /** Muda troca para vale ou dinheiro, ou um pelo outro, como combinado com o cliente. */
    public static function change(int $id, string $resolution, int $userId): void
    {
        self::step($id, self::OPEN, null, static function (object $return) use ($resolution, $userId): array {
            $order = Orders::find((int)$return->order_id);
            if (!in_array($resolution, ['credit', 'refund'], true) || $resolution === $return->resolution || $return->unsent || ($resolution === 'credit' && $order->wholesale)) {
                throw new ShopException('Escolha vale ou dinheiro de volta.');
            }
            self::freeSwaps($return);
            $pieces = $restocked = [];
            foreach (self::items((int)$return->id) as $item) {
                $restocked[(int)$item->order_item_id] = (int)$item->restocked;
                if (!$item->gift) {
                    $pieces[(int)$item->order_item_id] = (int)$item->quantity;
                }
            }
            $quote = self::quote($order, $return->reason, $resolution, $pieces, $return);
            Db::run('DELETE FROM shop_return_items WHERE return_id=:r', ['r' => $return->id]);
            foreach ($quote->lines as $line) {
                self::writeItem((int)$return->id, $line, null, null);
                Db::run('UPDATE shop_return_items SET restocked=:n WHERE return_id=:r AND order_item_id=:i', ['n' => $restocked[(int)$line->item->id] ?? 0, 'r' => $return->id, 'i' => $line->item->id]);
            }
            Orders::event((int)$return->order_id, 'return', "{$return->number}: a solução mudou para " . mb_strtolower(self::RESOLUTIONS[$resolution]) . ', como combinado.', $userId);
            $amounts = self::amounts($quote);
            // Quem já recebeu o código da volta por conta da loja não passa a pagar por ela.
            return ['resolution' => $resolution, 'freight_by' => $return->freight_by === 'store' ? 'store' : $amounts['freight_by']] + $amounts;
        });
    }

    public static function refuse(int $id, string $why, int $userId): void
    {
        $why = mb_substr(trim($why), 0, 500);
        if (mb_strlen($why) < 5) {
            throw new ShopException('Escreva o motivo. O cliente recebe este texto.');
        }
        $return = self::step($id, ['requested', 'received'], 'refused', static function (object $return) use ($why, $userId): array {
            if (!self::refusable($return)) {
                throw new ShopException('O cliente está no prazo de arrependimento. A lei não deixa recusar.');
            }
            self::freeSwaps($return);
            // As peças que tinham voltado para a venda saem de novo, porque vão ser devolvidas ao cliente.
            $out = [];
            foreach (self::items((int)$return->id) as $item) {
                if ($item->restocked && $item->variant_id) {
                    $out[(int)$item->variant_id] = ($out[(int)$item->variant_id] ?? 0) + (int)$item->restocked;
                }
            }
            if ($out) {
                Stock::take($out, $return->number, 'return', true, $userId);
                Db::run('UPDATE shop_return_items SET restocked=0 WHERE return_id=:r', ['r' => $return->id]);
            }
            Orders::event((int)$return->order_id, 'return', "{$return->number}: recusada. {$why}", $userId);
            return ['refusal' => $why, 'pay_key' => null];
        });
        self::mail($return, 'return_refused', ["Motivo: {$why}"]);
    }

    /** Desistência no prazo não pode ser recusada no pedido. Depois que a peça chega, a loja pode contestar o que chegou. */
    public static function refusable(object $return): bool
    {
        return $return->status === 'received' || ($return->status === 'requested' && !($return->protected && $return->reason === 'regret'));
    }

    /** @param array{adjustment?:string,adjustment_note?:string,paid_by?:string,paid_reference?:string,sent_code?:string,sent_url?:string} $input */
    public static function finish(int $id, array $input, int $userId): void
    {
        $text = static fn(string $key, int $limit): string => mb_substr(trim((string)($input[$key] ?? '')), 0, $limit);
        $whole = false;
        $return = self::step($id, ['received', 'requested'], 'done', static function (object $return) use ($text, $userId, &$whole): array {
            if ($return->status === 'requested' && !$return->unsent) {
                throw new ShopException('Registre a chegada da peça antes de concluir.');
            }
            $order = Orders::find((int)$return->order_id);
            if ($order->voucher) {
                if ($why = Vouchers::refundBlock($order)) {
                    throw new ShopException($why);
                }
                Vouchers::hold((int)$order->id);
            }
            $row = ['pay_key' => null, 'done_at' => date('Y-m-d H:i:s')];
            if ($return->resolution === 'exchange') {
                $link = $text('sent_url', 255);
                if ($link !== '' && !preg_match('~^https://~', $link)) {
                    throw new ShopException('O link de rastreio precisa começar com https://');
                }
                if ($swapped = self::swapped($return)) {
                    Stock::release($swapped);
                    Stock::take($swapped, $return->number, 'exit_exchange', true, $userId);
                }
                Orders::event((int)$order->id, 'return', "{$return->number}: troca concluída.", $userId);
                return $row + ['sent_code' => $text('sent_code', 80) ?: null, 'sent_url' => $link ?: null];
            }
            $typed = $text('adjustment', 20);
            $adjustment = Money::parse($typed) ?? 0;
            if ($typed !== '' && Money::parse($typed) === null) {
                throw new ShopException('Confira o valor do acerto.');
            }
            if ($adjustment && $text('adjustment_note', 255) === '') {
                throw new ShopException('Escreva o motivo do acerto. O cliente vê este texto.');
            }
            if ($adjustment < 0 && $return->protected) {
                throw new ShopException('No prazo de arrependimento a loja devolve tudo o que foi pago. O acerto só pode somar.');
            }
            $return->adjustment = Money::decimal($adjustment);
            $total = self::total($return);
            if ($total < 0 || $adjustment > Money::cents($order->total)) {
                throw new ShopException('O acerto é maior que o valor.');
            }
            $row += ['adjustment' => $return->adjustment, 'adjustment_note' => $adjustment ? $text('adjustment_note', 255) : null];
            if ($return->resolution === 'refund') {
                if ($total && !isset(self::PAID_BY[$text('paid_by', 40)])) {
                    throw new ShopException('Marque como o dinheiro foi devolvido.');
                }
                $row += ['paid_by' => $total ? $text('paid_by', 40) : null, 'paid_reference' => $text('paid_reference', 120) ?: null];
                $whole = self::everything($order, (int)$return->id);
                Orders::event((int)$order->id, 'return', "{$return->number}: " . Money::format($total) . ' devolvidos.', $userId);
            } else {
                Credits::issue($order, $return->number, $total, ReturnRules::creditDays());
                Orders::event((int)$order->id, 'return', "{$return->number}: vale de " . Money::format($total) . ' criado.', $userId);
            }
            if (!$whole) {
                Credits::giveBackPart((int)$order->id, Money::cents($return->credit));
                Credits::trim((int)$order->id, Money::cents($return->cashback));
            }
            return $row;
        }, static function (object $return) use (&$whole, $userId): void {
            if ($whole) {
                // Tudo voltou em dinheiro: o pedido vira reembolsado e sai das vendas. O saldo usado e o cashback são acertados lá.
                Db::run("UPDATE shop_payments SET status='refunded', detail=:d WHERE order_id=:o AND status='approved'", ['d' => "Devolvido na {$return->number}", 'o' => $return->order_id]);
                Orders::transition((int)$return->order_id, 'refunded', $userId, [], null, true);
            }
        });
        self::mail($return, 'return_done', self::outcome($return));
    }

    /** @return list<string> o que o cliente recebeu, para o e-mail e para a página */
    public static function outcome(object $return): array
    {
        $total = Money::format(self::total($return));
        $account = Money::cents($return->credit) ? 'Voltaram para o seu saldo ' . Money::format(Money::cents($return->credit)) . ' que você tinha usado na compra.' : '';
        return array_values(array_filter(match ($return->resolution) {
            'exchange' => [$return->sent_code ? "A peça nova foi enviada. Rastreio: {$return->sent_code}." : 'A peça nova já saiu da loja.', (string)$return->sent_url],
            'credit' => ["Seu vale é de {$total}" . (($day = Db::value('SELECT expires_at FROM shop_credits WHERE order_id=:o AND source=:s', ['o' => $return->order_id, 's' => $return->number])) ? ' e vale até ' . date_fmt($day, 'd/m/Y') : '') . '. Entre na sua conta e use no carrinho.', $account],
            default => [self::total($return) ? "Devolvemos {$total}" . ($return->paid_by ? ' por ' . mb_strtolower(self::PAID_BY[$return->paid_by] ?? 'estorno') : '') . '.' : '', $return->paid_by === 'estorno' ? 'No cartão, o valor aparece na fatura conforme o banco.' : '', $account],
        } + [9 => $return->adjustment_note ? "Acerto: {$return->adjustment_note}" : '']));
    }

    /** Todas as peças compradas voltaram em dinheiro, contando esta. */
    private static function everything(object $order, int $id): bool
    {
        $back = self::taken((int)$order->id, null, " AND r.resolution='refund' AND (r.status='done' OR r.id={$id})");
        foreach (Orders::items((int)$order->id) as $item) {
            if (!$item->gift && ($back[(int)$item->id] ?? 0) < (int)$item->quantity) {
                return false;
            }
        }
        return true;
    }

    /** O pedido inteiro foi reembolsado por outro caminho: o que estava aberto não tem mais o que resolver. */
    public static function settle(int $orderId): void
    {
        foreach (Db::all("SELECT * FROM shop_returns WHERE order_id=:o AND status IN ('requested','approved','posted','received') FOR UPDATE", ['o' => $orderId]) as $return) {
            self::freeSwaps($return);
            Db::update('shop_returns', (int)$return->id, ['pay_key' => null, 'moved_at' => date('Y-m-d H:i:s'), 'done_at' => date('Y-m-d H:i:s')] + ($return->resolution === 'refund' ? ['status' => 'done', 'paid_by' => 'estorno'] : ['status' => 'cancelled']));
        }
    }

    /** Por que o reembolso do pedido inteiro não pode ser feito por fora. Null quando pode. */
    public static function refundBlock(int $orderId): ?string
    {
        // Desistência antes do envio é o pedido inteiro: o reembolso normal resolve e fecha a devolução.
        $number = Db::value('SELECT number FROM shop_returns r WHERE order_id=:o AND unsent=0 AND ' . self::ALIVE . " AND NOT (status='done' AND resolution='exchange') ORDER BY id DESC LIMIT 1", ['o' => $orderId]);
        return $number === null ? null : "Este pedido tem a devolução {$number}. Registre o dinheiro por ela, para não devolver duas vezes.";
    }

    /** A desistência aberta de um pedido que ainda não saiu. */
    public static function stopping(int $orderId): ?object
    {
        return Db::one("SELECT * FROM shop_returns WHERE order_id=:o AND unsent=1 AND status='requested' LIMIT 1", ['o' => $orderId]);
    }

    /** O pacote saiu mesmo assim, avisado pela transportadora: a desistência passa a precisar da volta da peça. */
    public static function leftAnyway(int $orderId): void
    {
        Db::run("UPDATE shop_returns SET unsent=0 WHERE order_id=:o AND unsent=1 AND status='requested'", ['o' => $orderId]);
    }

    /** Número de uma devolução em andamento deste cliente, comprada com ou sem conta. */
    public static function openOf(int $userId, string $email): ?string
    {
        return Db::value("SELECT r.number FROM shop_returns r JOIN shop_orders o ON o.id=r.order_id WHERE (o.user_id=:u OR o.customer_email=:e) AND r.status IN ('requested','approved','posted','received') LIMIT 1", ['u' => $userId, 'e' => $email]);
    }

    /** O cliente pediu para sair: as fotos e o recado somem. Peças e valores ficam com o pedido, pelo prazo fiscal. */
    public static function forget(int $userId, string $email): void
    {
        foreach (Db::all('SELECT r.id FROM shop_returns r JOIN shop_orders o ON o.id=r.order_id WHERE o.user_id=:u OR o.customer_email=:e', ['u' => $userId, 'e' => $email]) as $return) {
            Db::run('DELETE FROM shop_return_photos WHERE return_id=:r', ['r' => $return->id]);
            Db::update('shop_returns', (int)$return->id, ['note' => null, 'pay_key' => null]);
        }
    }

    // Painel

    /** @return array<string,int> quantas há em cada situação */
    public static function counts(): array
    {
        return array_map('intval', array_column(Db::all('SELECT status, COUNT(*) total FROM shop_returns GROUP BY status'), 'total', 'status'));
    }

    /** As que esperam a loja fazer algo. */
    public static function waiting(): int
    {
        return (int)Db::value("SELECT COUNT(*) FROM shop_returns WHERE status IN ('requested','received')");
    }

    /** @return array{0:string,1:array<string,string>} */
    public static function where(string $tab, string $search): array
    {
        $where = [match (true) {
            $tab === 'todas' => '1=1',
            isset(self::LABELS[$tab]) => "r.status='{$tab}'",
            default => "r.status IN ('requested','approved','posted','received')",
        }];
        $params = [];
        if ($search !== '') {
            $where[] = '(r.number LIKE :q OR o.customer_name LIKE :q OR o.customer_email LIKE :q)';
            $params['q'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        return ['FROM shop_returns r JOIN shop_orders o ON o.id=r.order_id WHERE ' . implode(' AND ', $where), $params];
    }

    /** @return list<object> */
    public static function rows(string $tab, string $search, int $limit, int $offset): array
    {
        [$from, $params] = self::where($tab, $search);
        return Db::all("SELECT r.*, o.customer_name, (SELECT COALESCE(SUM(t.quantity),0) FROM shop_return_items t WHERE t.return_id=r.id) pieces, DATEDIFF(NOW(), r.moved_at) days {$from} ORDER BY " . (isset(self::LABELS[$tab]) || $tab === 'todas' ? 'r.id DESC' : "FIELD(r.status,'requested','received','posted','approved'), r.moved_at") . " LIMIT {$limit} OFFSET {$offset}", $params);
    }

    // Miúdos

    /**
     * Passa de uma etapa para outra com a linha travada. Um segundo clique encontra a etapa nova e para.
     *
     * @param callable(object):array $work devolve as colunas a gravar
     * @param ?callable(object):void $after roda na mesma transação, depois de gravar
     */
    private static function step(int $id, array $from, ?string $to, callable $work, ?callable $after = null): object
    {
        return Db::transaction(static function () use ($id, $from, $to, $work, $after): object {
            // Primeiro o pedido, depois a devolução: a mesma ordem do pedido de troca e do reembolso.
            Db::one('SELECT id FROM shop_orders WHERE id=(SELECT order_id FROM shop_returns WHERE id=:id) FOR UPDATE', ['id' => $id]);
            $return = Db::one('SELECT * FROM shop_returns WHERE id=:id FOR UPDATE', ['id' => $id]) ?? throw new ShopException('Devolução não encontrada.');
            if (!in_array($return->status, $from, true)) {
                throw new ShopException("A {$return->number} está " . mb_strtolower(self::LABELS[$return->status]) . '. Atualize a página.');
            }
            Db::update('shop_returns', $id, $work($return) + ($to ? ['status' => $to, 'moved_at' => date('Y-m-d H:i:s')] : []));
            $return = self::find($id);
            $after && $after($return);
            return $return;
        });
    }

    /** @return array<int,int> variação nova => unidades */
    private static function swapped(object $return): array
    {
        $list = [];
        foreach (Db::all('SELECT swap_variant_id id, SUM(quantity) total FROM shop_return_items WHERE return_id=:r AND swap_variant_id IS NOT NULL GROUP BY swap_variant_id', ['r' => $return->id]) as $row) {
            $list[(int)$row->id] = (int)$row->total;
        }
        return $list;
    }

    /** A peça nova fica reservada da aprovação até a conclusão. */
    private static function freeSwaps(object $return): void
    {
        if ($return->resolution === 'exchange' && in_array($return->status, ['approved', 'posted', 'received'], true) && ($list = self::swapped($return))) {
            Stock::release($list);
        }
    }

    /** @param list<string> $details linhas que a loja não edita: código, prazo, valor e motivo */
    private static function mail(object $return, string $type, array $details = []): void
    {
        $order = Orders::find((int)$return->order_id);
        if (!$order->customer_email) {
            return;
        }
        try {
            $texts = MailTexts::get($type, ['nome' => explode(' ', $order->customer_name)[0], 'pedido' => (string)$order->number, 'devolucao' => $return->number]);
            StoreMailer::send($order->customer_email, $order->customer_name, $texts['subject'], [
                'title' => $texts['title'], 'text' => implode("\n\n", [$texts['text'], ...$details]), 'button' => 'Acompanhar', 'link' => url("/pedido/{$order->public_token}") . '#trocas',
                'items' => array_map(static fn(object $i): object => (object)['name' => "{$i->quantity}x {$i->name}", 'detail' => trim($i->options_label . ($i->swap_label ? ", trocar por {$i->swap_label}" : '') . ($i->gift ? ' (brinde)' : ''))], self::items((int)$return->id)),
            ]);
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'return_mail_failed', 'return' => $return->number]);
        }
    }
}
