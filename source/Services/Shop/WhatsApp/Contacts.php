<?php

declare(strict_types=1);

namespace Source\Services\Shop\WhatsApp;

use Source\Services\Shop\Cart;
use Source\Services\Shop\Db;
use Source\Services\Shop\Store;

/**
 * Quem aceitou receber avisos. Aviso de pedido e lembrete de carrinho são aceites separados,
 * e cada autorização ou saída fica registrada com o texto que a pessoa leu.
 */
final class Contacts
{
    private const LEAVE = ['sair', 'parar', 'pare', 'stop', 'descadastrar'];

    /** As caixas do fechamento. Só as que têm algum aviso ligado, e nunca numa loja aberta ao público que não envia de verdade. @return array<string,string> */
    public static function questions(): array
    {
        if (!Senders::current()->real() && CONF_APP_ENV === 'production') {
            return [];
        }
        $orders = array_filter(['pix', 'paid', 'shipped'], Notices::enabled(...));
        return array_filter([
            'orders' => $orders ? 'Quero receber pelo WhatsApp os avisos deste pedido na ' . CONF_SITE_NAME . '.' : '',
            'marketing' => Notices::enabled('cart') ? 'Se eu não terminar a compra, a ' . CONF_SITE_NAME . ' pode me lembrar do carrinho pelo WhatsApp.' : '',
        ]);
    }

    /** Celular brasileiro com 55 e DDD, ou null. Números antigos chegam da Meta sem o nono dígito. */
    public static function phone(string $typed): ?string
    {
        $digits = (string)preg_replace('/\D/', '', $typed);
        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^[1-9]\d[6-9]\d{7}$/', $digits)) {
            $digits = substr($digits, 0, 2) . '9' . substr($digits, 2);
        }
        return preg_match('/^[1-9]\d9\d{8}$/', $digits) ? '55' . $digits : null;
    }

    public static function find(string $phone): ?object
    {
        return Db::one('SELECT * FROM shop_whatsapp_contacts WHERE phone=:p', ['p' => $phone]);
    }

    /** @param 'orders'|'marketing' $purpose */
    public static function accept(string $phone, string $purpose, string $notice): int
    {
        return Db::transaction(static function () use ($phone, $purpose, $notice): int {
            Db::run('INSERT INTO shop_whatsapp_contacts (phone) VALUES (:p) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)', ['p' => $phone]);
            $contact = self::find($phone);
            if (!$contact->$purpose) {
                Db::update('shop_whatsapp_contacts', (int)$contact->id, [$purpose => 1]);
                self::log((int)$contact->id, $purpose, true, 'checkout', $notice);
            }
            return (int)$contact->id;
        });
    }

    /** @param list<'orders'|'marketing'> $purposes */
    public static function leave(int $id, string $origin, array $purposes = ['orders', 'marketing']): void
    {
        Db::transaction(static function () use ($id, $origin, $purposes): void {
            foreach ($purposes as $purpose) {
                if (Db::run("UPDATE shop_whatsapp_contacts SET {$purpose}=0 WHERE id=:id AND {$purpose}=1", ['id' => $id])->rowCount()) {
                    self::log($id, $purpose, false, $origin, '');
                }
            }
        });
    }

    private static function log(int $id, string $purpose, bool $granted, string $origin, string $notice): void
    {
        Db::insert('shop_whatsapp_consents', ['contact_id' => $id, 'purpose' => $purpose, 'granted' => (int)$granted, 'origin' => $origin, 'notice' => mb_substr($notice, 0, 400)]);
    }

    /** Apaga a pessoa a pedido dela, com as autorizações e os avisos. */
    public static function erase(int $id): void
    {
        Db::run('UPDATE shop_carts SET phone=NULL, updated_at=updated_at WHERE phone=(SELECT phone FROM shop_whatsapp_contacts WHERE id=:id)', ['id' => $id]);
        Db::run('DELETE FROM shop_whatsapp_contacts WHERE id=:id', ['id' => $id]);
    }

    /** Apaga quem encerrou a conta, pelo celular dela e pelos dos pedidos em que pediu avisos. */
    public static function forget(int $userId, string $typed): void
    {
        $phones = array_column(Db::all('SELECT DISTINCT customer_phone FROM shop_orders WHERE user_id=:u AND whatsapp=1', ['u' => $userId]), 'customer_phone');
        foreach (array_unique(array_filter(array_map(self::phone(...), [$typed, ...$phones]))) as $phone) {
            if ($contact = self::find($phone)) {
                self::erase((int)$contact->id);
            }
        }
    }

    /** A caixa do carrinho, gravada enquanto a pessoa preenche. Desmarcar desfaz. */
    public static function cart(Cart $cart, string $typed, bool $accepted): void
    {
        $question = self::questions()['marketing'] ?? null;
        $phone = self::phone($typed);
        $before = $cart->phone();
        if ($accepted && $question && $phone && $cart->count()) {
            self::accept($phone, 'marketing', $question);
            $cart->rememberPhone($phone);
        } elseif ($before !== null) {
            $cart->rememberPhone(null);
        }
        if ($before !== null && $before !== $cart->phone() && ($contact = self::find($before))) {
            self::leave((int)$contact->id, 'checkout', ['marketing']);
        }
    }

    /** O aceite dos avisos do pedido que acabou de ser feito. */
    public static function order(object $order, bool $accepted): void
    {
        $question = self::questions()['orders'] ?? null;
        $phone = self::phone((string)$order->customer_phone);
        if ($accepted && $question && $phone) {
            self::accept($phone, 'orders', $question);
            Db::run('UPDATE shop_orders SET whatsapp=1 WHERE id=:id', ['id' => $order->id]);
        }
    }

    /** O cliente desliga os avisos na página do pedido. */
    public static function leaveOrder(object $order): void
    {
        Db::run('UPDATE shop_orders SET whatsapp=0 WHERE id=:id', ['id' => $order->id]);
        Db::run("UPDATE shop_whatsapp_notices SET status='skipped', reason='O cliente parou os avisos' WHERE order_id=:id AND status='queued'", ['id' => $order->id]);
    }

    /** A resposta pede para sair? Só a palavra sozinha vale: uma frase é conversa. */
    public static function asksToLeave(string $text): bool
    {
        return in_array(trim(mb_strtolower($text), " \t\r\n.!\"'"), self::LEAVE, true);
    }

    /** @return object{orders:int,marketing:int} */
    public static function totals(): object
    {
        return Db::one('SELECT COALESCE(SUM(orders),0) orders, COALESCE(SUM(marketing),0) marketing FROM shop_whatsapp_contacts');
    }
}
