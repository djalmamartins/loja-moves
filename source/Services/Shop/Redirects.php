<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Endereços antigos que levam para uma página nova, para quem trouxe a loja de outra plataforma.
 * Só valem quando a página pedida não existe, então nunca tomam o lugar de uma página da loja.
 */
final class Redirects
{
    public const KINDS = ['exact' => 'Só este endereço', 'prefix' => 'Ele e tudo dentro dele'];

    /** Caminho sem domínio nem barra final. A parte depois de "?" fica, porque plataformas antigas põem o produto ali. */
    public static function normalize(string $address): string
    {
        $parts = parse_url(trim($address));
        if ($parts === false) {
            return '';
        }
        $path = '/' . trim(rawurldecode($parts['path'] ?? ''), '/');
        $base = rtrim((string)parse_url(url(), PHP_URL_PATH), '/');
        if ($base !== '' && str_starts_with("{$path}/", "{$base}/")) {
            $path = '/' . ltrim(substr($path, strlen($base)), '/');
        }
        $path = preg_replace('/[\x00-\x1F\x7F]/', '', $path);
        return mb_substr($path . (isset($parts['query']) ? "?{$parts['query']}" : ''), 0, 500);
    }

    /** Para onde mandar quem pediu este endereço, ou null. */
    public static function find(string $address, bool $count = true): ?string
    {
        $full = self::normalize($address);
        $rule = mb_check_encoding($full, 'UTF-8') ? self::rule($full) : null;
        if (!$rule || strcasecmp($rule->target, $full) === 0) {
            return null;
        }
        if ($count) {
            Db::run('UPDATE shop_redirects SET hits=hits+1, last_hit_at=NOW() WHERE id=:id', ['id' => $rule->id]);
        }
        if (self::external($rule->target)) {
            return $rule->target;
        }
        [$path, $query] = array_pad(explode('?', $rule->target, 2), 2, null);
        return url(implode('/', array_map('rawurlencode', explode('/', $path)))) . ($query === null ? '' : "?{$query}");
    }

    private static function rule(string $full): ?object
    {
        return Db::one(
            "SELECT * FROM shop_redirects WHERE (kind='exact' AND source IN (:full, :path)) OR (kind='prefix' AND (LEFT(CONCAT(:path, '/'), CHAR_LENGTH(source)+1)=CONCAT(source, '/')))
             ORDER BY (source=:full) DESC, (kind='exact') DESC, CHAR_LENGTH(source) DESC LIMIT 1",
            ['full' => $full, 'path' => explode('?', $full, 2)[0]]
        ) ?: null;
    }

    public static function save(string $source, string $target, string $kind): void
    {
        $from = self::normalize($source);
        $target = trim($target);
        if ($from === '' || $from === '/') {
            throw new ShopException('Informe o endereço antigo, como /camiseta-preta.');
        }
        if (self::external($target)) {
            if (!filter_var($target, FILTER_VALIDATE_URL) || strlen($target) > 500) {
                throw new ShopException("O endereço novo de {$from} não é válido.");
            }
            // Endereço da própria loja vira caminho, para continuar valendo se o domínio mudar.
            if (parse_url($target, PHP_URL_HOST) === parse_url(url(), PHP_URL_HOST)) {
                $target = self::normalize($target);
            }
        } elseif (!str_starts_with($target, '/') || str_starts_with($target, '//')) {
            throw new ShopException("O endereço novo de {$from} precisa começar com / ou https://.");
        } else {
            $target = self::normalize($target);
        }
        if (strcasecmp($target, $from) === 0) {
            throw new ShopException("{$from} não pode levar para ele mesmo.");
        }
        Db::transaction(static function () use ($from, $target, $kind): void {
            self::store($from, $target, $kind);
            // Segue o caminho inteiro: dois endereços que apontam um para o outro travariam o navegador.
            $step = $target;
            for ($hops = 0; !self::external($step) && ($rule = self::rule($step)) && strcasecmp($rule->target, $step) !== 0; $hops++) {
                if ($hops >= 5) {
                    throw new ShopException("{$from} ficaria em círculo com outro endereço da lista.");
                }
                $step = $rule->target;
            }
        });
    }

    private static function store(string $from, string $target, string $kind): void
    {
        Db::run(
            'INSERT INTO shop_redirects (source, target, kind) VALUES (:s, :t, :k) ON DUPLICATE KEY UPDATE target=VALUES(target), kind=VALUES(kind)',
            ['s' => $from, 't' => $target, 'k' => isset(self::KINDS[$kind]) ? $kind : 'exact']
        );
        Db::run('DELETE FROM shop_missing_pages WHERE path=:p', ['p' => $from]);
    }

    /** Uma linha por endereço: antigo;novo. Ou entram todas ou nenhuma. */
    public static function import(string $lines): int
    {
        return Db::transaction(static function () use ($lines): int {
            $count = 0;
            foreach (preg_split('/\R/', trim($lines)) as $number => $line) {
                if (trim($line) === '') {
                    continue;
                }
                $cells = str_getcsv($line, str_contains($line, ';') ? ';' : (str_contains($line, "\t") ? "\t" : ','), '"', '');
                if (count($cells) !== 2) {
                    throw new ShopException('Linha ' . ($number + 1) . ': escreva o endereço antigo, ponto e vírgula e o novo.');
                }
                if (++$count > 2000) {
                    throw new ShopException('Envie até 2.000 endereços por vez.');
                }
                self::save($cells[0], $cells[1], 'exact');
            }
            return $count;
        });
    }

    /** Anota o endereço que não existe, sem a parte depois de "?" e sem páginas que levam chave de pedido ou conta. */
    public static function missing(string $address): void
    {
        $path = explode('?', self::normalize($address), 2)[0];
        if (strlen($path) > 255 || !mb_check_encoding($path, 'UTF-8') || Tracking::secret($path) || Searches::bot() || preg_match('~\.(php|env|git|sql|zip|bak|asp|aspx|map)\b|/wp-|/\.|^/(favicon|apple-touch-icon|browserconfig|manifest|ads\.txt)~i', $path) || RateLimit::exceeded('missing-log', 30, 3600)) {
            return;
        }
        Db::run('INSERT INTO shop_missing_pages (path, last_at) VALUES (:p, NOW()) ON DUPLICATE KEY UPDATE hits=hits+1, last_at=NOW()', ['p' => $path]);
    }

    public static function prune(): void
    {
        Db::run('DELETE FROM shop_missing_pages WHERE last_at<DATE_SUB(NOW(), INTERVAL 90 DAY)');
    }

    private static function external(string $target): bool
    {
        return preg_match('~^https?://~i', $target) === 1;
    }
}
