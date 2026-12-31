<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * A parte do cadastro do lojista que roda fora do servidor web, dentro de "moveshop.php atender": manda os e-mails,
 * passa os cadastros confirmados para a fila de criação e encerra os testes que venceram.
 */
final class Signups
{
    private const TRIES = 5;
    private const WARN_DAYS = 3;

    private static int $swept = 0;
    private static int $mailPause = 0;

    /** Dá um passo. @return bool fez alguma coisa */
    public static function serve(PDO $pdo, Provisioner $shops): bool
    {
        if (time() - self::$swept >= 60) {
            self::$swept = time();
            self::trials($pdo, $shops);
            // Quem não confirmou não vira cliente: o cadastro some. O link de acesso também não fica guardado para sempre.
            $pdo->exec("DELETE FROM signups WHERE status IN ('new','waiting') AND created_at<DATE_SUB(NOW(), INTERVAL 7 DAY)");
            $pdo->exec("UPDATE signups SET result=NULL WHERE result IS NOT NULL AND finished_at<DATE_SUB(NOW(), INTERVAL 7 DAY)");
        }
        return self::invite($pdo) || self::queue($pdo);
    }

    /** O código nasce aqui e só existe no e-mail; no banco fica o embaralhado dele. */
    private static function invite(PDO $pdo): bool
    {
        $row = $pdo->query("SELECT id, name, email, mail_tries FROM signups WHERE status='new' AND (mail_after IS NULL OR mail_after<=NOW()) ORDER BY id LIMIT 1")->fetch();
        if (!$row) {
            return false;
        }
        $code = bin2hex(random_bytes(32));
        $pdo->prepare("UPDATE signups SET status='waiting', code=? WHERE id=?")->execute([hash('sha256', $code), $row->id]);
        try {
            Mailer::send($row->email, 'Confirme o seu e-mail', ["Falta um passo para criar a loja {$row->name}.", 'O endereço abaixo vale por 24 horas. Se não foi você quem pediu, ignore esta mensagem: nada será criado.'], 'Confirmar e criar a loja', self::url("/confirmar/{$code}"));
        } catch (\Throwable $exception) {
            fwrite(STDERR, "Cadastro {$row->id}, e-mail: {$exception->getMessage()}\n");
            $tries = $row->mail_tries + 1;
            $pdo->prepare('UPDATE signups SET status=?, code=NULL, mail_tries=?, mail_after=DATE_ADD(NOW(), INTERVAL ? MINUTE), message=? WHERE id=?')
                ->execute([$tries >= self::TRIES ? 'failed' : 'new', $tries, 2 ** $tries, 'O e-mail de confirmação não saiu. Confira o endereço e o envio de e-mails.', $row->id]);
        }
        return true;
    }

    private static function queue(PDO $pdo): bool
    {
        $row = $pdo->query("SELECT * FROM signups WHERE status='confirmed' ORDER BY id LIMIT 1")->fetch();
        if (!$row) {
            return false;
        }
        $data = json_decode(Vault::open($row->payload), true, 8, JSON_THROW_ON_ERROR);
        try {
            Requests::add($pdo, 'create', $row->slug, "Criar {$row->name}", 'cadastro do lojista', ['name' => $row->name, 'email' => $row->email, 'host' => $data['host'], 'cpf' => $data['cpf'], 'model' => $row->model, 'plan' => $row->plan_id, 'trial' => $data['trial'], 'signup' => (int)$row->id]);
            $pdo->prepare("UPDATE signups SET status='creating', payload=NULL WHERE id=?")->execute([$row->id]);
        } catch (PlatformException $exception) {
            self::fail($pdo, (int)$row->id, $exception->getMessage());
        }
        return true;
    }

    public static function done(PDO $pdo, int $id, string $link, Tenant $tenant, int $days): void
    {
        $pdo->prepare("UPDATE signups SET status='done', payload=NULL, message=NULL, result=?, finished_at=NOW() WHERE id=?")->execute([Vault::seal($link), $id]);
        $email = $pdo->prepare('SELECT email FROM signups WHERE id=?');
        $email->execute([$id]);
        // A loja já existe: um e-mail que falha aqui não pode desfazer a criação.
        self::mail((string)$email->fetchColumn(), "A loja {$tenant->name} está no ar", ["O teste vai até " . date('d/m/Y', strtotime("+{$days} days")) . '.', "Endereço da loja: {$tenant->url()}", 'Para cuidar dos produtos e pedidos, entre no painel com o seu e-mail e a senha que você escolheu.'], 'Abrir o painel', "{$tenant->url()}/painel");
    }

    public static function fail(PDO $pdo, int $id, string $message): void
    {
        $pdo->prepare("UPDATE signups SET status='failed', message=? WHERE id=?")->execute([mb_substr($message, 0, 500), $id]);
    }

    private static function trials(PDO $pdo, Provisioner $shops): void
    {
        foreach ($pdo->query("SELECT slug FROM tenants WHERE status='active' AND trial_ends_on<CURDATE()")->fetchAll() as $row) {
            $shops->endTrial($row->slug);
        }
        $contact = (string)$pdo->query('SELECT contact FROM platform_settings')->fetchColumn();
        $talk = $contact !== '' ? "Para continuar com ela, fale com a gente: {$contact}" : 'Para continuar com ela, responda este e-mail.';
        $rows = $pdo->query("SELECT id, name, owner_email, trial_ends_on, status FROM tenants WHERE (status='suspended' AND trial_ends_on<CURDATE() AND trial_notice<2)"
            . " OR (status='active' AND trial_notice=0 AND trial_ends_on BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL " . self::WARN_DAYS . ' DAY) AND created_at<CURDATE()) LIMIT 50')->fetchAll();
        foreach ($rows as $row) {
            $over = $row->status === Tenant::SUSPENDED;
            $day = date('d/m/Y', strtotime($row->trial_ends_on));
            $sent = self::mail($row->owner_email, $over ? "O teste da loja {$row->name} acabou" : "O teste da loja {$row->name} vai até {$day}", $over
                ? ['A loja saiu do ar, e nada foi apagado: produtos, pedidos e fotos continuam guardados.', $talk]
                : ["Depois de {$day} a loja sai do ar. Nada é apagado.", $talk]);
            if ($sent) {
                $pdo->prepare('UPDATE tenants SET trial_notice=? WHERE id=?')->execute([$over ? 2 : 1, $row->id]);
            }
        }
    }

    /** Com o envio fora do ar, espera dez minutos antes de insistir. */
    private static function mail(string $email, string $subject, array $text, string $button = '', string $link = ''): bool
    {
        if (time() < self::$mailPause) {
            return false;
        }
        try {
            Mailer::send($email, $subject, $text, $button, $link);
            return true;
        } catch (\Throwable $exception) {
            fwrite(STDERR, "E-mail da plataforma: {$exception->getMessage()}\n");
            self::$mailPause = time() + 600;
            return false;
        }
    }

    private static function url(string $path): string
    {
        return Env::get('PLATFORM_SCHEME', 'https') . '://' . Central::signupHost() . $path;
    }
}
