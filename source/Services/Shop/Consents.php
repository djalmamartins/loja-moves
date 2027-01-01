<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * A escolha de cookies de cada visitante, por finalidade. A lei pede que a loja consiga provar o aceite (LGPD, art. 8º, parágrafo 2º).
 */
final class Consents
{
    /** Finalidade => nome e explicação do aviso. */
    public const PURPOSES = [
        'analytics' => ['Medição de visitas', 'Mostra à loja quais páginas são vistas e de onde vêm as visitas.'],
        'ads' => ['Anúncios', 'Mostra à loja quais anúncios trazem vendas e permite anunciar de novo para quem visitou.'],
    ];

    /** Serviço (chave de Tracking::NONE) => nome, finalidades, cookies e endereço da política dele. O Tag Manager pode levar programas dos dois tipos, então só entra com os dois aceites. */
    public const SERVICES = [
        'ga4' => ['Google Analytics', ['analytics'], '_ga, até 2 anos', 'https://policies.google.com/privacy?hl=pt-BR'],
        'gtm' => ['Google Tag Manager', ['analytics', 'ads'], 'depende dos serviços que a loja liga nele', 'https://policies.google.com/privacy?hl=pt-BR'],
        'ads' => ['Google Ads', ['ads'], '_gcl, até 90 dias', 'https://policies.google.com/privacy?hl=pt-BR'],
        'pixel' => ['Meta (Facebook e Instagram)', ['ads'], '_fbp e _fbc, até 90 dias', 'https://www.facebook.com/privacy/policy'],
        'tiktok' => ['TikTok', ['ads'], '_ttp e ttcsid, até 13 meses', 'https://www.tiktok.com/legal/privacy-policy-row?lang=pt-BR'],
        'pinterest' => ['Pinterest', ['ads'], '_pin_unauth e _epik, até 1 ano', 'https://policy.pinterest.com/pt-br/privacy-policy'],
    ];

    /** Meses em que a escolha vale. Depois, o aviso volta. */
    public const MONTHS = 12;
    private const KEEP_MONTHS = 24;

    /** @return list<string> os serviços ligados na loja, na ordem de SERVICES */
    public static function services(?array $ids = null): array
    {
        $ids ??= Tracking::ids();
        return array_values(array_filter(array_keys(self::SERVICES), static fn(string $key): bool => ($ids[$key] ?? '') !== ''));
    }

    /** @return array<string,list<string>> finalidade => nomes dos serviços, só as que a loja usa */
    public static function purposes(?array $ids = null): array
    {
        $purposes = [];
        foreach (self::PURPOSES as $purpose => $_) {
            foreach (self::services($ids) as $key) {
                if (in_array($purpose, self::SERVICES[$key][1], true)) {
                    $purposes[$purpose][] = self::SERVICES[$key][0];
                }
            }
        }
        return $purposes;
    }

    /** Muda quando a loja liga ou desliga um serviço: quem aceitou uma lista não aceitou a outra, então o aviso volta. */
    public static function version(?array $ids = null): string
    {
        return implode(',', self::services($ids));
    }

    /** @param array<string,mixed> $choice */
    public static function record(string $visitor, array $choice): void
    {
        $purposes = self::purposes();
        if (!$purposes || !preg_match('/^[a-f0-9]{32}$/', $visitor)) {
            return;
        }
        $accepted = static fn(string $purpose): int => isset($purposes[$purpose]) && ($choice[$purpose] ?? '') === '1' ? 1 : 0;
        Db::insert('shop_consents', ['visitor' => $visitor, 'analytics' => $accepted('analytics'), 'ads' => $accepted('ads'), 'services' => self::version()]);
    }

    /** @return object{total:int,every:int,none:int} escolhas dos últimos 30 dias */
    public static function totals(): object
    {
        $every = implode(' AND ', array_map(static fn(string $purpose): string => "{$purpose}=1", array_keys(self::purposes() ?: self::PURPOSES)));
        return Db::one("SELECT COUNT(*) total, COALESCE(SUM({$every}),0) `every`, COALESCE(SUM(analytics=0 AND ads=0),0) none FROM shop_consents WHERE created_at>=DATE_SUB(NOW(), INTERVAL 30 DAY)");
    }

    /** @return list<object> o histórico de um registro, do mais novo para o mais antigo */
    public static function history(string $visitor): array
    {
        return Db::all('SELECT * FROM shop_consents WHERE visitor=:v ORDER BY id DESC LIMIT 20', ['v' => strtolower(trim($visitor))]);
    }

    public static function prune(): void
    {
        Db::run('DELETE FROM shop_consents WHERE created_at<DATE_SUB(NOW(), INTERVAL ' . self::KEEP_MONTHS . ' MONTH)');
    }
}
