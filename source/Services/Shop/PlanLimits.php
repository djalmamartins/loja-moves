<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Platform\Disk;

/** Limites do plano contratado. Só existem numa loja da plataforma; o que já passou do limite continua funcionando. */
final class PlanLimits
{
    /** @var null|array{products:?int,team:?int,space:?int} */
    private static ?array $limits = null;
    /** Medido uma vez por pedido; cada arquivo novo soma. */
    private static ?int $used = null;

    /** Os testes põem limites sem precisar da plataforma. O espaço é em bytes. */
    public static function use(?int $products, ?int $team, ?int $space = null): void
    {
        self::$limits = ['products' => $products, 'team' => $team, 'space' => $space];
        self::$used = null;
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

    /** Espaço em disco da loja, em bytes. Nulo não limita. */
    public static function space(): ?int
    {
        return self::all()['space'];
    }

    /** @return array{photos:int,videos:int,files:int,used:int,total:int} */
    public static function disk(): array
    {
        $now = Disk::measure(dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR);
        self::$used = $now['used'];
        return $now;
    }

    /** Por que um arquivo deste tamanho não cabe na loja, ou nulo se cabe. Sem tamanho, diz só se o espaço já acabou. */
    public static function full(int $bytes = 1): ?string
    {
        $limit = self::space();
        if ($limit === null || (self::$used ??= self::disk()['used']) + $bytes <= $limit) {
            return null;
        }
        return self::$used >= $limit
            ? 'O espaço da loja acabou: são ' . Disk::size($limit) . '. Apague arquivos que não usa ou contrate mais em Espaço em disco.'
            : 'Este arquivo tem ' . Disk::size($bytes) . ', e a loja só tem ' . Disk::size($limit - self::$used) . ' livres. Apague arquivos que não usa ou contrate mais em Espaço em disco.';
    }

    /** Anota o que entrou, ou o que saiu, sem medir a pasta de novo. */
    public static function changed(int $bytes): void
    {
        if (self::$used !== null) {
            self::$used = max(0, self::$used + $bytes);
        }
    }

    /** O aviso do topo do painel, perto do limite e depois dele. Nulo quando há folga. */
    public static function warning(): ?string
    {
        $limit = self::space();
        // A medição de hora em hora diz se vale a pena olhar a pasta agora.
        if ($limit === null || Disk::percent(CONF_TENANT_INFO->spaceUsed, $limit) < Disk::NEAR) {
            return null;
        }
        $used = self::$used ??= self::disk()['used'];
        return match (true) {
            $used >= $limit => 'O espaço da loja acabou. Ela continua vendendo, mas não recebe fotos nem vídeos novos.',
            Disk::percent($used, $limit) >= Disk::NEAR => 'O espaço da loja está quase no fim: ' . Disk::size($used) . ' de ' . Disk::size($limit) . ' em uso.',
            default => null,
        };
    }

    /** @return array{products:?int,team:?int,space:?int} */
    private static function all(): array
    {
        $tenant = defined('CONF_TENANT_INFO') ? CONF_TENANT_INFO : null;
        return self::$limits ?? ['products' => $tenant?->maxProducts, 'team' => $tenant?->maxTeam, 'space' => $tenant?->maxSpace === null ? null : $tenant->maxSpace * Disk::MB];
    }
}
