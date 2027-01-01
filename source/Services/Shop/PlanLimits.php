<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Limites do plano contratado. Só existem numa loja da plataforma; o que já passou do limite continua funcionando. */
final class PlanLimits
{
    /** @var null|array{products:?int,team:?int} */
    private static ?array $limits = null;

    /** Os testes põem limites sem precisar da plataforma. */
    public static function use(?int $products, ?int $team): void
    {
        self::$limits = ['products' => $products, 'team' => $team];
    }

    /** Arquivado não conta. */
    public static function products(int $more = 1): void
    {
        $limit = self::all()['products'];
        if ($limit !== null && $more > 0 && (int)Db::value("SELECT COUNT(*) FROM shop_products WHERE status<>'archived'") + $more > $limit) {
            throw new ShopException('O seu plano vai até ' . number_format($limit, 0, ',', '.') . ' produtos. Arquive algum ou mude de plano em Mensalidade.');
        }
    }

    /** Quantos produtos ainda cabem no plano, ou null sem limite. */
    public static function room(): ?int
    {
        $limit = self::all()['products'];
        return $limit === null ? null : max(0, $limit - (int)Db::value("SELECT COUNT(*) FROM shop_products WHERE status<>'archived'"));
    }

    /** Conta quem entra no painel, não os clientes da loja. */
    public static function team(): void
    {
        $limit = self::all()['team'];
        if ($limit !== null && (int)Db::value("SELECT COUNT(*) FROM users u WHERE u.status<>'trash' AND " . CustomerList::TEAM) >= $limit) {
            throw new ShopException('O seu plano vai até ' . ($limit === 1 ? '1 pessoa' : "{$limit} pessoas") . ' na equipe. Mude de plano em Mensalidade para incluir mais.');
        }
    }

    /** @return array{products:?int,team:?int} */
    private static function all(): array
    {
        $tenant = defined('CONF_TENANT_INFO') ? CONF_TENANT_INFO : null;
        return self::$limits ?? ['products' => $tenant?->maxProducts, 'team' => $tenant?->maxTeam];
    }
}
