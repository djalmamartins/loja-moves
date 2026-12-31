<?php

declare(strict_types=1);

namespace Source\Platform;

use PHPMailer\PHPMailer\PHPMailer;

/** E-mails da própria Moveshop para o lojista. As lojas usam o e-mail de cada uma, não este. Só os comandos enviam. */
final class Mailer
{
    public static function ready(): bool
    {
        return Env::get('PLATFORM_MAIL_HOST') !== '' && filter_var(Env::get('PLATFORM_MAIL_FROM'), FILTER_VALIDATE_EMAIL);
    }

    /** @param list<string> $text parágrafos */
    public static function send(string $email, string $subject, array $text, string $button = '', string $link = ''): void
    {
        if (!self::ready()) {
            throw new PlatformException('O envio de e-mails da plataforma não está configurado.');
        }
        Vendor::load();
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 15;
        $mail->Host = Env::get('PLATFORM_MAIL_HOST');
        $mail->Port = (int)Env::get('PLATFORM_MAIL_PORT', '587');
        $mail->SMTPAuth = Env::admin('PLATFORM_MAIL_USER') !== '';
        $mail->Username = Env::admin('PLATFORM_MAIL_USER');
        $mail->Password = Env::admin('PLATFORM_MAIL_PASS');
        $mail->SMTPSecure = Env::get('PLATFORM_MAIL_SECURE', 'tls');
        if ($mail->SMTPSecure === 'none') {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        $cms = require dirname(__DIR__, 2) . '/config/cms.php';
        $mail->setFrom(Env::get('PLATFORM_MAIL_FROM'), $cms['name']);
        $mail->addAddress($email);
        $mail->Subject = $subject;
        $mail->isHTML();
        $mail->Body = (static function (array $cms, string $subject, array $text, string $button, string $link): string {
            ob_start();
            require dirname(__DIR__, 2) . '/container/central/mail.php';
            return (string)ob_get_clean();
        })($cms, $subject, $text, $button, $link);
        $mail->AltBody = implode("\n\n", array_filter([...$text, $button !== '' ? "{$button}: {$link}" : '']));
        $mail->send();
    }
}
