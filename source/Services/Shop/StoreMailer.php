<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Core\View;
use Source\Support\AppLogger;
use Source\Support\Email;

/** E-mails da loja que não são sobre o andamento de um pedido: lembrete, avise-me e pedido de avaliação. */
final class StoreMailer
{
    /** @param array{title:string,text:string,button:string,link:string,items?:list<object>,optout?:bool} $content */
    public static function send(string $email, string $name, string $subject, array $content): bool
    {
        try {
            return (new Email())->bootstrap($subject, self::render($email, $content), $email, $name)->queue();
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'store_mail_failed']);
            return false;
        }
    }

    public static function render(string $email, array $content): string
    {
        return (new View(moves_container_path('mail', 'default')))->render('notice', $content + [
            'items' => [], 'optoutLink' => empty($content['optout']) ? null : url('/lembretes/' . self::optoutToken($email)), 'footer' => MailTexts::footer(),
        ]);
    }

    /** O link de saída leva só o hash do e-mail, assinado, para ninguém tirar outra pessoa da lista. */
    public static function optoutToken(string $email): string
    {
        $hash = self::hash($email);
        return $hash . self::signature($hash);
    }

    public static function optout(string $token): bool
    {
        if (!self::validOptout($token)) {
            return false;
        }
        Db::run('INSERT INTO shop_mail_optouts (email_hash) VALUES (:h) ON DUPLICATE KEY UPDATE created_at=NOW()', ['h' => substr($token, 0, 64)]);
        return true;
    }

    public static function validOptout(string $token): bool
    {
        return preg_match('/^[a-f0-9]{96}$/', $token) && hash_equals(self::signature(substr($token, 0, 64)), substr($token, 64));
    }

    public static function optedOut(string $email): bool
    {
        return (bool)Db::value('SELECT 1 FROM shop_mail_optouts WHERE email_hash=:h', ['h' => self::hash($email)]);
    }

    private static function hash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    private static function signature(string $hash): string
    {
        return substr(hash_hmac('sha256', "optout|{$hash}", (string)getenv('APP_KEY')), 0, 32);
    }
}
