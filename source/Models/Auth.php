<?php

namespace Source\Models;

use Source\Core\Model;
use Source\Core\Session;
use Source\Models\Session\AppLog;
use Source\Support\AppLogger;

/**
 * ERP | Class Auth
 *
 * @author Djalma Martins
 * @package Source\Models
 */
class Auth extends Model
{
    /**
     * Auth constructor.
     */
    public function __construct()
    {
        parent::__construct("users", ["id"], ["email", "document", "password"]);
    }

    /**
     * @return User|null
     */
    public static function user(): ?User
    {
        $session = new Session();
        if (!$session->has("authUser")) {
            return null;
        }
        return (new User())->findById($session->authUser);
    }

    /**
     * @return void
     */
    public static function logout(): void
    {
        $session = new Session();
        $session->unset("authUser")->unset("authSecond");
    }

    /**
     * @param string $email
     * @param string $password
     * @param int $level
     * @return User|null
     */
    public function attempt(string $email, string $password, int $level = 1): ?User
    {
        if(!str_contains($email, '@')){
            $email = clean_document($email);
        }
        $byDocument = !str_contains($email, '@') && preg_match('/\d/', $email);

        if ($byDocument){
            if (!is_document($email)) {
                $this->message->warning("O CPF ou CNPJ informado não é válido");
                return null;
            }
        }elseif (!is_email($email)) {
            $this->message->warning("O e-mail  informado não é válido");
            return null;
        }

        if (!is_passwd($password)) {
            $this->message->warning("A senha informada não é válida");
            return null;
        }

        if ($byDocument){
            $user = (new User())->findByDocument($email);
            if (!$user) {
                $this->message->error("O CPF ou CNPJ informado não está cadastrado");
                return null;
            }
        }else{
            $user = (new User())->findByEmail($email);
            if (!$user) {
                $this->message->error("O e-mail informado não está cadastrado");
                return null;
            }
        }

        if (!passwd_verify($password, $user->password)) {
            $this->message->error("A senha informada não confere");
            return null;
        }

        if ($user->level < $level) {
            $this->message->error("Desculpe, mas você não tem permissão para logar-se aqui");
            return null;
        }

        if (passwd_rehash($user->password)) {
            $user->password = $password;
            $user->save();
        }

        return $user;
    }

    /**
     * @param string $email
     * @param string $password
     * @param bool $save
     * @param int $level
     * @return bool|null
     */
    public function login(string $email, string $password, bool $save = false, int $level = 1): ?bool
    {
        $user = $this->attempt($email, $password, $level);
        if (!$user) {
            AppLogger::log('notice', 'Tentativa de autenticação não concluída', ['event_type' => 'authentication_failed', 'code' => 'AUTH_FAILED', 'identity_hash' => hash('sha256', mb_strtolower(trim($email))), 'status' => 'resolved'], 'authentication');
            return false;
        }

        if ($save) {
            setcookie("authEmail", $email, ['expires' => time() + 604800, 'path' => '/', 'secure' => $this->secureCookie(), 'httponly' => true, 'samesite' => 'Lax']);
        } else {
            setcookie("authEmail", "", ['expires' => time() - 3600, 'path' => '/', 'secure' => $this->secureCookie(), 'httponly' => true, 'samesite' => 'Lax']);
        }

        //LOGIN
        (new AppLog())->register($user->id, "Realizou login");
        // Um login novo passa de novo pela segunda etapa do painel.
        (new Session())->regenerate()->unset("authSecond")->set("authUser", $user->id);
        return true;
    }

    private function secureCookie(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
