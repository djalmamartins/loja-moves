<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

use Source\Platform\Env;

/** O provedor em uso. Sem AI_DRIVER=claude e a chave, tudo é simulado e nada sai da loja. */
final class Providers
{
    private static ?Provider $current = null;

    /** AI_DRIVER=desligado esconde a IA das telas. */
    public static function on(): bool
    {
        return self::$current !== null || Env::get('AI_DRIVER') !== 'desligado';
    }

    public static function current(): Provider
    {
        return self::$current ??= Env::get('AI_DRIVER') === 'claude' && Env::get('AI_API_KEY') !== '' ? new Claude() : new Simulated();
    }

    /** Os testes põem aqui um provedor de mentira. */
    public static function use(?Provider $provider): void
    {
        self::$current = $provider;
    }
}
