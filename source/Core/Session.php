<?php

namespace Source\Core;

use Source\Support\Message;

/**
 * ERP by MOVES | Class Session
 *
 * @author Djalma Martins
 * @package Source\Core
 */
class Session
{
    /**
     * Session constructor.
     */
    public function __construct()
    {
        if (!session_id()) {
            $forwardedProto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwardedProto === 'https';
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            if (CONF_TENANT !== '') {
                // Cada loja guarda as próprias sessões: o acesso de uma nunca vale em outra.
                ini_set('session.save_handler', 'files');
                session_save_path(dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/sessions');
                ini_set('session.use_strict_mode', '1');
                ini_set('session.gc_probability', '1');
                ini_set('session.gc_divisor', '500');
                // Oito horas paradas. O padrão do PHP, 24 minutos, derrubava quem deixava um cadastro aberto.
                ini_set('session.gc_maxlifetime', '28800');
                // Com este prefixo o navegador recusa um cookie plantado por outra loja do mesmo domínio.
                session_name($secure ? '__Host-loja' : 'loja');
            }
            session_start();
        }
    }

    /**
     * @param $name
     * @return null|mixed
     */
    public function __get($name)
    {
        if (!empty($_SESSION[$name])) {
            return $_SESSION[$name];
        }
        return null;
    }

    /**
     * @param $name
     * @return bool
     */
    public function __isset($name)
    {
        return $this->has($name);
    }

    /**
     * @return null|object
     */
    public function all(): ?object
    {
        return (object)$_SESSION;
    }

    /**
     * @param string $key
     * @param mixed $value
     * @return Session
     */
    public function set(string $key, $value): Session
    {
        $_SESSION[$key] = (is_array($value) ? (object)$value : $value);
        return $this;
    }

    /**
     * @param string $key
     * @return Session
     */
    public function unset(string $key): Session
    {
        unset($_SESSION[$key]);
        return $this;
    }

    /**
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    /**
     * Troca o número da sessão. O antigo fica vazio até a limpeza, sem dar acesso a nada: se fosse apagado, um pedido
     * que já estava a caminho com ele receberia um número novo e derrubaria o login que acabou de acontecer.
     *
     * @return Session
     */
    public function regenerate(): Session
    {
        $data = $_SESSION;
        $_SESSION = [];
        session_regenerate_id();
        $_SESSION = $data;
        return $this;
    }

    /**
     * @return Session
     */
    public function destroy(): Session
    {
        session_destroy();
        return $this;
    }

    /**
     * @return null|Message
     */
    public function flash(): ?Message
    {
        if ($this->has("flash")) {
            $flash = $this->flash;
            $this->unset("flash");
            return $flash;
        }
        return null;
    }

    /**
     * CSRF Token
     */
    public function csrf(): void
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }
}
