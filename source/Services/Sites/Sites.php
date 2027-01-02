<?php

declare(strict_types=1);

namespace Source\Services\Sites;

use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site as Content;
use Source\Services\Shop\Store;

/**
 * Os sites que este painel controla.
 *
 * No site público, o domínio do pedido decide qual é. No painel, vale o que a pessoa escolheu no topo do menu.
 * Com um site só, nada disso aparece para ninguém.
 */
final class Sites
{
    /** No painel, 0 é "Todos os sites". */
    public const ALL = 0;

    /** @var null|array<int,object> */
    private static ?array $sites = null;
    private static ?int $current = null;

    /** @return array<int,object> id => site, com o principal na frente */
    public static function all(): array
    {
        if (self::$sites === null) {
            self::$sites = [];
            foreach (Db::all('SELECT * FROM sites ORDER BY is_main DESC, name') as $site) {
                $site->id = (int)$site->id;
                $site->domains = [];
                self::$sites[$site->id] = $site;
            }
            foreach (Db::all('SELECT site_id, domain FROM site_domains ORDER BY position, id') as $row) {
                self::$sites[(int)$row->site_id]->domains[] = $row->domain;
            }
        }
        return self::$sites;
    }

    public static function many(): bool
    {
        return count(self::all()) > 1;
    }

    public static function find(int $id): ?object
    {
        return self::all()[$id] ?? null;
    }

    public static function main(): object
    {
        $sites = self::all();
        return reset($sites) ?: throw new \RuntimeException('Nenhum site cadastrado. Rode as migrations.');
    }

    /** O site de um domínio, com ou sem www. Domínio desconhecido abre o principal. */
    public static function byHost(string $host): object
    {
        $host = self::host($host);
        foreach (self::all() as $site) {
            if (in_array($host, $site->domains, true)) {
                return $site;
            }
        }
        return self::main();
    }

    public static function knows(string $host): bool
    {
        return in_array(self::host($host), array_merge(...array_values(array_map(static fn(object $s): array => $s->domains, self::all()))), true);
    }

    public static function use(int $id): void
    {
        self::$current = $id === self::ALL && self::many() ? self::ALL : (self::find($id)->id ?? self::main()->id);
        Store::forget();
    }

    /** Site aberto agora, ou null quando o painel mostra todos juntos. */
    public static function current(): ?object
    {
        self::$current ??= self::byHost((string)($_SERVER['HTTP_HOST'] ?? ''))->id;
        return self::$current === self::ALL ? null : self::find(self::$current);
    }

    public static function id(): int
    {
        return self::current()->id ?? self::ALL;
    }

    /** Para o que precisa de um site mesmo com todos abertos: textos, marca e loja. */
    public static function context(): object
    {
        return self::current() ?? self::main();
    }

    /** Endereço público do site. */
    public static function address(object $site, string $path = '/'): string
    {
        $here = self::byHost((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($here->id === $site->id || !$site->domains) {
            return url($path);
        }
        $port = parse_url(url(), PHP_URL_PORT);
        return parse_url(url(), PHP_URL_SCHEME) . '://' . $site->domains[0] . ($port ? ":{$port}" : '') . '/' . ltrim($path, '/');
    }

    public static function initials(string $name): string
    {
        $words = array_values(array_filter(preg_split('/\s+/u', trim($name)), static fn(string $w): bool => $w !== '' && !preg_match('/^d[aeo]s?$/iu', $w)));
        return mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1) . mb_substr($words[1] ?? '', 0, 1));
    }

    /** O nome do site como imagem, para servir de logo até alguém enviar um. */
    public static function wordmark(object $site, string $color): string
    {
        $width = 20 + 21 * mb_strlen($site->name);
        return self::drawing($width, 48, '<text x="0" y="35" font-family="Arial,Helvetica,sans-serif" font-weight="700" font-size="34" textLength="' . ($width - 20) . '" lengthAdjust="spacingAndGlyphs" fill="' . $color . '">' . htmlspecialchars($site->name, ENT_XML1) . '</text>');
    }

    /** As iniciais na cor do site, para a aba do navegador. */
    public static function badge(object $site): string
    {
        return self::drawing(64, 64, '<rect width="64" height="64" rx="14" fill="' . $site->color . '"/><text x="32" y="42" font-family="Arial,Helvetica,sans-serif" font-weight="700" font-size="28" text-anchor="middle" fill="' . self::ink($site->color) . '">' . htmlspecialchars(self::initials($site->name), ENT_XML1) . '</text>');
    }

    private static function drawing(int $width, int $height, string $body): string
    {
        return 'data:image/svg+xml,' . rawurlencode("<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$width}\" height=\"{$height}\" viewBox=\"0 0 {$width} {$height}\">{$body}</svg>");
    }

    /** Cor do texto que se lê bem em cima da cor do site. */
    public static function ink(string $color): string
    {
        return Content::contrast($color, '#ffffff') >= 4.5 ? '#ffffff' : '#171717';
    }

    /** A cor do site ajustada até dar para ler como texto sobre o fundo. */
    public static function readable(string $color, string $background): string
    {
        $target = Content::contrast($background, '#ffffff') < 2 ? 0 : 255;
        for ($step = 0; $step < 20 && Content::contrast($color, $background) < 4.6; $step++) {
            $color = '#' . implode('', array_map(static fn(string $pair): string => sprintf('%02x', (int)round(hexdec($pair) + ($target - hexdec($pair)) * 0.12)), str_split(ltrim($color, '#'), 2)));
        }
        return $color;
    }

    public static function save(?int $id, array $data): int
    {
        $text = static fn(string $key, int $limit): string => is_scalar($data[$key] ?? null) ? mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$data[$key]))), 0, $limit) : '';
        $before = $id ? (self::find($id) ?? throw new ShopException('Site não encontrado.')) : null;
        $site = [
            'name' => $text('name', 80), 'kind' => $text('kind', 60) ?: 'Site', 'color' => strtolower($text('color', 7)), 'title' => $text('title', 160) ?: null,
            'description' => $text('description', 255) ?: null, 'phone' => $text('phone', 30) ?: null, 'whatsapp' => $text('whatsapp', 30) ?: null, 'email' => mb_strtolower($text('email', 190)) ?: null,
            'enabled' => $before && $before->is_main ? 1 : (int)!empty($data['enabled']),
        ];
        if ($site['name'] === '') {
            throw new ShopException('Escreva o nome do site.');
        }
        if (!preg_match('/^#[0-9a-f]{6}$/', $site['color'])) {
            throw new ShopException('Escolha a cor do site.');
        }
        if ($site['email'] && !filter_var($site['email'], FILTER_VALIDATE_EMAIL)) {
            throw new ShopException('Confira o e-mail digitado.');
        }
        $domains = self::readDomains((string)(is_scalar($data['domains'] ?? null) ? $data['domains'] : ''));
        if ($site['enabled'] && !$domains && !($before && $before->is_main)) {
            throw new ShopException('Escreva o endereço do site antes de colocá-lo no ar.');
        }
        foreach (self::all() as $other) {
            if ($other->id !== $id && ($taken = array_intersect($domains, $other->domains))) {
                throw new ShopException('O endereço ' . reset($taken) . " já é do site {$other->name}.");
            }
        }
        $id = Db::transaction(static function () use ($id, $site, $before, $domains): int {
            if ($before) {
                Db::update('sites', $before->id, $site);
                if ($before->is_main) {
                    // O principal continua usando as Configurações: os dois lugares não podem dizer coisas diferentes.
                    Db::run('UPDATE settings SET site_name=:n', ['n' => $site['name']]);
                }
            } else {
                $id = Db::insert('sites', $site + ['profile' => 'site']);
            }
            Db::run('DELETE FROM site_domains WHERE site_id=:s', ['s' => $id]);
            foreach ($domains as $position => $domain) {
                Db::insert('site_domains', ['site_id' => $id, 'domain' => $domain, 'position' => $position]);
            }
            return $id;
        });
        self::forget();
        return $id;
    }

    /** Lê "www.site.com.br, https://outro.com/" e devolve só os domínios. @return list<string> */
    public static function readDomains(string $value): array
    {
        $domains = [];
        foreach (preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $item) {
            $host = self::host((string)(parse_url(str_contains($item, '://') ? $item : "http://{$item}", PHP_URL_HOST) ?: ''));
            $ascii = $host === '' ? false : idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (!$ascii || !str_contains($ascii, '.') || strlen($ascii) > 190 || !filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                throw new ShopException("O endereço \"{$item}\" não é válido. Escreva como em exemplo.com.br.");
            }
            $domains[$ascii] = $ascii;
        }
        return array_values($domains);
    }

    /** Domínio sem porta e sem www. */
    private static function host(string $host): string
    {
        return preg_replace(['/:\d+$/', '/^www\./'], '', mb_strtolower(trim($host, " \t.")));
    }

    public static function forget(): void
    {
        self::$sites = null;
        Modules::forget();
        Store::forget();
    }
}
