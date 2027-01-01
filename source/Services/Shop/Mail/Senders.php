<?php

declare(strict_types=1);

namespace Source\Services\Shop\Mail;

use Source\Platform\Env;

/** O provedor em uso. Sem CAMPAIGN_MAIL_DRIVER=smtp e os dados dele, tudo é simulado. */
final class Senders
{
    private static ?Sender $current = null;

    public static function current(): Sender
    {
        return self::$current ??= Env::get('CAMPAIGN_MAIL_DRIVER') === 'smtp' && Smtp::ready() ? new Smtp() : new Simulated();
    }

    /** Os testes põem aqui um provedor de mentira. */
    public static function use(?Sender $sender): void
    {
        self::$current = $sender;
    }

    public static function monthly(): int
    {
        return max(0, (int)Env::get('CAMPAIGN_MAIL_MONTHLY', '10000'));
    }

    /** Pausa entre dois envios, em microssegundos. Cada provedor tem um limite por segundo. */
    public static function pause(): int
    {
        return self::current()->real() ? intdiv(1000000, max(1, min(50, (int)Env::get('CAMPAIGN_MAIL_PER_SECOND', '5')))) : 0;
    }
}
