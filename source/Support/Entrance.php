<?php

declare(strict_types=1);

namespace Source\Support;

use Source\Core\Session;

/** Quem abre um link do painel sem ter entrado passa pelo login e depois cai no link que tentou abrir. */
class Entrance
{
    private const HOME = '/painel/dash';
    private const MINUTES = 30;

    /** Guarda o endereço pedido. Só vale página aberta no navegador: avisos buscados por trás e envios não contam. */
    public static function remember(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || self::background() || !str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html')) {
            return;
        }
        $base = rtrim((string)parse_url(url(), PHP_URL_PATH), '/');
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        $address = self::safe($base !== '' && str_starts_with($uri, $base . '/') ? substr($uri, strlen($base)) : $uri);
        if ($address !== null) {
            (new Session())->set('panelBack', ['address' => $address, 'at' => time()]);
        }
    }

    /** O destino depois do login. Vale uma vez só. */
    public static function take(): string
    {
        $session = new Session();
        $back = $session->has('panelBack') ? (object)$session->panelBack : null;
        $session->unset('panelBack');
        $recent = $back && (int)($back->at ?? 0) > time() - self::MINUTES * 60;
        return ($recent ? self::safe((string)($back->address ?? '')) : null) ?? self::HOME;
    }

    public static function forget(): void
    {
        (new Session())->unset('panelBack');
    }

    /** Aceita só endereço de dentro do painel, para o login nunca levar a outro site. */
    public static function safe(string $address): ?string
    {
        if (strlen($address) > 1000 || preg_match('~[\\\\\x00-\x20\x7f]|//|\.\.~', $address) || !preg_match('~^/painel/[^?#]~', $address)) {
            return null;
        }
        return preg_match('~^/painel/(?:login|sair|logoff|ops)(?:[/?#]|$)~', $address) ? null : $address;
    }

    public static function background(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }
}
