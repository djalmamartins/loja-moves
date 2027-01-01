<?php

declare(strict_types=1);

namespace Source\Services\Shop\WhatsApp;

use Source\Platform\Env;
use Source\Services\Shop\Store;

/**
 * O provedor em uso. O envio de verdade precisa de três coisas: a Moves liberar na instalação (WHATSAPP_DRIVER=meta),
 * a loja conectar o número dela e alguém ligar o envio no painel. Faltando uma, tudo é simulado.
 */
final class Senders
{
    public const REAL = 'whatsapp.real';
    private static ?Sender $current = null;

    public static function current(): Sender
    {
        return self::$current ?? (self::allowed() && Store::enabled(self::REAL) && Meta::connected() ? new Meta() : new Simulated());
    }

    /** Loja em teste grátis não manda mensagem de verdade. */
    public static function allowed(): bool
    {
        $tenant = defined('CONF_TENANT_INFO') ? CONF_TENANT_INFO : null;
        return Env::get('WHATSAPP_DRIVER') === 'meta' && !$tenant?->trialEndsOn;
    }

    /** Os testes põem aqui um provedor de mentira. */
    public static function use(?Sender $sender): void
    {
        self::$current = $sender;
    }

    /** O máximo que uma loja pode escolher por mês. */
    public static function ceiling(): int
    {
        return max(0, (int)Env::get('WHATSAPP_MONTHLY', '1000'));
    }
}
