<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Core\Session;
use Source\Core\View;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Shop\WhatsApp\Contacts as WhatsAppContacts;
use Source\Support\Email;

/** Conta do cliente. Usa a mesma tabela de usuários do Organic Code, com o papel "user". */
final class Customers
{
    private const RESET_MINUTES = 60;

    public static function login(string $email, string $password): User
    {
        $email = mb_strtolower(trim($email));
        if (RateLimit::exceeded('login', 20, 900) || RateLimit::exceeded('login', 8, 900, $email)) {
            throw new ShopException('Muitas tentativas. Aguarde 15 minutos ou crie uma nova senha.');
        }
        $auth = new Auth();
        // A resposta é a mesma para e-mail inexistente e senha errada, para não revelar quem tem conta.
        if (!is_email($email) || !$auth->login($email, $password)) {
            throw new ShopException('E-mail ou senha incorretos.');
        }
        return Auth::user();
    }

    /** @param array{name:string,email:string,document:string,phone:?string} $person */
    public static function register(array $person, string $password): User
    {
        if (RateLimit::exceeded('register', 10, 3600)) {
            throw new ShopException('Muitos cadastros a partir desta conexão. Tente mais tarde.');
        }
        if (mb_strlen($password) < CONF_PASSWD_MIN_LEN || mb_strlen($password) > CONF_PASSWD_MAX_LEN) {
            throw new ShopException('A senha precisa ter de ' . CONF_PASSWD_MIN_LEN . ' a ' . CONF_PASSWD_MAX_LEN . ' caracteres.');
        }
        [$first, $last] = array_pad(explode(' ', $person['name'], 2), 2, '');
        $user = (new User())->bootstrap($first, $last, $person['email'], $person['document'], $password);
        $user->phone_cell = $person['phone'];
        $user->level = 1;
        if (!$user->save()) {
            throw new ShopException('Não foi possível criar a conta. Se você já tem cadastro com este e-mail ou CPF, entre ou crie uma nova senha.');
        }
        Db::run("INSERT IGNORE INTO access_user_roles (user_id, role_id) SELECT :u, id FROM access_roles WHERE slug='user'", ['u' => $user->id]);
        (new Session())->regenerate()->set('authUser', $user->id);
        return $user;
    }

    /** Apaga a conta a pedido do cliente. Os pedidos ficam, porque a lei fiscal manda guardar; o resto sai junto com a conta. */
    public static function erase(int $id): void
    {
        $user = Db::one('SELECT u.id, u.email, u.phone_cell FROM users u WHERE u.id=:id AND NOT ' . CustomerList::TEAM, ['id' => $id]);
        if (!$user) {
            throw new ShopException('Esta conta não é de um cliente.');
        }
        $open = Db::value("SELECT number FROM shop_orders WHERE user_id=:u AND status IN ('pending','paid','processing','shipped') LIMIT 1", ['u' => $id]);
        if ($open) {
            throw new ShopException("O pedido {$open} ainda está em andamento. Termine ou cancele antes de apagar a conta.");
        }
        $return = Returns::openOf($id, $user->email);
        if ($return) {
            throw new ShopException("A devolução {$return} ainda está em andamento. Conclua antes de apagar a conta.");
        }
        Db::transaction(static function () use ($user): void {
            $contact = Db::value('SELECT id FROM shop_subscribers WHERE email=:e', ['e' => $user->email]);
            if ($contact) {
                Contacts::erase((int)$contact);
            }
            SaleLinks::forget((int)$user->id, $user->email);
            Returns::forget((int)$user->id, $user->email);
            $phone = (string)preg_replace('/\D/', '', (string)$user->phone_cell);
            Db::run("DELETE FROM shop_ai_chats WHERE contact IN (:e, :p, :c) AND contact<>''", ['e' => $user->email, 'p' => $phone, 'c' => $phone === '' ? '' : "55{$phone}"]);
            WhatsAppContacts::forget((int)$user->id, (string)$user->phone_cell);
            foreach (['shop_carts WHERE email=:e', 'shop_stock_alerts WHERE email=:e', 'mail_queue WHERE recipient_email=:e'] as $rest) {
                Db::run("DELETE FROM {$rest}", ['e' => $user->email]);
            }
            // O vale-presente é dinheiro de quem tem o código: sai da conta e continua valendo. O recado e o e-mail de terceiros saem.
            Db::run("UPDATE shop_credits SET user_id=NULL WHERE user_id=:u AND source='presente'", ['u' => $user->id]);
            Db::run('UPDATE shop_vouchers v JOIN shop_orders o ON o.id=v.order_id SET v.message=NULL, v.to_email=NULL WHERE o.user_id=:u OR o.customer_email=:e OR v.to_email=:t', ['u' => $user->id, 'e' => $user->email, 't' => $user->email]);
            Db::run('DELETE FROM users WHERE id=:id', ['id' => $user->id]);
        });
    }

    /** Envia o link quando a conta existe. Quem chama responde sempre a mesma coisa. */
    public static function requestReset(string $email): void
    {
        $email = mb_strtolower(trim($email));
        if (RateLimit::exceeded('reset', 10, 3600) || RateLimit::exceeded('reset', 3, 3600, $email)) {
            return;
        }
        $user = Db::one('SELECT id, first_name, email FROM users WHERE email=:e', ['e' => $email]);
        if (!$user) {
            return;
        }
        $code = bin2hex(random_bytes(32));
        Db::run('UPDATE users SET forget=:f WHERE id=:id', ['f' => hash('sha256', $code) . '|' . (time() + self::RESET_MINUTES * 60), 'id' => $user->id]);
        $html = (new View(moves_container_path('mail', 'default')))->render('forget', [
            'first_name' => $user->first_name, 'forget_link' => url("/conta/nova-senha/{$code}"), 'minutes' => self::RESET_MINUTES,
        ]);
        (new Email())->bootstrap('Crie uma nova senha', $html, $user->email, $user->first_name)->queue();
    }

    /** Endereço, válido por sete dias, em que alguém da equipe da loja escolhe a senha. Só para os comandos. */
    public static function invite(string $email): ?string
    {
        $id = Db::value('SELECT id FROM users WHERE email=:e AND level>=5', ['e' => mb_strtolower(trim($email))]);
        if (!$id) {
            return null;
        }
        $code = bin2hex(random_bytes(32));
        Db::run('UPDATE users SET forget=:f WHERE id=:id', ['f' => hash('sha256', $code) . '|' . (time() + 7 * 86400), 'id' => $id]);
        return url("/conta/nova-senha/{$code}");
    }

    public static function resetIsValid(string $code): bool
    {
        return self::resetOwner($code) !== null;
    }

    public static function resetPassword(string $code, string $password): void
    {
        if (mb_strlen($password) < CONF_PASSWD_MIN_LEN || mb_strlen($password) > CONF_PASSWD_MAX_LEN) {
            throw new ShopException('A senha precisa ter de ' . CONF_PASSWD_MIN_LEN . ' a ' . CONF_PASSWD_MAX_LEN . ' caracteres.');
        }
        $id = self::resetOwner($code) ?? throw new ShopException('Este link venceu ou já foi usado. Peça um novo.');
        Db::run('UPDATE users SET password=:p, forget=NULL WHERE id=:id', ['p' => passwd($password), 'id' => $id]);
        (new Session())->regenerate()->set('authUser', $id);
    }

    private static function resetOwner(string $code): ?int
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $code)) {
            return null;
        }
        $row = Db::one('SELECT id, forget FROM users WHERE forget LIKE :f', ['f' => hash('sha256', $code) . '|%']);
        return $row && (int)substr($row->forget, 65) >= time() ? (int)$row->id : null;
    }
}
