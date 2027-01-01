<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

use Source\Platform\Env;
use Source\Services\Shop\Db;

/** Quanto a loja já usou no mês e quanto o plano deixa. O teste simulado não gasta o limite de verdade. */
final class Usage
{
    public const PRODUCT = 'product';
    /** Uma conversa inteira conta uma vez. */
    public const CHAT = 'chat';
    private const DEFAULTS = [self::PRODUCT => ['AI_PRODUCTS_MONTHLY', '30'], self::CHAT => ['AI_CHATS_MONTHLY', '30']];

    /** @var array<string,int>|null */
    private static ?array $fake = null;

    /** Limites fixos, para os testes. */
    public static function use(?array $limits): void
    {
        self::$fake = $limits;
    }

    /** Por mês. Vale o plano da loja; fora da plataforma ou sem plano, a linha do .env. */
    public static function limit(string $kind): int
    {
        $plan = defined('CONF_TENANT_INFO') ? CONF_TENANT_INFO->ai[$kind] ?? null : null;
        return max(0, self::$fake[$kind] ?? $plan ?? (int)Env::get(...self::DEFAULTS[$kind]));
    }

    public static function used(string $kind): int
    {
        return (int)Db::value('SELECT COUNT(*) FROM shop_ai_usage WHERE kind=:k AND simulated=:s AND created_at>=:m', ['k' => $kind, 's' => Providers::current()->real() ? 0 : 1, 'm' => date('Y-m-01')]);
    }

    public static function left(string $kind): int
    {
        return max(0, self::limit($kind) - self::used($kind));
    }

    /** Conta antes de chamar a IA, para dois pedidos juntos não passarem do limite. Devolve null quando acabou. */
    public static function take(string $kind, ?int $userId = null): ?int
    {
        $id = Db::insert('shop_ai_usage', ['kind' => $kind, 'simulated' => Providers::current()->real() ? 0 : 1, 'user_id' => $userId]);
        if (self::used($kind) > self::limit($kind)) {
            self::giveBack($id);
            return null;
        }
        return $id;
    }

    public static function done(int $id, Answer $answer): void
    {
        Db::run('UPDATE shop_ai_usage SET model=:m, input_tokens=input_tokens+:i, output_tokens=output_tokens+:o WHERE id=:id', ['m' => mb_substr($answer->model, 0, 80), 'i' => $answer->input, 'o' => $answer->output, 'id' => $id]);
    }

    /** Sem resposta, o uso não conta. */
    public static function giveBack(int $id): void
    {
        Db::run('DELETE FROM shop_ai_usage WHERE id=:i', ['i' => $id]);
    }
}
