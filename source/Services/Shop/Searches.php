<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** O que os clientes procuram na loja. Guarda o termo e a contagem do dia, nunca quem buscou. */
final class Searches
{
    private const KEEP_DAYS = 180;
    private const BOTS = '/bot|crawl|spider|slurp|preview|curl|wget|python|monitor/i';

    public static function record(string $typed, int $results): void
    {
        $term = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $typed)));
        // Quem cola um e-mail, CPF ou telefone na busca não deixa isso guardado.
        if (mb_strlen($term) < 2 || str_contains($term, '@') || strlen(preg_replace('/\D/', '', $term)) >= 8 || is_document($term) || self::bot() || RateLimit::exceeded('search-log', 60, 3600)) {
            return;
        }
        Db::run(
            'INSERT INTO shop_searches (day, term, results) VALUES (CURDATE(), :t, :r) ON DUPLICATE KEY UPDATE hits=hits+1, results=VALUES(results)',
            ['t' => mb_substr($term, 0, 80), 'r' => $results]
        );
    }

    public static function bot(): bool
    {
        $agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        return $agent === '' || preg_match(self::BOTS, $agent) === 1;
    }

    /** @return list<object{term:string,hits:int,results:int,last:string}> $missing traz só as que terminaram sem produto */
    public static function top(int $days, bool $missing, int $limit = 50): array
    {
        // O resultado que conta é o da última busca: cadastrar o produto tira o termo da lista.
        return Db::all(
            'SELECT s.term, SUM(s.hits) hits, MAX(s.day) last, (SELECT l.results FROM shop_searches l WHERE l.term=s.term ORDER BY l.day DESC LIMIT 1) results
             FROM shop_searches s WHERE s.day>DATE_SUB(CURDATE(), INTERVAL :d DAY) GROUP BY s.term' . ($missing ? ' HAVING results=0' : '') . ' ORDER BY hits DESC, last DESC, s.term LIMIT ' . $limit,
            ['d' => $days]
        );
    }

    public static function prune(): void
    {
        Db::run('DELETE FROM shop_searches WHERE day<DATE_SUB(CURDATE(), INTERVAL ' . self::KEEP_DAYS . ' DAY)');
    }
}
