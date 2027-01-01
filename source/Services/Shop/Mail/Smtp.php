<?php

declare(strict_types=1);

namespace Source\Services\Shop\Mail;

use PHPMailer\PHPMailer\PHPMailer;
use Source\Platform\Env;

/** Qualquer provedor com SMTP. É separado do e-mail dos pedidos: uma campanha ruim não pode atrapalhar o aviso de uma compra. */
final class Smtp implements Sender
{
    private ?PHPMailer $mail = null;

    public static function ready(): bool
    {
        return Env::get('CAMPAIGN_MAIL_HOST') !== '' && is_email(Env::get('CAMPAIGN_MAIL_FROM'));
    }

    public function real(): bool
    {
        return true;
    }

    public function send(Letter $letter): void
    {
        $mail = $this->mail ??= self::connect();
        $mail->clearAllRecipients();
        $mail->clearReplyTos();
        $mail->clearCustomHeaders();
        try {
            $mail->setFrom(Env::get('CAMPAIGN_MAIL_FROM'), CONF_SITE_NAME);
            if (is_email(CONF_MAIL_SENDER['address'])) {
                $mail->addReplyTo(CONF_MAIL_SENDER['address'], CONF_SITE_NAME);
            }
            $mail->addAddress($letter->email, $letter->name);
            if ($letter->exit !== '') {
                // Saída em um clique (RFC 8058), exigida pelo Gmail de quem envia muito.
                $mail->addCustomHeader('List-Unsubscribe', "<{$letter->exit}>");
                $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
            $mail->Subject = $letter->subject;
            $mail->msgHTML($letter->html);
            $mail->send();
        } catch (\Throwable $exception) {
            $error = $mail->getSMTPInstance()->getError();
            $said = trim(($error['smtp_code'] ?? '') . ' ' . $exception->getMessage());
            // Só o "endereço inexistente" (5.1.x) condena o contato. Outras recusas falam da conta ou da mensagem.
            $gone = (int)($error['smtp_code'] ?? 0) >= 500 && preg_match('/\b5\.1\.\d/', ($error['smtp_code_ex'] ?? '') . ' ' . ($error['detail'] ?? '') . ' ' . $exception->getMessage());
            $this->mail = null;
            throw $gone ? new RefusedException($said, 0, $exception) : new \RuntimeException($said, 0, $exception);
        }
    }

    private static function connect(): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->isHTML();
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 15;
        $mail->SMTPKeepAlive = true;
        $mail->Host = Env::get('CAMPAIGN_MAIL_HOST');
        $mail->Port = (int)Env::get('CAMPAIGN_MAIL_PORT', '587');
        $mail->SMTPAuth = Env::get('CAMPAIGN_MAIL_USER') !== '';
        $mail->Username = Env::get('CAMPAIGN_MAIL_USER');
        $mail->Password = Env::get('CAMPAIGN_MAIL_PASS');
        $mail->SMTPSecure = Env::get('CAMPAIGN_MAIL_SECURE', 'tls');
        if ($mail->SMTPSecure === 'none') {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        return $mail;
    }
}
