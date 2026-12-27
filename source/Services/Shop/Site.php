<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Support\Photos;
use Source\Services\Sites\Contents;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

/**
 * Conteúdo do site que a pessoa edita no painel: menus e marca. A página inicial fica em HomePage; os visuais guardados, em Looks.
 *
 * O perfil do nicho traz o padrão. O que for salvo aqui vai para site_settings, uma
 * linha por site com o prefixo "site.", e Store::profile() devolve já combinado. Apagar a linha volta ao padrão.
 */
final class Site
{
    /** Blocos fixos da página inicial de antes do editor. HomePage transforma cada um em seção. */
    public const BLOCKS = [
        'hero' => 'Banners do topo',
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

    public const ICONS = ['truck' => 'Entrega', 'shield' => 'Segurança', 'card' => 'Cartão', 'pix' => 'Pix', 'box' => 'Pacote', 'swap' => 'Troca', 'heart' => 'Coração', 'user' => 'Atendimento'];

    /** Quantos itens cabem no menu do topo: o bastante para começar pela cópia do automático. */
    public const ITEMS = 9;

    /** Quantos itens cabem dentro de um item do menu do topo. */
    public const SUBITEMS = 10;

    /** Endereço do WhatsApp cadastrado em Configurações. Sem número, o item some do menu. */
    public const WHATSAPP = 'whatsapp';

    /** @return array<string,bool> bloco => visível, na ordem escolhida */
    public static function blocks(): array
    {
        return self::arrange((array)Store::profile('home', []));
    }

    /** @return array<string,bool> */
    public static function arrange(array $home): array
    {
        $known = Modules::on('produtos', Sites::context()->id) ? self::BLOCKS : array_diff_key(self::BLOCKS, array_flip(self::SHOP_BLOCKS));
        // Um bloco criado numa versão nova aparece no fim, para não sumir de quem já arrumou a página.
        return array_intersect_key(array_map('boolval', $home), $known) + array_fill_keys(array_keys($known), true);
    }

    /** Endereço público de uma imagem: enviada pelo painel ou do próprio tema. */
    public static function asset(string $path): string
    {
        if (str_starts_with($path, 'data:image/svg+xml,')) {
            return $path;
        }
        if (str_starts_with($path, CONF_UPLOAD_IMAGE_DIR . '/')) {
            return url('/' . CONF_UPLOAD_DIR . "/{$path}");
        }
        $file = moves_container_path('web', CONF_VIEW_THEMES) . "/assets/{$path}";
        return Photos::theme($file, theme("/assets/{$path}", CONF_VIEW_THEMES) . '?v=' . (is_file($file) ? filemtime($file) : 0));
    }

    /** O símbolo da marca, quando ele é um desenho de uma cor só e pode virar marca-d'água. Senão, vazio. */
    public static function mark(): string
    {
        $path = (string)Store::profile('brand.symbol');
        $sent = str_starts_with($path, CONF_UPLOAD_IMAGE_DIR . '/');
        $file = $sent ? dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . "/{$path}" : moves_container_path('web', CONF_VIEW_THEMES) . "/assets/{$path}";
        if (!str_ends_with(strtolower($path), '.svg') || !is_file($file)) {
            return '';
        }
        preg_match_all('/fill\s*[=:]\s*["\']?\s*([^"\';\s>]+)/i', (string)file_get_contents($file), $fills);
        return count(array_diff(array_unique(array_map('strtolower', $fills[1])), ['none'])) === 1 ? self::asset($path) : '';
    }

    /** Dados do rodapé que cada loja preenche se quiser: campo do formulário => chave e tamanho. */
    private const COMPANY = ['store_legal_name' => ['store.legal_name', 120], 'store_hours' => ['store.hours', 120]];

    /** Guarda a razão social e o horário de atendimento. Campo que não veio no formulário fica como está. */
    public static function saveCompany(array $data): void
    {
        foreach (self::COMPANY as $field => [$key, $limit]) {
            if (array_key_exists($field, $data)) {
                Store::set($key, self::text($data[$field], $limit));
            }
        }
    }

    /** @return array{store_legal_name:string,store_hours:string} vazio quando a loja não preencheu */
    public static function company(): array
    {
        return array_map(static fn(array $field): string => trim((string)Store::setting($field[0])), self::COMPANY);
    }

    /** Imagem de fundo já no tamanho certo. As do tema saem como estão. */
    public static function picture(string $path, int $width, ?int $height = null): string
    {
        return str_starts_with($path, CONF_UPLOAD_IMAGE_DIR . '/') ? (string)image($path, $width, $height) : self::asset($path);
    }

    /** Largura e altura de uma imagem enviada ou do tema. @return ?array{0:int,1:int} */
    public static function size(string $path): ?array
    {
        $root = str_starts_with($path, CONF_UPLOAD_IMAGE_DIR . '/') ? dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR : moves_container_path('web', CONF_VIEW_THEMES) . '/assets';
        $size = $path === '' ? false : @getimagesize("{$root}/{$path}");
        return $size && $size[0] && $size[1] ? [$size[0], $size[1]] : null;
    }

    /** @return array{items:?array,footer:array} */
    public static function defaultMenus(): array
    {
        return [
            'style' => 'simple',
            // null: categorias, marcas, kits e ofertas entram sozinhas, conforme o catálogo.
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
     * Um item é [nome, endereço] ou [nome, endereço, subitens]. Com subitens, o endereço pode ficar vazio:
     * o item só abre a lista.
     *
     * @return array<int,array{label:string,link:string,external:bool,path:string,children:array}>
     */
    public static function links(array $items): array
    {
        $published = array_flip(array_map(static fn(object $p): string => '/p/' . $p->uri, Db::all("SELECT uri FROM pages WHERE status='post' AND " . Contents::where('page', Sites::context()->id))));
        $ready = [];
        foreach ($items as $item) {
            [$label, $link] = $item;
            $children = empty($item[2]) ? [] : self::links($item[2]);
            if ($link === self::WHATSAPP) {
                $link = Networks::whatsapp();
            } elseif (str_starts_with($link, '/p/') && !isset($published[strtok($link, '?#')])) {
                $link = '';
            }
            if ($link === '' && !$children) {
                continue;
            } elseif (str_starts_with($link, '/') && !Modules::allows((string)strtok($link, '?#'), 'publico')) {
                continue;
            }
            $external = $link !== '' && !str_starts_with($link, '/');
            $ready[] = ['label' => $label, 'link' => $external || $link === '' ? $link : url($link), 'external' => $external, 'path' => $external ? '' : $link, 'children' => $children];
        }
        return $ready;
    }

    /** Menu do topo que acompanha o catálogo: categorias com as subcategorias, marcas, kits e ofertas. */
    public static function automatic(): array
    {
        $inside = [];
        foreach (Catalog::categories() as $category) {
            $inside[(int)$category->parent_id][] = $category;
        }
        // Categorias de dentro das de dentro entram na mesma lista: o menu abre um nível só.
        $branch = static function (int $id) use (&$branch, $inside): array {
            $items = [];
            foreach ($inside[$id] ?? [] as $category) {
                array_push($items, [$category->name, "/categoria/{$category->slug}"], ...$branch((int)$category->id));
            }
            return $items;
        };
        $items = [];
        foreach (array_slice($inside[0] ?? [], 0, 6) as $category) {
            $children = array_slice($branch((int)$category->id), 0, self::SUBITEMS);
            $items[] = array_merge([$category->name, "/categoria/{$category->slug}"], $children ? [$children] : []);
        }
        foreach ([['Marcas', '/marcas', count(Catalog::brands()) > 1], ['Kits', '/kits', Bundles::any()], ['Ofertas', '/ofertas', Catalog::hasOffers()]] as [$label, $link, $show]) {
            if ($show) {
                $items[] = [$label, $link];
            }
        }
        return $items;
    }

    /** Destinos conhecidos, oferecidos ao montar menus e botões. @return array<string,string> endereço => nome */
    public static function destinations(): array
    {
        $list = ['/loja' => 'Todos os produtos', '/ofertas' => 'Ofertas', '/kits' => 'Kits', '/marcas' => 'Marcas', '/ajuda' => 'Central de ajuda', '/diario' => 'Blog', '/rastrear' => 'Acompanhar pedido', '/conta' => 'Minha conta', '/favoritos' => 'Favoritos', '/carrinho' => 'Carrinho', self::WHATSAPP => 'WhatsApp da loja'];
        if (Vouchers::selling()) {
            $list['/vale-presente'] = 'Vale-presente';
        }
        if (Reels::hasPage()) {
            $list['/reels'] = 'Vídeos';
        }
        if (Referrals::active()) {
            $list['/indique'] = 'Indique e ganhe';
        }
        $list = array_filter($list, static fn(string $path): bool => $path === self::WHATSAPP || Modules::allows($path, 'publico'), ARRAY_FILTER_USE_KEY);
        foreach (Modules::on('produtos', Sites::context()->id) ? Catalog::categories() : [] as $category) {
            $list["/categoria/{$category->slug}"] = "Categoria: {$category->name}";
        }
        foreach (Db::all("SELECT title, uri FROM pages WHERE status='post' AND " . Contents::where('page', Sites::context()->id) . ' ORDER BY title') as $page) {
            $list["/p/{$page->uri}"] = "Página: {$page->title}";
        }
        foreach (Db::all('SELECT name, slug FROM shop_bundles WHERE active=1 ORDER BY name') as $kit) {
            $list["/kit/{$kit->slug}"] = "Kit: {$kit->name}";
        }
        foreach (Landings::published() as $landing) {
            $list[Landings::PATH . $landing->slug] = "Landing page: {$landing->name}";
        }
        return $list;
    }

    /** Conversa no WhatsApp da loja já com o assunto. Sem número cadastrado, a central de ajuda. */
    public static function contact(string $subject): string
    {
        return Networks::whatsapp($subject) ?: url('/ajuda');
    }

    /** Endereço pronto para o href, ou null quando não é seguro ou está incompleto. */
    public static function href(string $value): ?string
    {
        try {
            $value = self::link($value);
        } catch (ShopException) {
            return null;
        }
        return str_starts_with($value, '/') ? url($value) : $value;
    }

    /** Endereço do player para um link do YouTube ou do Vimeo, o próprio arquivo quando é um .mp4, ou null quando não é um vídeo. */
    public static function video(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('~^(?:https?://)?(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|shorts/|embed/|live/)|youtu\.be/)([\w-]{11})(?![\w-])~', $value, $id)) {
            return "https://www.youtube-nocookie.com/embed/{$id[1]}?autoplay=1&mute=1&playsinline=1&rel=0";
        }
        if (preg_match('~^(?:https?://)?(?:www\.)?vimeo\.com/(?:video/)?(\d{6,12})(?:/([a-f0-9]{8,12}))?(?![\w])~', $value, $id)) {
            return "https://player.vimeo.com/video/{$id[1]}?autoplay=1&muted=1&dnt=1" . (isset($id[2]) ? "&h={$id[2]}" : '');
        }
        return self::clip($value) ? self::href($value) : null;
    }

    /** É um arquivo de vídeo, que a própria loja toca? */
    public static function clip(string $value): bool
    {
        return (bool)preg_match('~^(?:/(?!/)|https://)[^?#]+\.mp4(?:\?[^#]*)?$~i', $value);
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

    public static function saveMenus(array $data): void
    {
        $read = static function (mixed $rows, int $limit, bool $nested = false) use (&$read): array {
            $items = [];
            foreach (array_slice((array)$rows, 0, $limit) as $row) {
                $label = self::text($row['label'] ?? '', 40);
                $link = is_string($row['link'] ?? null) ? trim($row['link']) : '';
                $children = $nested ? $read($row['items'] ?? [], self::SUBITEMS) : [];
                if ($label === '' && $link === '' && !$children) {
                    continue;
                }
                if ($label === '') {
                    throw new ShopException($link !== '' ? "Escreva o nome do item que leva para {$link}." : "Escreva o nome do item que abre \"{$children[0][0]}\".");
                }
                if ($link === '' && !$children) {
                    throw new ShopException("Escolha para onde leva o item \"{$label}\" ou coloque subitens nele.");
                }
                $items[] = array_merge([$label, $link === '' ? '' : self::link($link, true)], $children ? [$children] : []);
            }
            return $items;
        };
        $header = ($data['header_mode'] ?? '') === 'custom' ? $read($data['header'] ?? [], self::ITEMS, true) : null;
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
        self::put('menus', ['style' => ($data['style'] ?? '') === 'mega' ? 'mega' : 'simple', 'items' => $header, 'footer' => $footer]);
    }

    /** Fontes que acompanham a loja: nome, família e arquivo. */
    public const FONTS = [
        'inter' => ['Inter', "'Inter', system-ui, sans-serif", 'inter.woff2'],
        'montserrat' => ['Montserrat', "'Montserrat', sans-serif", 'montserrat.woff2'],
        'archivo' => ['Archivo', "'Archivo', sans-serif", 'archivo.woff2'],
    ];

    /** As fontes da loja e as do layout em uso. @return array<string,array{0:string,1:string,2:string}> */
    public static function fonts(): array
    {
        return Layouts::all()[Layouts::active()]['families'] + self::FONTS;
    }

    /** Qual das fontes a família usa. Sem família, a loja usa Archivo. */
    public static function font(?string $family): string
    {
        foreach (self::fonts() as $key => [$name]) {
            if (str_contains((string)$family, $name)) {
                return $key;
            }
        }
        return 'archivo';
    }

    /**
     * Lê o formulário de um visual. Nada é gravado aqui.
     *
     * @param array $base marca completa antes da edição
     * @param callable(string):?string $upload
     */
    public static function readAppearance(array $data, array $base, callable $upload): array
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
        $current = $base['theme'];
        // Uma cor que não mudou, ou que voltou a ser a do perfil, mantém os tons escolhidos à mão para ela.
        $kept = static function (string $key) use ($theme, $current): array {
            foreach ([$current, Store::original()['brand']['theme']] as $source) {
                if ($theme[$key] === $source[$key]) {
                    return $source;
                }
            }
            return [];
        };
        $primary = $kept('primary');
        if (!$primary && self::contrast($theme['primary'], '#ffffff') < 3) {
            throw new ShopException('A cor principal também aparece em textos e preços sobre branco. Escolha um tom mais escuro e deixe o claro para a cor de destaque.');
        }
        $theme['primary-dark'] = $primary['primary-dark'] ?? self::darken($theme['primary'], 0.72);
        $theme['on-primary'] = $primary['on-primary'] ?? self::ink($theme['primary']);
        $theme['on-accent'] = $kept('accent')['on-accent'] ?? self::ink($theme['accent']);
        if (isset($current['secondary'])) {
            $theme['secondary'] = $primary['secondary'] ?? self::lighten($theme['primary']);
        }
        // Quando a palavra marcada do destaque usa a cor principal, ela acompanha a troca.
        if (($current['hero-mark'] ?? null) === $current['primary']) {
            $theme['hero-mark'] = $theme['primary'];
        }
        $theme['radius'] = max(0, min(24, (int)($data['radius'] ?? 6))) . 'px';
        $fonts = self::fonts();
        foreach (['display', 'body'] as $place) {
            $font = self::font($current[$place] ?? null);
            $chosen = is_string($data["font_{$place}"] ?? null) && isset($fonts[$data["font_{$place}"]]) ? $data["font_{$place}"] : $font;
            if ($chosen !== $font) {
                $theme[$place] = $fonts[$chosen][1];
            } elseif (isset($current[$place])) {
                $theme[$place] = $current[$place];
            }
        }
        $theme['display-case'] = isset($data['title_case']) ? ($data['title_case'] === 'uppercase' ? 'uppercase' : 'none') : $current['display-case'];
        $files = [$fonts[self::font($theme['body'] ?? null)][2], $fonts[self::font($theme['display'] ?? null)][2]];
        if (str_contains($current['script'] ?? '', 'Road Rage')) {
            $files[] = 'road-rage.woff2';
        }
        $brand = ['theme' => $theme, 'fonts' => array_values(array_unique($files)), 'tagline' => self::text($data['tagline'] ?? '', 120)];
        foreach (['logo', 'logo_dark', 'symbol'] as $file) {
            $brand[$file] = $upload($file) ?? $base[$file] ?? $base['logo'];
        }
        return $brand;
    }

    /** Volta uma tela inteira ao padrão do perfil da loja. */
    public static function reset(string $screen): void
    {
        if ($screen === 'menus') {
            Db::run("DELETE FROM site_settings WHERE site_id=:s AND name='site.menus'", ['s' => Sites::context()->id]);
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

    /** Cor de texto que se lê sobre um fundo. */
    public static function ink(string $background): string
    {
        return self::contrast($background, '#ffffff') >= 4.5 ? '#ffffff' : '#141218';
    }

    public static function darken(string $hex, float $keep): string
    {
        return '#' . implode('', array_map(static fn(string $pair): string => sprintf('%02x', (int)round(hexdec($pair) * $keep)), str_split(ltrim($hex, '#'), 2)));
    }

    /** Mistura duas cores. $part é quanto da segunda entra, de 0 a 1. */
    public static function blend(string $hex, string $with, float $part): string
    {
        [$a, $b] = [str_split(ltrim($hex, '#'), 2), str_split(ltrim($with, '#'), 2)];
        return '#' . implode('', array_map(static fn(string $x, string $y): string => sprintf('%02x', (int)round(hexdec($x) * (1 - $part) + hexdec($y) * $part)), $a, $b));
    }

    /** Tom vizinho da cor principal que ainda deixa ler texto branco; se clarear demais, fica a própria cor. */
    private static function lighten(string $hex): string
    {
        $mixed = '#' . implode('', array_map(static fn(string $pair): string => sprintf('%02x', (int)round(hexdec($pair) + (255 - hexdec($pair)) * 0.18)), str_split(ltrim($hex, '#'), 2)));
        return self::contrast($mixed, '#ffffff') >= 4.5 ? $mixed : $hex;
    }

    public static function text(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($value))), 0, $limit) : '';
    }

    /** Aceita uma imagem enviada pelo painel ou uma das que vêm no tema da loja. Qualquer outro caminho é ignorado. */
    public static function keepImage(mixed $path): ?string
    {
        if (!is_string($path) || !preg_match('/\.(jpe?g|png|webp|gif)$/i', $path)) {
            return null;
        }
        foreach ([[dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR, CONF_UPLOAD_IMAGE_DIR], [moves_container_path('web', CONF_VIEW_THEMES) . '/assets', 'brand']] as [$root, $folder]) {
            $base = realpath("{$root}/{$folder}");
            $file = realpath("{$root}/{$path}");
            if ($base && $file && str_starts_with($path, "{$folder}/") && str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
                return $path;
            }
        }
        return null;
    }

    private static function put(string $key, mixed $value): void
    {
        Store::set("site.{$key}", json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
