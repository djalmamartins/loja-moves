<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Sites\Contents;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

/**
 * Conteúdo do site que a pessoa edita no painel: página inicial, menus e aparência.
 *
 * O perfil do nicho traz o padrão. O que for salvo aqui vai para site_settings, uma
 * linha por site com o prefixo "site.", e Store::profile() devolve já combinado. Apagar a linha volta ao padrão.
 */
final class Site
{
    /** Blocos da página inicial, na ordem padrão. */
    public const BLOCKS = [
        'hero' => 'Destaques',
        'benefits' => 'Vantagens da loja',
        'tiles' => 'Atalhos de categoria',
        'featured' => 'Produtos em destaque',
        'banners' => 'Chamadas com imagem',
        'latest' => 'Produtos mais novos',
        'manifesto' => 'Texto da marca',
        'community' => 'Redes sociais e fotos',
    ];

    /** Blocos que mostram produtos: sem a loja ligada, não fazem sentido. */
    private const SHOP_BLOCKS = ['tiles', 'featured', 'latest', 'community'];

    /** Textos editáveis e o tamanho máximo de cada um. */
    private const TEXTS = [
        'topbar' => 120, 'search' => 60, 'featured_eyebrow' => 40, 'featured' => 80, 'latest_eyebrow' => 40, 'latest' => 80,
        'newsletter' => 80, 'newsletter_text' => 160, 'social' => 40, 'social_text' => 120, 'signature' => 40, 'manifesto_title' => 80, 'manifesto' => 600,
    ];

    public const ICONS = ['truck' => 'Entrega', 'shield' => 'Segurança', 'card' => 'Cartão', 'pix' => 'Pix', 'box' => 'Pacote', 'swap' => 'Troca', 'heart' => 'Coração', 'user' => 'Atendimento'];

    /** Endereço do WhatsApp cadastrado em Configurações. Sem número, o item some do menu. */
    public const WHATSAPP = 'whatsapp';

    /** @return array<string,bool> bloco => visível, na ordem escolhida */
    public static function blocks(): array
    {
        $known = Modules::on('produtos', Sites::context()->id) ? self::BLOCKS : array_diff_key(self::BLOCKS, array_flip(self::SHOP_BLOCKS));
        $saved = array_intersect_key(array_map('boolval', (array)Store::profile('home', [])), $known);
        // Um bloco criado numa versão nova aparece no fim, para não sumir de quem já arrumou a página.
        return $saved + array_fill_keys(array_keys($known), true);
    }

    /** Endereço público de uma imagem: enviada pelo painel ou do próprio tema. */
    public static function asset(string $path): string
    {
        if (str_starts_with($path, CONF_UPLOAD_IMAGE_DIR . '/')) {
            return url('/' . CONF_UPLOAD_DIR . "/{$path}");
        }
        $file = moves_container_path('web', CONF_VIEW_THEMES) . "/assets/{$path}";
        return theme("/assets/{$path}", CONF_VIEW_THEMES) . '?v=' . (is_file($file) ? filemtime($file) : 0);
    }

    /** Imagem de fundo já no tamanho certo. As do tema saem como estão. */
    public static function picture(string $path, int $width, int $height): string
    {
        return str_starts_with($path, CONF_UPLOAD_IMAGE_DIR . '/') ? (string)image($path, $width, $height) : self::asset($path);
    }

    /** @return array{items:?array,footer:array} */
    public static function defaultMenus(): array
    {
        return [
            // null: categorias, marcas e ofertas entram sozinhas, conforme o catálogo.
            'items' => null,
            'footer' => [
                ['title' => 'Institucional', 'items' => [['Sobre a loja', '/p/sobre'], ['Blog', '/diario'], ['Privacidade', '/p/privacidade'], ['Termos de compra', '/p/termos']]],
                ['title' => 'Ajuda', 'items' => [['Central de ajuda', '/ajuda'], ['Trocas e devoluções', '/p/trocas-e-devolucoes'], ['Acompanhar pedido', '/rastrear'], ['WhatsApp', self::WHATSAPP]]],
                ['title' => 'Minha conta', 'items' => [['Meus pedidos', '/conta'], ['Meus dados', '/conta'], ['Favoritos', '/favoritos'], ['Carrinho', '/carrinho']]],
            ],
        ];
    }

    public static function menus(): array
    {
        return array_replace(self::defaultMenus(), (array)Store::profile('menus', []));
    }

    /**
     * Itens prontos para a tela. Páginas ainda não publicadas ficam fora, para o menu não levar a um erro.
     *
     * @return array<int,array{label:string,link:string,external:bool,path:string}>
     */
    public static function links(array $items): array
    {
        $published = array_flip(array_map(static fn(object $p): string => '/p/' . $p->uri, Db::all("SELECT uri FROM pages WHERE status='post' AND " . Contents::where('page', Sites::context()->id))));
        $ready = [];
        foreach ($items as [$label, $link]) {
            if ($link === self::WHATSAPP) {
                $number = preg_replace('/\D/', '', CONF_SITE_WHATSAPP);
                if ($number === '') {
                    continue;
                }
                $link = 'https://wa.me/' . (strlen($number) > 11 ? $number : "55{$number}");
            } elseif (str_starts_with($link, '/p/') && !isset($published[strtok($link, '?#')])) {
                continue;
            } elseif (str_starts_with($link, '/') && !Modules::allows((string)strtok($link, '?#'), 'publico')) {
                continue;
            }
            $external = !str_starts_with($link, '/');
            $ready[] = ['label' => $label, 'link' => $external ? $link : url($link), 'external' => $external, 'path' => $external ? '' : $link];
        }
        return $ready;
    }

    /** Destinos conhecidos, oferecidos ao montar menus e botões. @return array<string,string> endereço => nome */
    public static function destinations(): array
    {
        $list = ['/loja' => 'Todos os produtos', '/ofertas' => 'Ofertas', '/marcas' => 'Marcas', '/ajuda' => 'Central de ajuda', '/diario' => 'Blog', '/rastrear' => 'Acompanhar pedido', '/conta' => 'Minha conta', '/favoritos' => 'Favoritos', '/carrinho' => 'Carrinho', self::WHATSAPP => 'WhatsApp da loja'];
        $list = array_filter($list, static fn(string $path): bool => $path === self::WHATSAPP || Modules::allows($path, 'publico'), ARRAY_FILTER_USE_KEY);
        foreach (Modules::on('produtos', Sites::context()->id) ? Catalog::categories() : [] as $category) {
            $list["/categoria/{$category->slug}"] = "Categoria: {$category->name}";
        }
        foreach (Db::all("SELECT title, uri FROM pages WHERE status='post' AND " . Contents::where('page', Sites::context()->id) . ' ORDER BY title') as $page) {
            $list["/p/{$page->uri}"] = "Página: {$page->title}";
        }
        return $list;
    }

    public static function link(string $value, bool $whatsapp = false): string
    {
        $value = trim($value);
        if ($whatsapp && $value === self::WHATSAPP) {
            return $value;
        }
        if (strlen($value) > 255 || preg_match('/[\s"<>\\\\]/', $value) || !preg_match('~^(?:/(?!/)|https://[^/]+\.[^/]+)~', $value)) {
            throw new ShopException("O endereço \"{$value}\" não é válido. Comece com / para páginas da loja ou com https:// para outros sites.");
        }
        return $value;
    }

    /** @param callable(string,int):?string $upload recebe o campo e a posição, devolve o caminho da imagem enviada */
    public static function saveHome(array $data, callable $upload): void
    {
        $home = [];
        foreach ((array)($data['order'] ?? []) as $block) {
            if (is_string($block) && isset(self::BLOCKS[$block])) {
                $home[$block] = !empty($data['show'][$block]);
            }
        }
        $texts = [];
        foreach (self::TEXTS as $key => $limit) {
            if (isset($data['texts'][$key])) {
                $texts[$key] = self::text($data['texts'][$key], $limit);
            }
        }
        $benefits = [];
        foreach (array_slice((array)($data['benefits'] ?? []), 0, 4) as $row) {
            if (($title = self::text($row['title'] ?? '', 40)) !== '') {
                $benefits[] = [isset(self::ICONS[$row['icon'] ?? '']) ? $row['icon'] : 'box', $title, self::text($row['text'] ?? '', 60)];
            }
        }
        $banners = [];
        foreach (array_slice((array)($data['banners'] ?? []), 0, 6, true) as $i => $row) {
            $title = self::text($row['title'] ?? '', 80);
            if ($title === '') {
                continue;
            }
            $image = $upload('banners', (int)$i) ?? self::keepImage((string)($row['image'] ?? ''), array_column((array)Store::profile('banners', []), 'image'));
            if (!$image) {
                throw new ShopException("Escolha uma imagem para a chamada \"{$title}\".");
            }
            $banners[] = [
                'title' => $title, 'text' => self::text($row['text'] ?? '', 80), 'button' => self::text($row['button'] ?? '', 40) ?: 'Ver coleção', 'link' => self::link((string)($row['link'] ?? '')),
                'image' => $image, 'tone' => ($row['tone'] ?? '') === 'dark' ? 'dark' : 'light', 'script' => !empty($row['script']),
            ];
        }
        $gallery = [];
        foreach (array_slice((array)($data['gallery'] ?? []), 0, 6, true) as $i => $row) {
            $image = $upload('gallery', (int)$i) ?? self::keepImage((string)($row['image'] ?? ''), array_column((array)Store::profile('gallery', []), 'image'));
            if ($image) {
                $link = trim((string)($row['link'] ?? ''));
                $gallery[] = ['image' => $image, 'link' => $link === '' ? '' : self::link($link)];
            }
        }
        $picture = empty($data['newsletter_remove']) ? ($upload('newsletter', 0) ?? self::keepImage((string)($data['newsletter_image'] ?? ''), [(string)Store::profile('newsletter_image', '')])) : null;
        Db::transaction(static function () use ($home, $texts, $benefits, $banners, $gallery, $picture): void {
            self::put('home', $home);
            self::put('texts', $texts);
            self::put('benefits', $benefits);
            self::put('banners', $banners);
            self::put('gallery', $gallery);
            self::put('newsletter_image', $picture);
        });
    }

    public static function saveMenus(array $data): void
    {
        $read = static function (mixed $rows, int $limit): array {
            $items = [];
            foreach (array_slice((array)$rows, 0, $limit) as $row) {
                $label = self::text($row['label'] ?? '', 40);
                $link = trim((string)($row['link'] ?? ''));
                if ($label === '' && $link === '') {
                    continue;
                }
                if ($label === '') {
                    throw new ShopException("Escreva o nome do item que leva para {$link}.");
                }
                $items[] = [$label, self::link($link, true)];
            }
            return $items;
        };
        $header = ($data['header_mode'] ?? '') === 'custom' ? $read($data['header'] ?? [], 8) : null;
        if ($header === []) {
            throw new ShopException('Adicione pelo menos um item ao menu do topo ou volte para o modo automático.');
        }
        $footer = [];
        foreach (array_slice((array)($data['footer'] ?? []), 0, 3) as $column) {
            $items = $read($column['items'] ?? [], 10);
            if ($items) {
                $footer[] = ['title' => self::text($column['title'] ?? '', 40) ?: 'Mais', 'items' => $items];
            }
        }
        self::put('menus', ['items' => $header, 'footer' => $footer]);
    }

    /** @param callable(string):?string $upload */
    public static function saveAppearance(array $data, callable $upload): void
    {
        $theme = [];
        foreach (['primary' => 'principal', 'accent' => 'de destaque', 'footer' => 'do rodapé'] as $key => $label) {
            $color = strtolower(trim((string)($data[$key] ?? '')));
            if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
                throw new ShopException("A cor {$label} precisa estar no formato #RRGGBB.");
            }
            $theme[$key] = $color;
        }
        if (self::contrast($theme['footer'], '#ffffff') < 4.5) {
            throw new ShopException('O rodapé tem texto branco. Escolha uma cor mais escura para ele.');
        }
        $current = (array)Store::profile('brand.theme');
        $theme['primary-dark'] = $theme['primary'] === $current['primary'] ? $current['primary-dark'] : self::darken($theme['primary'], 0.72);
        foreach (['primary', 'accent'] as $key) {
            $theme["on-{$key}"] = self::contrast($theme[$key], '#ffffff') >= 4.5 ? '#ffffff' : '#141218';
        }
        if (isset($current['secondary'])) {
            $theme['secondary'] = $theme['primary'] === $current['primary'] ? $current['secondary'] : self::lighten($theme['primary']);
        }
        // Quando a palavra marcada do destaque usa a cor principal, ela acompanha a troca.
        if (($current['hero-mark'] ?? null) === $current['primary']) {
            $theme['hero-mark'] = $theme['primary'];
        }
        $theme['radius'] = max(0, min(24, (int)($data['radius'] ?? 6))) . 'px';
        $brand = ['theme' => $theme, 'tagline' => self::text($data['tagline'] ?? '', 120)];
        foreach (['logo', 'logo_dark', 'symbol'] as $file) {
            $brand[$file] = $upload($file) ?? Store::profile("brand.{$file}", Store::profile('brand.logo'));
        }
        self::put('brand', $brand);
    }

    /** Volta uma tela inteira ao padrão do perfil da loja. */
    public static function reset(string $screen): void
    {
        $keys = ['home' => ['home', 'texts', 'benefits', 'banners', 'gallery', 'newsletter_image'], 'menus' => ['menus'], 'appearance' => ['brand']][$screen] ?? [];
        foreach ($keys as $key) {
            Db::run('DELETE FROM site_settings WHERE site_id=:s AND name=:n', ['s' => Sites::context()->id, 'n' => "site.{$key}"]);
        }
        Store::forget();
    }

    public static function customized(string $key): bool
    {
        return Db::value('SELECT 1 FROM site_settings WHERE site_id=:s AND name=:n', ['s' => Sites::context()->id, 'n' => "site.{$key}"]) !== null;
    }

    /** Contraste entre duas cores pela fórmula da WCAG. */
    public static function contrast(string $a, string $b): float
    {
        $light = static function (string $hex): float {
            $channels = array_map(static function (string $pair): float {
                $value = hexdec($pair) / 255;
                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));
            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        [$x, $y] = [$light($a), $light($b)];
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function darken(string $hex, float $keep): string
    {
        return '#' . implode('', array_map(static fn(string $pair): string => sprintf('%02x', (int)round(hexdec($pair) * $keep)), str_split(ltrim($hex, '#'), 2)));
    }

    /** Tom vizinho da cor principal que ainda deixa ler texto branco; se clarear demais, fica a própria cor. */
    private static function lighten(string $hex): string
    {
        $mixed = '#' . implode('', array_map(static fn(string $pair): string => sprintf('%02x', (int)round(hexdec($pair) + (255 - hexdec($pair)) * 0.18)), str_split(ltrim($hex, '#'), 2)));
        return self::contrast($mixed, '#ffffff') >= 4.5 ? $mixed : $hex;
    }

    private static function text(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($value))), 0, $limit) : '';
    }

    /** Aceita uma foto da biblioteca ou uma imagem que a tela já usava. Qualquer outro caminho é ignorado. */
    private static function keepImage(string $path, array $current): ?string
    {
        if ($path === '') {
            return null;
        }
        if (in_array($path, $current, true)) {
            return $path;
        }
        $base = realpath(dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . '/' . CONF_UPLOAD_IMAGE_DIR);
        $file = realpath(dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . '/' . $path);
        return $base && $file && str_starts_with($file, $base . DIRECTORY_SEPARATOR) && preg_match('/\.(jpe?g|png|webp|gif)$/i', $file) ? $path : null;
    }

    private static function put(string $key, mixed $value): void
    {
        Store::set("site.{$key}", json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
