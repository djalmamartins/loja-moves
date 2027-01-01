<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Support\AppLogger;

/**
 * Vale-presente: dinheiro pago agora para alguém gastar depois.
 *
 * A compra do vale é um pedido próprio, sem carrinho, frete, estoque nem promoção. O código nasce quando o pagamento é aprovado,
 * e o dinheiro entra em Credits, o mesmo saldo do vale de devolução. No pedido de quem usa, o vale é forma de pagamento, não desconto.
 */
final class Vouchers
{
    public const SOURCE = 'presente';
    /** Validade de quem não vence. O saldo exige uma data. */
    public const FOREVER = '2099-12-31 23:59:59';
    /** Nenhuma lei federal fixa o prazo. A loja pode não ter prazo, ou dar um ano ou mais, escrito antes da compra. Ver docs/VALE-PRESENTE.md. */
    public const LEAST_MONTHS = 12;
    public const MOST_MONTHS = 60;
    public const PER_CART = 5;
    public const LABELS = ['pending' => 'Esperando pagamento', 'open' => 'Com saldo', 'used' => 'Usado', 'expired' => 'Vencido', 'closed' => 'Cancelado'];

    /** Sem 0, O, 1, I e L, que se confundem no papel. São 16 letras sorteadas: 31^16 combinações. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const SIZE = 16;
    private const ALIVE = 'c.cancelled=0 AND c.expires_at>NOW() AND c.amount>c.used';

    // Regras da loja

    /** A venda está aberta. Os vales já vendidos continuam valendo com ela desligada. */
    public static function selling(): bool
    {
        return Store::enabled('voucher.enabled') && !Layouts::quotes();
    }

    /** O campo do carrinho aparece quando a loja vende vales ou ainda tem algum com saldo. */
    public static function accepting(): bool
    {
        return self::selling() || (bool)Db::value("SELECT 1 FROM shop_vouchers v JOIN shop_credits c ON c.id=v.credit_id WHERE " . self::ALIVE . ' LIMIT 1');
    }

    /** @return object{values:list<int>,free:bool,min:int,max:int,months:int} valores em centavos */
    public static function rules(): object
    {
        $cents = static fn(string $name, int $default): int => Money::parse((string)Store::setting("voucher.{$name}")) ?: $default;
        $values = array_map('intval', array_filter(explode(',', (string)Store::setting('voucher.values', '5000,10000,20000,30000'))));
        return (object)['values' => array_values($values), 'free' => Store::setting('voucher.free', '1') === '1' || !$values, 'min' => $cents('min', 2000), 'max' => $cents('max', 100000), 'months' => (int)Store::setting('voucher.months', '0')];
    }

    /** @param array{enabled:bool,values:string,free:bool,min:string,max:string,months:string} $typed */
    public static function saveRules(array $typed): void
    {
        $min = Money::parse($typed['min']) ?? 0;
        $max = Money::parse($typed['max']) ?? 0;
        if ($min < 100 || $max < $min || $max > 1000000) {
            throw new ShopException('O menor valor começa em R$ 1,00 e o maior vai até R$ 10.000,00.');
        }
        $values = [];
        foreach (preg_split('/[;\s]+/', trim($typed['values']), -1, PREG_SPLIT_NO_EMPTY) as $text) {
            $value = Money::parse($text);
            if ($value === null || $value < $min || $value > $max) {
                throw new ShopException("O valor {$text} precisa ficar entre " . Money::format($min) . ' e ' . Money::format($max) . '.');
            }
            $values[$value] = $value;
        }
        if (count($values) > 8) {
            throw new ShopException('Use até 8 valores prontos.');
        }
        if (!$values && !$typed['free']) {
            throw new ShopException('Escreva os valores prontos ou deixe o cliente escolher outro.');
        }
        $months = trim($typed['months']) === '' ? '0' : trim($typed['months']);
        if (!ctype_digit($months) || ((int)$months && ((int)$months < self::LEAST_MONTHS || (int)$months > self::MOST_MONTHS))) {
            throw new ShopException('A validade é de ' . self::LEAST_MONTHS . ' a ' . self::MOST_MONTHS . ' meses, ou vazia para não vencer.');
        }
        sort($values);
        foreach (['enabled' => $typed['enabled'] ? '1' : '0', 'values' => implode(',', $values), 'free' => $typed['free'] ? '1' : '0', 'min' => Money::decimal($min), 'max' => Money::decimal($max), 'months' => (string)(int)$months] as $name => $value) {
            Store::set("voucher.{$name}", $value);
        }
    }

    public static function term(int $months): string
    {
        return $months === 0 ? 'Não tem prazo de validade.' : 'Vale por ' . ($months % 12 === 0 ? ($months === 12 ? '1 ano' : intdiv($months, 12) . ' anos') : "{$months} meses") . ', contados do pagamento.';
    }

    public static function until(string $expiresAt): string
    {
        return $expiresAt >= '2099' ? 'Sem prazo de validade' : 'Vale até ' . date_fmt($expiresAt, 'd/m/Y');
    }

    // Compra

    /**
     * Confere o formulário.
     *
     * @return array{0:array<string,mixed>,1:array<string,string>} campos prontos e erros por campo
     */
    public static function check(array $input): array
    {
        $text = static fn(string $key, int $limit): string => is_string($input[$key] ?? null) ? mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($input[$key]))), 0, $limit) : '';
        $rules = self::rules();
        $chosen = $text('value', 20);
        $errors = [];
        $amount = $chosen === 'outro' ? ($rules->free ? Money::parse($text('other', 20)) : null) : (ctype_digit($chosen) && in_array((int)$chosen, $rules->values, true) ? (int)$chosen : null);
        if ($amount === null) {
            $errors['value'] = $chosen === 'outro' ? 'Escreva o valor, como 150 ou 150,00.' : 'Escolha o valor.';
        } elseif ($chosen === 'outro' && ($amount < $rules->min || $amount > $rules->max)) {
            $errors['value'] = 'O valor vai de ' . Money::format($rules->min) . ' a ' . Money::format($rules->max) . '.';
        }
        $row = ['amount' => $amount ?? 0, 'months' => $rules->months, 'to_name' => $text('to_name', 80), 'from_name' => $text('from_name', 80), 'to_email' => null, 'message' => null];
        if (mb_strlen($row['to_name']) < 2) {
            $errors['to_name'] = 'Diga para quem é o presente.';
        }
        if ($row['from_name'] === '') {
            $row['from_name'] = $text('name', 80);
        }
        if (($input['send'] ?? '') === 'email') {
            $row['to_email'] = mb_strtolower($text('to_email', 190));
            if (!is_email($row['to_email'])) {
                $errors['to_email'] = 'Confira o e-mail de quem vai receber.';
            }
        }
        $message = is_string($input['message'] ?? null) ? trim(strip_tags(str_replace("\r\n", "\n", $input['message']))) : '';
        $row['message'] = mb_substr($message, 0, 400) ?: null;
        return [$row, $errors];
    }

    /** O pedido do vale. Repetir o envio do formulário devolve o mesmo pedido. */
    public static function order(array $voucher, array $customer, string $checkoutKey, ?int $userId): object
    {
        if ($existing = Orders::byCheckoutKey($checkoutKey)) {
            return $existing;
        }
        $price = Money::decimal($voucher['amount']);
        try {
            $id = Db::transaction(static function () use ($voucher, $customer, $checkoutKey, $userId, $price): int {
                $id = Db::insert('shop_orders', $customer + [
                    'public_token' => bin2hex(random_bytes(20)), 'checkout_key' => hash('sha256', $checkoutKey), 'user_id' => $userId, 'voucher' => 1, 'subtotal' => $price, 'total' => $price,
                    'shipping_label' => $voucher['to_email'] ? 'Por e-mail, para quem ganhou' : 'Por e-mail, para quem comprou',
                    'expires_at' => date('Y-m-d H:i:s', time() + max(1, (int)Store::setting('order.pending_hours', '48')) * 3600),
                ]);
                Db::update('shop_orders', $id, ['number' => Orders::number($id)]);
                Db::insert('shop_order_items', ['order_id' => $id, 'name' => 'Vale-presente', 'sku' => 'VALE', 'options_label' => 'Para ' . $voucher['to_name'], 'quantity' => 1, 'unit_price' => $price, 'total' => $price, 'promo' => 0]);
                Db::insert('shop_vouchers', ['order_id' => $id, 'amount' => $price] + $voucher);
                Orders::event($id, 'created', 'Pedido recebido.');
                return $id;
            });
        } catch (\PDOException $exception) {
            // Dois cliques juntos: a chave do formulário só entra uma vez.
            return Orders::byCheckoutKey($checkoutKey) ?? throw $exception;
        }
        $order = Orders::find($id);
        OrderMailer::send($order, 'created');
        return $order;
    }

    /** O pagamento foi aprovado: nasce o código. Roda na transação que marca o pedido como pago. */
    public static function issue(object $order): void
    {
        $voucher = self::ofOrder((int)$order->id);
        if (!$voucher || $voucher->credit_id) {
            return;
        }
        $credit = Db::insert('shop_credits', [
            'order_id' => $order->id, 'source' => self::SOURCE, 'amount' => $voucher->amount, 'available_at' => date('Y-m-d H:i:s'),
            'expires_at' => $voucher->months ? date('Y-m-d 23:59:59', strtotime("+{$voucher->months} months")) : self::FOREVER,
        ]);
        Db::update('shop_vouchers', (int)$voucher->id, ['credit_id' => $credit] + self::fresh());
    }

    /** A compra do vale foi desfeita. O que já virou pedido fica com quem comprou, e a loja é avisada. */
    public static function void(int $orderId): void
    {
        $row = Db::one('SELECT v.id, c.id credit, c.amount, c.used FROM shop_vouchers v JOIN shop_credits c ON c.id=v.credit_id WHERE v.order_id=:o FOR UPDATE', ['o' => $orderId]);
        if (!$row) {
            return;
        }
        Db::update('shop_credits', (int)$row->credit, ['cancelled' => 1]);
        Db::update('shop_vouchers', (int)$row->id, ['closed_at' => date('Y-m-d H:i:s'), 'closed_note' => 'A compra do vale foi reembolsada.']);
        if ((float)$row->used > 0) {
            Orders::event($orderId, 'attention', 'O pagamento deste vale voltou, mas ' . Money::format(Money::cents($row->used)) . ' já tinham sido usados em compras. O resto do saldo foi cancelado.', null, false);
        }
    }

    /** @return array{code_hash:string,code_sealed:string,code_end:string} */
    private static function fresh(): array
    {
        $code = '';
        for ($i = 0; $i < self::SIZE; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        return ['code_hash' => hash('sha256', $code), 'code_sealed' => Secrets::seal($code), 'code_end' => substr($code, -4)];
    }

    // Leitura

    private const SELECT = 'SELECT v.*, c.used, c.amount credit_amount, c.expires_at, c.cancelled, c.user_id, o.number, o.status order_status, o.public_token, o.customer_name, o.customer_email, o.paid_at, o.user_id buyer_id
        FROM shop_vouchers v JOIN shop_orders o ON o.id=v.order_id LEFT JOIN shop_credits c ON c.id=v.credit_id';

    public static function find(int $id): ?object
    {
        return Db::one(self::SELECT . ' WHERE v.id=:id', ['id' => $id]);
    }

    public static function ofOrder(int $orderId): ?object
    {
        return Db::one(self::SELECT . ' WHERE v.order_id=:o', ['o' => $orderId]);
    }

    /** Aceita com ou sem traço, espaço e maiúscula. Null quando o texto não tem a forma de um vale. */
    public static function normalize(string $typed): ?string
    {
        $code = preg_replace('/[\s\-–—.]+/u', '', mb_strtoupper($typed));
        return preg_match('/^[' . self::ALPHABET . ']{' . self::SIZE . '}$/', $code) ? $code : null;
    }

    public static function byCode(string $typed): ?object
    {
        $code = self::normalize($typed);
        return $code === null ? null : Db::one(self::SELECT . ' WHERE v.code_hash=:h', ['h' => hash('sha256', $code)]);
    }

    public static function code(object $voucher): string
    {
        return implode('-', str_split(Secrets::unseal($voucher->code_sealed), 4));
    }

    public static function left(object $voucher): int
    {
        return $voucher->credit_id && !$voucher->cancelled ? Money::cents($voucher->credit_amount) - Money::cents($voucher->used) : 0;
    }

    /** @return string chave de LABELS */
    public static function status(object $voucher): string
    {
        return match (true) {
            !$voucher->credit_id => in_array($voucher->order_status, ['cancelled', 'refunded'], true) ? 'closed' : 'pending',
            $voucher->cancelled || ($voucher->closed_at && self::left($voucher) <= 0) => 'closed',
            self::left($voucher) <= 0 => 'used',
            $voucher->expires_at <= date('Y-m-d H:i:s') => 'expired',
            default => 'open',
        };
    }

    /** @return list<object> compras em que o vale entrou: valor, data, número e situação do pedido */
    public static function uses(object $voucher): array
    {
        return $voucher->credit_id ? Db::all('SELECT o.id, o.number, o.status, o.created_at, o.customer_name, SUM(u.amount) amount, SUM(u.returned) returned FROM shop_credit_uses u JOIN shop_orders o ON o.id=u.order_id WHERE u.credit_id=:c GROUP BY o.id ORDER BY o.id DESC', ['c' => $voucher->credit_id]) : [];
    }

    // A página do presente. O endereço é a chave dela: muda junto com o código.

    public static function link(object $voucher): string
    {
        return url("/vale/{$voucher->id}-" . self::signature($voucher));
    }

    public static function byLink(string $key): ?object
    {
        $voucher = preg_match('/^(\d{1,10})-([a-f0-9]{40})$/', $key, $part) ? self::find((int)$part[1]) : null;
        return $voucher && $voucher->code_hash && hash_equals(self::signature($voucher), $part[2]) ? $voucher : null;
    }

    private static function signature(object $voucher): string
    {
        return substr(hash_hmac('sha256', "vale|{$voucher->id}|{$voucher->code_hash}", (string)getenv('APP_KEY')), 0, 40);
    }

    // Uso

    /** Por que este vale não pode ser usado agora. Null quando pode. */
    public static function refusal(object $voucher, ?int $userId): ?string
    {
        return match (true) {
            self::status($voucher) === 'closed' => 'Este vale foi cancelado. Fale com a loja.',
            self::status($voucher) === 'used' => 'Este vale já foi usado por inteiro.',
            self::status($voucher) === 'expired' => 'Este vale venceu em ' . date_fmt($voucher->expires_at, 'd/m/Y') . '. Fale com a loja.',
            $voucher->user_id && (int)$voucher->user_id !== $userId => $userId ? 'Este vale já está guardado em outra conta.' : 'Este vale está guardado em uma conta. Entre nela para usar.',
            self::returning((int)$voucher->order_id) => 'Quem comprou este vale pediu o dinheiro de volta. Fale com a loja.',
            default => null,
        };
    }

    /** Por que a compra deste vale não pode ser reembolsada inteira. Null quando pode, e em pedido que não é de vale. */
    public static function refundBlock(object $order): ?string
    {
        $voucher = $order->voucher ? self::ofOrder((int)$order->id) : null;
        if (!$voucher || !$voucher->credit_id) {
            return null;
        }
        $spent = Money::cents($voucher->amount) - self::left($voucher);
        return $spent <= 0 ? null : Money::format($spent) . ' deste vale já foram usados ou devolvidos. Devolva só o que resta pela tela do vale.';
    }

    /** Prende o vale antes de o dinheiro voltar, para ninguém gastar no meio do caminho. */
    public static function hold(int $orderId): void
    {
        if (!Db::run('UPDATE shop_credits c JOIN shop_vouchers v ON v.credit_id=c.id SET c.cancelled=1 WHERE v.order_id=:o AND c.cancelled=0 AND c.used=0 AND c.amount=v.amount', ['o' => $orderId])->rowCount()) {
            throw new ShopException('Este vale acabou de ser usado. Atualize a página.');
        }
    }

    /** O reembolso não saiu: o vale volta a valer. */
    public static function release(int $orderId): void
    {
        Db::run('UPDATE shop_credits c JOIN shop_vouchers v ON v.credit_id=c.id SET c.cancelled=0 WHERE v.order_id=:o AND v.closed_at IS NULL', ['o' => $orderId]);
    }

    private static function returning(int $orderId): bool
    {
        return (bool)Db::value("SELECT 1 FROM shop_returns WHERE order_id=:o AND status IN ('requested','approved','posted','received') LIMIT 1", ['o' => $orderId]);
    }

    /** O vale de um código digitado, pronto para entrar no carrinho. A mensagem de código errado não diz o que faltou. */
    public static function redeem(string $typed, ?int $userId): object
    {
        // O código tem combinações demais para alguém adivinhar; o limite evita que tentem.
        if (RateLimit::exceeded('voucher', 15, 600)) {
            throw new ShopException('Muitas tentativas de vale. Aguarde alguns minutos.');
        }
        $voucher = self::byCode($typed) ?? throw new ShopException('Não encontramos este vale. Confira o código.');
        if ($why = self::refusal($voucher, $userId)) {
            throw new ShopException($why);
        }
        return $voucher;
    }

    // Ações da loja

    /** Manda o e-mail do presente. Com outro endereço, o código antigo deixa de valer e nasce um novo. */
    public static function send(object $voucher, ?string $email = null): object
    {
        if (self::status($voucher) !== 'open') {
            throw new ShopException('Este vale não tem saldo para enviar.');
        }
        $current = $voucher->to_email ?: $voucher->customer_email;
        $email = $email === null ? $current : mb_strtolower(trim($email));
        if (!is_email($email)) {
            throw new ShopException('Confira o e-mail.');
        }
        if ($email !== $current) {
            if ($voucher->user_id) {
                throw new ShopException('Este vale já está guardado na conta de um cliente. Ele só vale lá.');
            }
            Db::update('shop_vouchers', (int)$voucher->id, ['to_email' => $email] + self::fresh());
            Db::run('DELETE FROM shop_cart_vouchers WHERE credit_id=:c', ['c' => $voucher->credit_id]);
            $voucher = self::find((int)$voucher->id);
        }
        self::mail($voucher);
        return $voucher;
    }

    /** O mesmo presente para o e-mail de quem comprou, que já tem o direito de ver o código. */
    public static function copy(object $voucher): void
    {
        if (self::status($voucher) !== 'open') {
            throw new ShopException('Este vale não tem saldo para enviar.');
        }
        self::mail($voucher, true);
    }

    /** Cancela o que ainda não foi usado. O que já virou compra não muda, e o que voltar dela volta a valer. */
    public static function close(int $id, string $note, string $paid, int $userId): int
    {
        $note = mb_substr(trim($note), 0, 255);
        if (mb_strlen($note) < 5) {
            throw new ShopException('Escreva o motivo.');
        }
        if ($paid !== '' && !isset(Returns::PAID_BY[$paid])) {
            throw new ShopException('Diga como o dinheiro voltou.');
        }
        return Db::transaction(static function () use ($id, $note, $paid, $userId): int {
            $orderId = (int)Db::value('SELECT order_id FROM shop_vouchers WHERE id=:id', ['id' => $id]);
            Db::one('SELECT id FROM shop_orders WHERE id=:id FOR UPDATE', ['id' => $orderId]);
            Db::one('SELECT c.id FROM shop_credits c JOIN shop_vouchers v ON v.credit_id=c.id WHERE v.id=:id FOR UPDATE', ['id' => $id]);
            $voucher = self::find($id);
            $left = $voucher ? self::left($voucher) : 0;
            if ($left <= 0) {
                throw new ShopException('Este vale não tem saldo para cancelar.');
            }
            if (self::returning($orderId)) {
                throw new ShopException('O cliente pediu a devolução deste vale. Conclua por lá.');
            }
            Db::run('UPDATE shop_credits SET amount=used WHERE id=:id', ['id' => $voucher->credit_id]);
            Db::update('shop_vouchers', $id, ['closed_at' => date('Y-m-d H:i:s'), 'closed_amount' => Money::decimal(Money::cents($voucher->closed_amount) + $left), 'closed_note' => $note, 'closed_paid' => $paid ?: null]);
            Orders::event($orderId, 'voucher', 'A loja cancelou ' . Money::format($left) . ' que restavam no vale-presente' . ($paid ? ' e devolveu o valor por ' . mb_strtolower(Returns::PAID_BY[$paid]) : '') . ". Motivo: {$note}", $userId);
            return $left;
        });
    }

    /** Dá mais tempo a um vale com prazo, vencido ou não. */
    public static function extend(int $id, string $day, int $userId): void
    {
        $voucher = self::find($id);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if (!$voucher || self::left($voucher) <= 0) {
            throw new ShopException('Este vale não tem saldo.');
        }
        if (!$date || $date < new \DateTimeImmutable('today') || $date->format('Y-m-d 23:59:59') < $voucher->expires_at) {
            throw new ShopException('A nova validade precisa ser depois da atual.');
        }
        Db::run('UPDATE shop_credits SET expires_at=:e WHERE id=:id', ['e' => $date->format('Y-m-d 23:59:59'), 'id' => $voucher->credit_id]);
        Orders::event((int)$voucher->order_id, 'voucher', 'A validade do vale-presente passou para ' . $date->format('d/m/Y') . '.', $userId);
    }

    // E-mails

    /** Depois do pagamento: o presente para quem ganhou e a confirmação para quem comprou. */
    public static function announce(object $order): void
    {
        $voucher = self::ofOrder((int)$order->id);
        if (!$voucher?->credit_id) {
            return;
        }
        self::mail($voucher);
        if ($voucher->to_email) {
            self::tell($order->customer_email, $order->customer_name, 'voucher_paid', $voucher, ['button' => 'Ver o pedido', 'link' => url("/pedido/{$order->public_token}")]);
        }
    }

    private static function mail(object $voucher, bool $buyer = false): void
    {
        [$email, $name] = $voucher->to_email && !$buyer ? [$voucher->to_email, $voucher->to_name] : [$voucher->customer_email, $voucher->customer_name];
        if (self::tell((string)$email, (string)$name, 'voucher', $voucher, ['button' => 'Abrir o presente', 'link' => self::link($voucher)], self::lines($voucher))) {
            Db::update('shop_vouchers', (int)$voucher->id, ['sent_at' => date('Y-m-d H:i:s')]);
        }
    }

    /** @return list<string> o recado e o código, que a loja não edita no texto do e-mail */
    private static function lines(object $voucher): array
    {
        return array_values(array_filter([
            $voucher->message ? "“{$voucher->message}”" : '',
            'Valor: ' . Money::format(self::left($voucher)) . "\nCódigo: " . self::code($voucher) . "\n" . self::until($voucher->expires_at) . '.',
            'Digite o código no carrinho. Dá para usar aos poucos: o que sobrar continua no vale. Quem tem o código pode gastar, então não passe adiante.',
        ]));
    }

    private static function tell(string $email, string $name, string $type, object $voucher, array $content, array $lines = []): bool
    {
        try {
            $texts = MailTexts::get($type, ['nome' => explode(' ', $type === 'voucher' ? $voucher->to_name : $name)[0], 'de' => $voucher->from_name, 'para' => $voucher->to_name, 'valor' => Money::format(Money::cents($voucher->amount)), 'pedido' => (string)$voucher->number]);
            return $email !== '' && StoreMailer::send($email, $name, $texts['subject'], ['title' => $texts['title'], 'text' => implode("\n\n", [$texts['text'], ...$lines])] + $content);
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'voucher_mail_failed', 'order' => $voucher->number]);
            return false;
        }
    }

    // Painel

    /** @return array{sold:int,used:int,open:int,expired:int} centavos, só de vales pagos */
    public static function totals(): array
    {
        $row = Db::one('SELECT COALESCE(SUM(v.amount),0) sold, COALESCE(SUM(c.used),0) used, COALESCE(SUM(IF(c.cancelled=0 AND c.expires_at>NOW(),c.amount-c.used,0)),0) open, COALESCE(SUM(IF(c.cancelled=0 AND c.expires_at<=NOW(),c.amount-c.used,0)),0) expired FROM shop_vouchers v JOIN shop_credits c ON c.id=v.credit_id');
        return array_map(Money::cents(...), (array)$row);
    }

    /** @return array{0:string,1:array<string,string>} */
    private static function where(string $tab, string $search): array
    {
        $sql = [match ($tab) {
            'pending' => "v.credit_id IS NULL AND o.status='pending'",
            'open' => self::ALIVE,
            'used' => 'c.cancelled=0 AND c.amount<=c.used AND v.closed_at IS NULL',
            'expired' => 'c.cancelled=0 AND c.amount>c.used AND c.expires_at<=NOW()',
            'closed' => "((v.credit_id IS NULL AND o.status IN ('cancelled','refunded')) OR c.cancelled=1 OR (v.closed_at IS NOT NULL AND c.amount<=c.used))",
            default => '1=1',
        }];
        $params = [];
        if ($search !== '') {
            $sql[] = '(o.number LIKE :q OR v.to_name LIKE :q OR v.to_email LIKE :q OR o.customer_name LIKE :q OR o.customer_email LIKE :q OR v.code_end=:end)';
            $params = ['q' => '%' . addcslashes($search, '%_\\') . '%', 'end' => mb_strtoupper(mb_substr(preg_replace('/[^a-z0-9]/i', '', $search), -4))];
        }
        return [' WHERE ' . implode(' AND ', $sql), $params];
    }

    public static function count(string $tab, string $search = ''): int
    {
        [$where, $params] = self::where($tab, $search);
        return (int)Db::value("SELECT COUNT(*) FROM shop_vouchers v JOIN shop_orders o ON o.id=v.order_id LEFT JOIN shop_credits c ON c.id=v.credit_id{$where}", $params);
    }

    /** @return list<object> */
    public static function rows(string $tab, string $search, int $limit, int $offset): array
    {
        [$where, $params] = self::where($tab, $search);
        return Db::all(self::SELECT . "{$where} ORDER BY v.id DESC LIMIT {$limit} OFFSET {$offset}", $params);
    }
}
