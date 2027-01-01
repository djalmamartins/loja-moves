<?php

declare(strict_types=1);

namespace Source\Services\Shop\WhatsApp;

use Source\Services\Shop\Db;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Store;
use Source\Support\AppLogger;

/**
 * A fila dos avisos: cria, confere de novo na hora de enviar e acompanha.
 *
 * Um aviso nunca sai duas vezes. Na dúvida se a Meta entregou, ele é dado como falho em vez de repetido.
 */
final class Notices
{
    public const LABELS = ['queued' => 'Na fila', 'sending' => 'Enviando', 'sent' => 'Enviado', 'delivered' => 'Entregue', 'read' => 'Lido', 'failed' => 'Falhou', 'skipped' => 'Não enviado'];
    /** Os que o lojista liga. "Pronto para retirar" acompanha o de envio. */
    public const SWITCHES = ['pix', 'paid', 'shipped', 'cart'];
    public const DEFAULTS = ['whatsapp.pix.minutes' => 30, 'whatsapp.cart.hours' => 4, 'whatsapp.from' => 9, 'whatsapp.until' => 20, 'whatsapp.monthly' => 300];
    public const PAUSE_DAYS = 7;
    private const ATTEMPTS = 3;
    private const KEEP_DAYS = 180;
    private const GOING = "('queued','sending','sent','delivered','read')";
    private const DONE = "('sent','delivered','read')";

    public static function enabled(string $moment): bool
    {
        return Store::enabled('whatsapp.' . ($moment === 'pickup' ? 'shipped' : $moment) . '.enabled');
    }

    public static function number(string $setting): int
    {
        return (int)Store::setting($setting, (string)self::DEFAULTS[$setting]);
    }

    public static function limit(): int
    {
        return min(Senders::ceiling(), self::number('whatsapp.monthly'));
    }

    /** O próximo momento em que pode sair: agora, ou a abertura do horário. O lembrete de carrinho ainda respeita o domingo. */
    public static function opening(int $time, bool $marketing): int
    {
        [$from, $until] = [self::number('whatsapp.from'), self::number('whatsapp.until')];
        $quiet = $marketing && !Store::enabled('whatsapp.sunday');
        $hour = (int)date('G', $time);
        if ($hour < $from) {
            $time = mktime($from, 0, 0, (int)date('n', $time), (int)date('j', $time), (int)date('Y', $time));
        } elseif ($hour >= $until) {
            $time = mktime($from, 0, 0, (int)date('n', $time), (int)date('j', $time) + 1, (int)date('Y', $time));
        }
        return $quiet && date('w', $time) === '0' ? mktime($from, 0, 0, (int)date('n', $time), (int)date('j', $time) + 1, (int)date('Y', $time)) : $time;
    }

    /** Um aviso que não entra na fila nunca pode derrubar a venda. */
    public static function order(object $order, string $status): void
    {
        $moment = $status === 'shipped' && $order->shipping_provider === 'retirada' ? 'pickup' : $status;
        if (!in_array($moment, ['paid', 'shipped', 'pickup'], true) || empty($order->whatsapp) || !self::enabled($moment)) {
            return;
        }
        try {
            self::put($moment, self::contact($order), "{$moment}|{$order->id}", (int)$order->id);
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'whatsapp_queue_failed', 'order' => $order->number]);
        }
    }

    private static function contact(object $order): ?object
    {
        $phone = Contacts::phone((string)$order->customer_phone);
        $contact = $phone ? Contacts::find($phone) : null;
        return $contact?->orders ? $contact : null;
    }

    private static function put(string $moment, ?object $contact, string $once, ?int $orderId = null, ?int $cartId = null): bool
    {
        if (!$contact) {
            return false;
        }
        $simulated = (int)!Senders::current()->real();
        return Db::run(
            'INSERT IGNORE INTO shop_whatsapp_notices (moment, contact_id, order_id, cart_id, once, simulated, due_at, created_at) VALUES (:m, :c, :o, :k, :u, :s, :d, :n)',
            ['m' => $moment, 'c' => $contact->id, 'o' => $orderId, 'k' => $cartId, 'u' => ($simulated ? 's|' : 'r|') . $once, 's' => $simulated, 'd' => date('Y-m-d H:i:s', self::opening(time(), Texts::marketing($moment))), 'n' => date('Y-m-d H:i:s')]
        )->rowCount() === 1;
    }

    /** Procura Pix parado e carrinho esquecido. Chamado de minuto em minuto. */
    public static function sweep(): void
    {
        $real = (int)Senders::current()->real();
        if (self::enabled('pix')) {
            // Vale a última cobrança do pedido: quem trocou para boleto ou cartão não recebe lembrete de Pix.
            $orders = Db::all(
                "SELECT o.* FROM shop_orders o JOIN shop_payments p ON p.id=(SELECT MAX(x.id) FROM shop_payments x WHERE x.order_id=o.id) AND p.method='pix' AND p.status='pending' AND p.created_at<=DATE_SUB(NOW(), INTERVAL :m MINUTE)
                 WHERE o.status='pending' AND o.whatsapp=1 AND o.expires_at>NOW() AND o.created_at>DATE_SUB(NOW(), INTERVAL 3 DAY)
                 AND NOT EXISTS (SELECT 1 FROM shop_whatsapp_notices n WHERE n.order_id=o.id AND n.moment='pix' AND n.simulated=:s) ORDER BY o.id LIMIT 50",
                ['m' => self::number('whatsapp.pix.minutes'), 's' => 1 - $real]
            );
            foreach ($orders as $order) {
                self::put('pix', self::contact($order), "pix|{$order->id}", (int)$order->id);
            }
        }
        if (self::enabled('cart')) {
            self::carts($real);
        }
    }

    private static function carts(int $real): void
    {
        $pause = self::PAUSE_DAYS;
        $carts = Db::all(
            "SELECT c.id, c.updated_at, w.id contact_id FROM shop_carts c JOIN shop_whatsapp_contacts w ON w.phone=c.phone AND w.marketing=1
             WHERE c.updated_at BETWEEN DATE_SUB(NOW(), INTERVAL {$pause} DAY) AND DATE_SUB(NOW(), INTERVAL :h HOUR)"
            // Quem já foi lembrado por e-mail não é lembrado de novo por aqui. Na simulação ninguém recebe, então não conta.
            . ($real ? " AND (c.reminded_at IS NULL OR c.reminded_at<DATE_SUB(NOW(), INTERVAL {$pause} DAY))" : '') . "
             AND NOT EXISTS (SELECT 1 FROM shop_whatsapp_notices n WHERE n.contact_id=w.id AND n.moment='cart' AND n.simulated=:s AND n.status IN " . self::GOING . " AND n.created_at>DATE_SUB(NOW(), INTERVAL {$pause} DAY))
             ORDER BY c.updated_at DESC LIMIT 50",
            ['h' => self::number('whatsapp.cart.hours'), 's' => 1 - $real]
        );
        $done = [];
        foreach ($carts as $cart) {
            if (isset($done[$cart->contact_id]) || self::bought((int)$cart->id) || !self::leftBehind((int)$cart->id)) {
                continue;
            }
            // A hora do carrinho entra na chave: a mesma parada não gera dois avisos, uma nova pode gerar.
            if (self::put('cart', (object)['id' => $cart->contact_id], "cart|{$cart->id}|" . strtotime($cart->updated_at), null, (int)$cart->id)) {
                $done[$cart->contact_id] = true;
            }
        }
    }

    /** A pessoa comprou nos últimos dias, mesmo por outro carrinho? */
    private static function bought(int $cartId): bool
    {
        return (bool)Db::value(
            'SELECT 1 FROM shop_carts c JOIN shop_orders o ON (o.customer_email=c.email OR o.customer_phone=SUBSTRING(c.phone, 3)) AND o.created_at>=DATE_SUB(NOW(), INTERVAL ' . self::PAUSE_DAYS . ' DAY) WHERE c.id=:c LIMIT 1',
            ['c' => $cartId]
        );
    }

    /** "Camiseta e mais 2 itens", só com o que ainda dá para comprar. */
    private static function leftBehind(int $cartId): string
    {
        $items = Db::all(
            "SELECT p.name, i.quantity FROM shop_cart_items i JOIN shop_variants v ON v.id=i.variant_id AND v.active=1 AND v.stock>v.reserved
             JOIN shop_products p ON p.id=v.product_id AND p.status IN ('active','set') WHERE i.cart_id=:c ORDER BY i.added_at, i.variant_id",
            ['c' => $cartId]
        );
        $more = array_sum(array_map(static fn(object $i): int => (int)$i->quantity, $items)) - 1;
        return $items ? Texts::clean($items[0]->name, 60) . ($more > 0 ? " e mais {$more} " . ($more === 1 ? 'item' : 'itens') : '') : '';
    }

    /** Uma volta da fila. Para em vinte segundos, para o resto da loja não esperar. */
    public static function work(int $limit = 50): int
    {
        // Um processo que morreu no meio pode ou não ter entregado.
        Db::run("UPDATE shop_whatsapp_notices SET status='failed', reason='O envio foi interrompido' WHERE status='sending' AND updated_at<DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        $until = time() + 20;
        $sent = 0;
        foreach (Db::all("SELECT * FROM shop_whatsapp_notices WHERE status='queued' AND due_at<=NOW() ORDER BY due_at, id LIMIT {$limit}") as $notice) {
            if (time() >= $until) {
                break;
            }
            $sent += (int)self::deliver($notice);
        }
        return $sent;
    }

    private static function deliver(object $notice): bool
    {
        $id = (int)$notice->id;
        $opening = self::opening(time(), Texts::marketing($notice->moment));
        if ($opening > time()) {
            Db::run('UPDATE shop_whatsapp_notices SET due_at=:d WHERE id=:id', ['d' => date('Y-m-d H:i:s', $opening), 'id' => $id]);
            return false;
        }
        if (!Db::run("UPDATE shop_whatsapp_notices SET status='sending', attempts=attempts+1 WHERE id=:id AND status='queued'", ['id' => $id])->rowCount()) {
            return false;
        }
        $end = static function (string $status, array $more = []) use ($id): void {
            Db::update('shop_whatsapp_notices', $id, ['status' => $status] + $more);
        };
        try {
            $contact = Db::one('SELECT * FROM shop_whatsapp_contacts WHERE id=:id', ['id' => $notice->contact_id]);
            if ($reason = self::obstacle($notice, $contact)) {
                $end('skipped', ['reason' => $reason]);
                return false;
            }
            [$values, $link] = self::content($notice);
            $end('sending', ['body' => mb_substr(Texts::body($notice->moment, $values), 0, 1100)]);
            $external = Senders::current()->send($contact->phone, $notice->moment, $values, $link);
            $end('sent', ['sent_at' => date('Y-m-d H:i:s'), 'external_id' => $external, 'reason' => '']);
            return true;
        } catch (RetryException $exception) {
            $again = (int)$notice->attempts + 1 < self::ATTEMPTS;
            $end($again ? 'queued' : 'failed', ['reason' => mb_substr($exception->getMessage(), 0, 200)] + ($again ? ['due_at' => date('Y-m-d H:i:s', time() + 600)] : []));
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'whatsapp_send_failed', 'notice' => $id]);
            $end('failed', ['reason' => mb_substr($exception->getMessage(), 0, 200)]);
        }
        return false;
    }

    /** Entre entrar na fila e sair, o cliente pode ter pago, desistido ou pedido para parar. */
    private static function obstacle(object $notice, ?object $contact): ?string
    {
        $real = Senders::current()->real();
        if ((bool)$notice->simulated === $real) {
            return 'O modo de envio mudou';
        }
        if (!self::enabled($notice->moment)) {
            return 'O aviso foi desligado';
        }
        if (strtotime($notice->created_at) < time() - 2 * 86400) {
            return 'Passou da hora';
        }
        $marketing = Texts::marketing($notice->moment);
        if (!$contact || !($marketing ? $contact->marketing : $contact->orders)) {
            return 'O cliente parou os avisos';
        }
        if ($marketing) {
            $cart = Db::one('SELECT * FROM shop_carts WHERE id=:id', ['id' => (int)$notice->cart_id]);
            if (!$cart || $cart->phone !== $contact->phone || $cart->updated_at > $notice->created_at || self::bought((int)$cart->id)) {
                return 'O cliente voltou à loja';
            }
            if (self::leftBehind((int)$cart->id) === '') {
                return 'Os produtos acabaram';
            }
        } else {
            $order = Orders::find((int)$notice->order_id);
            if (!$order?->whatsapp) {
                return 'O cliente parou os avisos';
            }
            if (!in_array($order->status, ['pix' => ['pending'], 'paid' => ['paid', 'processing'], 'shipped' => ['shipped'], 'pickup' => ['shipped']][$notice->moment], true) || ($notice->moment === 'pix' && strtotime($order->expires_at) <= time())) {
                return 'O pedido já mudou de situação';
            }
        }
        if (self::used($real) >= self::limit()) {
            return 'A loja chegou ao limite do mês';
        }
        return $real && !Meta::approved($notice->moment) ? 'A Meta ainda não aprovou este texto' : null;
    }

    /** @return array{0:list<string>,1:string} valores do texto e final do endereço do botão */
    private static function content(object $notice): array
    {
        if ($notice->moment === 'cart') {
            return [[self::leftBehind((int)$notice->cart_id)], self::token((int)$notice->id)];
        }
        $order = Orders::find((int)$notice->order_id);
        $values = [Texts::clean(explode(' ', $order->customer_name)[0], 40), (string)$order->number];
        if ($notice->moment === 'pix') {
            $amount = Db::value("SELECT amount FROM shop_payments WHERE order_id=:o AND method='pix' AND status='pending' ORDER BY id DESC LIMIT 1", ['o' => $order->id]) ?? $order->total;
            array_push($values, Money::format(Money::cents($amount)), date('d/m \à\s H:i', strtotime($order->expires_at)));
        } elseif ($notice->moment === 'shipped') {
            array_push($values, Texts::clean((string)$order->shipping_label) ?: 'transportadora', Texts::clean((string)$order->tracking_code) ?: 'ainda não informado');
        }
        return [$values, $order->public_token];
    }

    /** Quantos já contaram no limite deste mês. Simulado e real não se misturam. */
    public static function used(?bool $real = null, string $moment = ''): int
    {
        return (int)Db::value(
            'SELECT COUNT(*) FROM shop_whatsapp_notices WHERE simulated=:s AND status IN ' . self::DONE . " AND sent_at>=DATE_FORMAT(NOW(),'%Y-%m-01')" . ($moment !== '' ? ' AND moment=:m' : ''),
            ['s' => (int)!($real ?? Senders::current()->real())] + ($moment !== '' ? ['m' => $moment] : [])
        );
    }

    /** Quanto a Meta cobraria pelos avisos do mês, em centavos. */
    public static function cost(): int
    {
        $prices = (require dirname(__DIR__, 4) . '/config/whatsapp.php')['prices'];
        return (int)round(100 * array_sum(array_map(static fn(string $moment): float => self::used(null, $moment) * $prices[Texts::ALL[$moment][2]], array_keys(Texts::ALL))));
    }

    /** O endereço do lembrete traz só o número do aviso, assinado. */
    public static function token(int $id): string
    {
        return $id . '-' . substr(hash_hmac('sha256', "whatsapp-carrinho|{$id}", (string)getenv('APP_KEY')), 0, 40);
    }

    public static function cartOf(string $token): ?int
    {
        if (!preg_match('/^(\d{1,10})-[a-f0-9]{40}$/', $token, $part) || !hash_equals(self::token((int)$part[1]), $token)) {
            return null;
        }
        $cart = Db::value("SELECT cart_id FROM shop_whatsapp_notices WHERE id=:id AND moment='cart' AND created_at>DATE_SUB(NOW(), INTERVAL 30 DAY)", ['id' => (int)$part[1]]);
        return $cart ? (int)$cart : null;
    }

    /** O que a Meta conta depois do envio: entregas, falhas e respostas de quem quer parar. */
    public static function receive(array $payload): void
    {
        foreach ((array)($payload['entry'] ?? []) as $entry) {
            foreach ((array)($entry['changes'] ?? []) as $change) {
                $value = (array)($change['value'] ?? []);
                if ((string)($value['metadata']['phone_number_id'] ?? '') !== Meta::phoneId()) {
                    continue;
                }
                array_map(self::follow(...), array_filter((array)($value['statuses'] ?? []), 'is_array'));
                array_map(self::hear(...), array_filter((array)($value['messages'] ?? []), 'is_array'));
                foreach (array_filter((array)($value['user_preferences'] ?? []), 'is_array') as $choice) {
                    if (($choice['value'] ?? '') === 'stop' && ($contact = self::who($choice, 'wa_id', 'user_id'))) {
                        Contacts::leave((int)$contact->id, 'whatsapp', ['marketing']);
                    }
                }
            }
        }
    }

    private static function follow(array $status): void
    {
        $notice = Db::one('SELECT * FROM shop_whatsapp_notices WHERE external_id=:e', ['e' => (string)($status['id'] ?? '')]);
        if (!$notice) {
            return;
        }
        if (is_string($status['recipient_user_id'] ?? null)) {
            Db::run('UPDATE shop_whatsapp_contacts SET meta_user=:u WHERE id=:id', ['u' => mb_substr($status['recipient_user_id'], 0, 160), 'id' => $notice->contact_id]);
        }
        // Os avisos chegam fora de ordem: nada volta para trás.
        $before = ['sent' => "('sending')", 'delivered' => "('sending','sent')", 'read' => "('sending','sent','delivered')", 'failed' => "('sending','sent')"][$status['status'] ?? ''] ?? null;
        if (!$before) {
            return;
        }
        $code = (int)($status['errors'][0]['code'] ?? 0);
        Db::run("UPDATE shop_whatsapp_notices SET status=:s, reason=:r WHERE id=:id AND status IN {$before}", ['s' => $status['status'], 'r' => $status['status'] === 'failed' ? Meta::explain($code) : '', 'id' => $notice->id]);
        if ($code === Meta::STOPPED) {
            Contacts::leave((int)$notice->contact_id, 'whatsapp', ['marketing']);
        }
    }

    private static function hear(array $message): void
    {
        $text = (string)($message['text']['body'] ?? $message['button']['text'] ?? '');
        $stop = ($message['button']['payload'] ?? '') === Texts::STOP_CODE;
        if (!$stop && !Contacts::asksToLeave($text)) {
            return;
        }
        $answered = (string)($message['context']['id'] ?? '');
        $contact = self::who($message, 'from', 'from_user_id') ?? ($answered !== '' ? Db::one('SELECT c.* FROM shop_whatsapp_contacts c JOIN shop_whatsapp_notices n ON n.contact_id=c.id WHERE n.external_id=:e', ['e' => $answered]) : null);
        if ($contact) {
            Contacts::leave((int)$contact->id, 'whatsapp', $stop ? ['marketing'] : ['orders', 'marketing']);
        }
    }

    /** Quem usa nome de usuário no WhatsApp pode chegar sem o número, só com um código. */
    private static function who(array $data, string $number, string $user): ?object
    {
        $phone = Contacts::phone(is_scalar($data[$number] ?? null) ? (string)$data[$number] : '');
        $code = is_string($data[$user] ?? null) ? $data[$user] : '';
        return ($phone ? Contacts::find($phone) : null) ?? ($code !== '' ? Db::one('SELECT * FROM shop_whatsapp_contacts WHERE meta_user=:u', ['u' => $code]) : null);
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private static function filter(string $moment, string $status): array
    {
        $where = array_filter(['m' => isset(Texts::ALL[$moment]) ? 'n.moment=:m' : '', 's' => isset(self::LABELS[$status]) ? 'n.status=:s' : '']);
        return [$where ? implode(' AND ', $where) : '1=1', array_intersect_key(['m' => $moment, 's' => $status], $where)];
    }

    public static function count(string $moment = '', string $status = ''): int
    {
        [$where, $params] = self::filter($moment, $status);
        return (int)Db::value("SELECT COUNT(*) FROM shop_whatsapp_notices n WHERE {$where}", $params);
    }

    /** @return list<object> */
    public static function rows(string $moment, string $status, int $limit, int $offset): array
    {
        [$where, $params] = self::filter($moment, $status);
        return Db::all("SELECT n.*, c.phone, o.number, o.customer_name FROM shop_whatsapp_notices n JOIN shop_whatsapp_contacts c ON c.id=n.contact_id LEFT JOIN shop_orders o ON o.id=n.order_id WHERE {$where} ORDER BY n.id DESC LIMIT {$limit} OFFSET {$offset}", $params);
    }

    public static function prune(): void
    {
        Db::run('DELETE FROM shop_whatsapp_notices WHERE created_at<DATE_SUB(NOW(), INTERVAL ' . self::KEEP_DAYS . ' DAY)');
    }
}
