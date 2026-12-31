<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;
use Source\Support\Totp;

/** Quem entra no painel da Moves. Senha e código do celular, sempre os dois. */
final class Team
{
    private const IDLE = 28800;

    public function __construct(private PDO $pdo)
    {
    }

    /** Cria a pessoa ou, se ela já existe, troca a senha e pede o celular de novo. */
    public function invite(string $name, string $email): string
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new PlatformException('Informe um e-mail válido.');
        }
        $password = bin2hex(random_bytes(8));
        $this->pdo->prepare('INSERT INTO platform_admins (name, email, password) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE password=VALUES(password), totp_secret=NULL, totp_on=0, totp_step=0')
            ->execute([trim($name) ?: $email, $email, password_hash($password, PASSWORD_DEFAULT)]);
        return $password;
    }

    /** Pessoa que passou pelas duas etapas, ou nula. */
    public function current(): ?object
    {
        $admin = $this->half();
        return $admin && !empty($_SESSION['second']) ? $admin : null;
    }

    /** Pessoa que já acertou a senha. */
    public function half(): ?object
    {
        if (empty($_SESSION['admin']) || time() - ($_SESSION['seen'] ?? 0) > self::IDLE) {
            unset($_SESSION['admin'], $_SESSION['second']);
            return null;
        }
        $row = $this->pdo->prepare('SELECT * FROM platform_admins WHERE id=?');
        $row->execute([$_SESSION['admin']]);
        $admin = $row->fetch();
        // Trocar a senha derruba as sessões antigas.
        if (!$admin || !hash_equals((string)($_SESSION['mark'] ?? ''), self::mark($admin))) {
            unset($_SESSION['admin'], $_SESSION['second']);
            return null;
        }
        $_SESSION['seen'] = time();
        return $admin;
    }

    public function login(string $email, string $password): void
    {
        $email = mb_strtolower(trim($email));
        $this->limit('ip|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20);
        $this->limit("login|{$email}", 8);
        $row = $this->pdo->prepare('SELECT * FROM platform_admins WHERE email=?');
        $row->execute([$email]);
        $admin = $row->fetch();
        // A conta que não existe demora o mesmo e recebe a mesma resposta.
        $nobody = '$2y$10$HdJ4UUHd6S.JHZZum3FGjOgLx.l2hi5rxVOctg6KDJFGa/6UZfAlm';
        if (!password_verify($password, $admin->password ?? $nobody) || !$admin) {
            throw new PlatformException('E-mail ou senha não conferem.');
        }
        $this->start($admin, false);
    }

    /** Chave que o celular lê. Fica guardada, mas só vale depois do primeiro código certo. */
    public function setup(object $admin): string
    {
        if ($admin->totp_on) {
            throw new PlatformException('O celular já está ligado.');
        }
        if ($admin->totp_secret) {
            return Vault::open($admin->totp_secret);
        }
        $key = Totp::key();
        $this->pdo->prepare('UPDATE platform_admins SET totp_secret=? WHERE id=? AND totp_on=0')->execute([Vault::seal($key), $admin->id]);
        return $key;
    }

    public function second(object $admin, string $code): void
    {
        $this->limit("code|{$admin->id}", 8);
        $step = $admin->totp_secret ? Totp::match(Vault::open($admin->totp_secret), $code) : null;
        $used = $this->pdo->prepare('UPDATE platform_admins SET totp_on=1, totp_step=?, last_login_at=NOW() WHERE id=? AND totp_step<?');
        if (!$step || !$used->execute([$step, $admin->id, $step]) || !$used->rowCount()) {
            throw new PlatformException('O código não confere ou já foi usado. Espere o próximo.');
        }
        $this->start($admin, true);
    }

    public function password(object $admin, string $current, string $new): void
    {
        $this->limit("password|{$admin->id}", 8);
        if (!password_verify($current, $admin->password)) {
            throw new PlatformException('A senha atual não confere.');
        }
        if (mb_strlen($new) < 10 || strlen($new) > 72) {
            throw new PlatformException('A senha nova precisa ter de 10 a 72 caracteres.');
        }
        $admin->password = password_hash($new, PASSWORD_DEFAULT);
        $this->pdo->prepare('UPDATE platform_admins SET password=? WHERE id=?')->execute([$admin->password, $admin->id]);
        $this->start($admin, true);
    }

    private function start(object $admin, bool $second): void
    {
        session_regenerate_id(true);
        $_SESSION = ['admin' => (int)$admin->id, 'second' => $second, 'mark' => self::mark($admin), 'seen' => time()];
    }

    private static function mark(object $admin): string
    {
        return hash('sha256', $admin->password);
    }

    private function limit(string $what, int $times): void
    {
        $id = hash('sha256', $what);
        $this->pdo->exec('DELETE FROM platform_attempts WHERE resets_at<NOW()');
        $this->pdo->prepare('INSERT INTO platform_attempts (id, resets_at) VALUES (?, DATE_ADD(NOW(), INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=attempts+1')->execute([$id]);
        $count = $this->pdo->prepare('SELECT attempts FROM platform_attempts WHERE id=?');
        $count->execute([$id]);
        if ((int)$count->fetchColumn() > $times) {
            throw new PlatformException('Muitas tentativas. Aguarde 15 minutos.');
        }
    }
}
