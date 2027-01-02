<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Sites\Sites;
use Source\Support\AppLogger;

/**
 * Layouts da loja: telas, cores e fontes prontas que trocam a cara da vitrine sem tocar no conteúdo.
 *
 * Cada layout é uma pasta com layout.php (nome, cores, fontes), assets/ e, se quiser, telas próprias. A tela que o
 * layout não traz sai do padrão, em container/web/loja/v1. Os de layouts/ vêm com a plataforma; os de layouts-moves/
 * são instalados à parte por service/commands/layout-install.php e nunca entram neste repositório.
 *
 * Uma pasta de layouts/ também pode trazer modelos.php: vários modelos sobre as mesmas telas, um por ramo de loja, cada
 * um com cores, fontes e um ponto de partida (categorias, opções e textos, ver Starter).
 *
 * Ordem da aparência: perfil da loja, depois layout, depois o que foi salvo no painel.
 */
final class Layouts
{
    /** A loja sem layout: telas e cores do perfil. */
    public const STANDARD = 'padrao';

    /** Muda quando uma tela do padrão passa a receber dados diferentes. Um layout diz para qual foi feito. */
    public const CONTRACT = 1;

    /** Grupos de ramos na lista do painel, na ordem. */
    public const GROUPS = ['Comida e bebida', 'Moda e beleza', 'Casa e presentes', 'Dia a dia', 'Tecnologia e lazer', 'Obra, carro e indústria', 'Serviços'];

    private const STRUCTURES = ['mercado', 'cardapio', 'casa', 'pecas', 'servicos'];

    private const NAME = '/^[a-z][a-z0-9-]{1,39}$/';
    private const FILES = ['php', 'css', 'js', 'svg', 'webp', 'png', 'jpg', 'jpeg', 'woff2', 'txt', 'md'];

    private static ?array $all = null;
    private static ?string $pretended = null;
    /** Pasta dos layouts instalados, trocada só nos testes. */
    private static ?string $installed = null;

    /** @return array<string,array{name:string,segment:string,description:string,version:string,price:float,free:bool,directory:string,theme:array,fonts:array,families:array,group:string,structure:string,cover:string,sale:string,kit:array,words:string,tiles:int}> */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [self::STANDARD => self::complete([
                'name' => 'Padrão', 'segment' => 'Qualquer loja', 'description' => 'O visual que veio com a loja, com as cores e o logo da marca.',
            ], self::base('v1'), true)];
            foreach ([[self::base('layouts'), true], [self::$installed ?? self::base('layouts-moves'), false]] as [$folder, $free]) {
                foreach (glob("{$folder}/*/layout.php") ?: [] as $file) {
                    $slug = basename(dirname($file));
                    if (isset(self::$all[$slug]) || !($manifest = self::read(dirname($file)))) {
                        continue;
                    }
                    // Uma estrutura só empresta as telas aos seus modelos; sozinha ela não vai para a loja.
                    if (empty($manifest['structure'])) {
                        self::$all[$slug] = self::complete($manifest, dirname($file), $free);
                    }
                    self::$all += self::models($manifest, dirname($file), $free);
                }
            }
        }
        return self::$all;
    }

    /** Lê as pastas de novo na próxima consulta. */
    public static function forget(?string $installed = null): void
    {
        self::$all = null;
        self::$installed = $installed;
        Store::forget();
    }

    /** Layout em uso. Uma pasta que sumiu ou não serve mais volta ao padrão, para a loja nunca ficar fora do ar. */
    public static function active(): string
    {
        return self::$pretended ?? self::published();
    }

    public static function published(): string
    {
        $slug = Store::stored('layout.active') ?: self::STANDARD;
        return isset(self::all()[$slug]) ? $slug : self::STANDARD;
    }

    /** O que estava na loja antes da última troca, se ainda dá para voltar. */
    public static function previous(): ?string
    {
        $slug = Store::stored('layout.previous');
        return $slug && $slug !== self::published() && isset(self::all()[$slug]) ? $slug : null;
    }

    /** Troca o layout da loja. Produtos, textos, menus e página inicial ficam como estão. */
    public static function publish(string $slug): void
    {
        if (!isset(self::all()[$slug])) {
            throw new ShopException('Esse layout não está instalado nesta loja.');
        }
        $current = self::published();
        if ($slug === $current) {
            throw new ShopException('Esse layout já está na loja.');
        }
        Db::transaction(static function () use ($slug, $current): void {
            // Guarda o visual de hoje como o do layout que sai, para a volta trazer as mesmas cores.
            Looks::current('store');
            Looks::current('checkout');
            Store::set('layout.previous', $current);
            Store::set('layout.active', $slug);
            Looks::activate($slug);
        });
        Store::forget();
    }

    /** Mostra outro layout só nesta resposta. Nada é gravado. */
    public static function pretend(?string $slug): void
    {
        if ($slug !== null && !isset(self::all()[$slug])) {
            throw new ShopException('Esse layout não está instalado nesta loja.');
        }
        self::$pretended = $slug;
        Store::forget();
    }

    public static function previewing(): bool
    {
        return self::$pretended !== null;
    }

    /** Põe as cores e fontes do layout por cima das do perfil. */
    public static function dress(array $profile): array
    {
        $layout = self::all()[self::active()];
        if ($layout['theme']) {
            $profile['brand']['theme'] = $layout['theme'] + $profile['brand']['theme'];
        }
        if ($layout['fonts']) {
            $profile['brand']['fonts'] = $layout['fonts'];
        }
        return $profile;
    }

    /** A foto está em pé? Para o layout decidir entre preencher o quadro e mostrar a foto inteira. */
    public static function upright(string $path): bool
    {
        static $known = [];
        return $known[$path] ??= ($size = @getimagesize(dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . "/{$path}")) && $size[1] > $size[0] * 1.1;
    }

    /** Na prévia de outro layout, o logo e a frase da loja valem, mas as cores salvas são as do layout mostrado. */
    public static function fitting(array $brand): array
    {
        if (self::$pretended === null || self::$pretended === self::published()) {
            return $brand;
        }
        unset($brand['theme'], $brand['fonts']);
        $saved = Db::value("SELECT live FROM shop_looks WHERE site_id=:s AND area='store' AND layout=:l AND is_current=1", ['s' => Sites::context()->id, 'l' => self::$pretended]);
        return array_intersect_key((array)json_decode((string)$saved, true), ['theme' => 1, 'fonts' => 1]) + $brand;
    }

    /** Pastas onde a loja procura as telas, da mais específica para o padrão. @return list<string> */
    public static function directories(): array
    {
        $directory = self::all()[self::active()]['directory'];
        return array_values(array_unique([$directory, ...self::shares($directory) ? [self::base('layouts/comum')] : [], self::base('v1')]));
    }

    /** Endereço de um arquivo de assets/, do layout em uso ou, se ele não tiver, do padrão. */
    public static function asset(string $path): string
    {
        foreach ([...self::directories(), self::base('layouts/comum')] as $directory) {
            if (is_file("{$directory}/assets/{$path}")) {
                return self::address($directory, $path);
            }
        }
        return self::address(self::base('v1'), $path);
    }

    /** Folhas de estilo do layout em uso, somadas à da loja. O padrão não tem. @return list<string> */
    public static function stylesheets(): array
    {
        $slug = self::active();
        $directory = self::all()[$slug]['directory'];
        $sheets = self::shares($directory) ? [self::address(self::base('layouts/comum'), 'estrutura.css')] : [];
        return $slug !== self::STANDARD && is_file("{$directory}/assets/layout.css") ? [...$sheets, self::address($directory, 'layout.css')] : [];
    }

    /** As estruturas feitas só para modelos dividem telas e estilo na pasta comum. */
    private static function shares(string $directory): bool
    {
        return in_array(basename($directory), self::STRUCTURES, true) && dirname($directory) === self::base('layouts');
    }

    /** As @font-face das fontes compartilhadas que o layout em uso oferece. As próprias dele estão em layout.css. */
    public static function faces(): string
    {
        $css = '';
        foreach (array_intersect_key(self::letters(), self::all()[self::active()]['families']) as [$name, , $file, $weights]) {
            $css .= "@font-face{font-family:\"{$name}\";src:url(" . strtok(self::asset("fonts/{$file}"), '?') . ") format(\"woff2\");font-weight:{$weights};font-display:swap}";
        }
        return $css;
    }

    /** Como a loja vende com o layout em uso: cart é o carrinho; quote, price e buy são da estrutura Serviços. */
    public static function sale(): string
    {
        return self::all()[self::active()]['sale'];
    }

    /** Quantos atalhos de categoria cabem na página inicial do layout em uso. */
    public static function tiles(): int
    {
        return self::all()[self::active()]['tiles'];
    }

    /** Altura fixa do topo da página inicial no layout em uso, para 1920 de largura. Nulo: a medida padrão. */
    public static function hero(): ?int
    {
        return self::all()[self::active()]['hero'];
    }

    /**
     * Altura com que cortar uma foto de produto nesta largura. O normal é quadrado; um layout com `photo` (altura dividida
     * pela largura) mantém em pé a foto que já é em pé, para não cortar o rosto de quem veste. As outras seguem quadradas.
     */
    public static function height(string $path, int $width): int
    {
        $shape = self::all()[self::active()]['photo'];
        return $shape > 1 && self::upright($path) ? (int)round($width * $shape) : $width;
    }

    /** O layout em uso evita repetir, numa vitrine da página inicial, os produtos das vitrines de cima? */
    public static function varied(): bool
    {
        return self::all()[self::active()]['varied'];
    }

    /** O layout em uso só recebe pedido de orçamento, sem compra pela loja? */
    public static function quotes(): bool
    {
        return in_array(self::sale(), ['quote', 'price'], true);
    }

    /** Imagem de capa para a lista do painel. */
    public static function cover(string $slug): ?string
    {
        ['directory' => $directory, 'cover' => $cover] = self::all()[$slug] ?? ['directory' => '', 'cover' => ''];
        return $slug !== self::STANDARD && is_file("{$directory}/assets/{$cover}") ? self::address($directory, $cover) : null;
    }

    /**
     * Layouts pagos que a Moves oferece e esta loja ainda não tem. A lista fica em config/layouts.php.
     *
     * @return array<string,array{name:string,segment:string,description:string,price:float,image:string,demo:string}>
     */
    public static function offers(?array $list = null): array
    {
        $ready = [];
        foreach ($list ?? require dirname(__DIR__, 3) . '/config/layouts.php' as $slug => $offer) {
            // Sem nome ou sem preço ainda não é uma oferta.
            if (isset(self::all()[$slug]) || empty($offer['name']) || (float)($offer['price'] ?? 0) <= 0) {
                continue;
            }
            $safe = static fn(string $key): string => preg_match('~^https://[^\s"<>]+$~', (string)($offer[$key] ?? '')) ? $offer[$key] : '';
            $ready[$slug] = ['name' => (string)$offer['name'], 'segment' => (string)($offer['segment'] ?? ''), 'description' => (string)($offer['description'] ?? ''), 'price' => (float)$offer['price'], 'image' => $safe('image'), 'demo' => $safe('demo')];
        }
        return $ready;
    }

    /**
     * Copia para a loja um layout que veio de fora, de uma pasta ou de um .zip. Só pela linha de comando:
     * um layout tem código PHP, então nunca pode chegar por um formulário.
     *
     * @return string nome da pasta instalada
     */
    public static function install(string $source, ?string $target = null): string
    {
        $target ??= self::base('layouts-moves');
        $work = sys_get_temp_dir() . '/layout-' . bin2hex(random_bytes(6));
        try {
            if (is_file($source)) {
                self::unzip($source, $work);
                $source = $work;
            }
            if (!is_file("{$source}/layout.php")) {
                $inside = glob("{$source}/*/layout.php") ?: [];
                $source = count($inside) === 1 ? dirname($inside[0]) : throw new ShopException('Não achei o arquivo layout.php do layout.');
            }
            $manifest = self::read($source) ?? throw new ShopException('O arquivo layout.php não é válido ou foi feito para outra versão da loja.');
            $slug = (string)($manifest['slug'] ?? basename((string)realpath($source)));
            if (!preg_match(self::NAME, $slug) || $slug === self::STANDARD || is_dir(self::base('layouts') . "/{$slug}") || !empty(self::all()[$slug]['free'])) {
                throw new ShopException("O nome \"{$slug}\" não pode ser usado por um layout instalado.");
            }
            $files = self::files($source);
            $new = "{$target}/.{$slug}.novo";
            $old = "{$target}/.{$slug}.antigo";
            self::erase($new);
            self::erase($old);
            foreach ($files as $file) {
                if (!is_dir(dirname("{$new}/{$file}")) && !mkdir(dirname("{$new}/{$file}"), 0775, true)) {
                    throw new ShopException("Sem permissão para escrever em {$target}.");
                }
                copy("{$source}/{$file}", "{$new}/{$file}");
            }
            // A troca é por nome, então a loja nunca vê a pasta pela metade.
            if (is_dir("{$target}/{$slug}")) {
                rename("{$target}/{$slug}", $old);
            }
            rename($new, "{$target}/{$slug}");
            self::erase($old);
            self::$all = null;
            return $slug;
        } finally {
            self::erase($work);
        }
    }

    /** @return list<string> caminhos relativos, só dos tipos que um layout usa */
    private static function files(string $source): array
    {
        $files = [];
        $source = (string)realpath($source);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
            // Arquivos ocultos, como os do Git e do macOS, ficam de fora sem reclamar.
            if (preg_match('~(^|/)(\.|__MACOSX)~', $path)) {
                continue;
            }
            if ($file->isLink() || !$file->isFile() || !in_array(strtolower($file->getExtension()), self::FILES, true)) {
                throw new ShopException("O layout tem um arquivo que não é aceito: {$path}");
            }
            $files[] = $path;
        }
        return $files;
    }

    private static function unzip(string $file, string $target): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            throw new ShopException('Não consegui abrir o arquivo .zip.');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if (str_starts_with($name, '/') || str_contains($name, ':') || in_array('..', explode('/', $name), true)) {
                throw new ShopException('O .zip tem um caminho que sai da pasta do layout.');
            }
        }
        $done = $zip->extractTo($target);
        $zip->close();
        if (!$done) {
            throw new ShopException('Não consegui extrair o arquivo .zip.');
        }
    }

    private static function erase(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }

    /** Lê o layout.php. Um arquivo com defeito tira o layout da lista em vez de derrubar a loja. */
    private static function read(string $directory): ?array
    {
        try {
            $manifest = (static fn(string $file): mixed => require $file)("{$directory}/layout.php");
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'shop', ['event_type' => 'layout_ignored', 'directory' => basename($directory)]);
            return null;
        }
        return is_array($manifest) && !empty($manifest['name']) && (int)($manifest['contract'] ?? 0) === self::CONTRACT ? $manifest : null;
    }

    /** Os modelos de modelos.php, já com as cores calculadas. @return array<string,array> */
    private static function models(array $structure, string $directory, bool $free): array
    {
        if (!is_file("{$directory}/modelos.php")) {
            return [];
        }
        $ready = [];
        foreach ((array)require "{$directory}/modelos.php" as $slug => $model) {
            [$display, $body, $weight, $case] = $model['letters'] + [3 => 'none'];
            $letters = self::letters();
            $families = array_intersect_key($letters, [$display => 1, $body => 1]);
            $ready[$slug] = self::complete([
                'segment' => $model['uses'],
                'theme' => ['body' => $letters[$body][1], 'display' => $letters[$display][1], 'display-weight' => $weight, 'display-case' => $case, 'display-stretch' => '100%', 'script' => 'var(--display)', 'script-weight' => $weight, 'script-turn' => '0deg', 'script-size' => '1', 'radius' => $model['radius']]
                    + self::palette($model['colors'], !empty($structure['filled'])) + (array)($structure['theme'] ?? []),
                'fonts' => array_values(array_unique([$letters[$body][2], $letters[$display][2]])),
                'families' => array_map(static fn(array $font): array => array_slice($font, 0, 3), $families),
                'cover' => "capas/{$slug}.webp",
            ] + $model + $structure, $directory, $free);
        }
        return $ready;
    }

    /** As cores de um modelo saem de quatro; as outras são calculadas para o texto sempre poder ser lido. */
    private static function palette(array $colors, bool $filled): array
    {
        ['primary' => $primary, 'accent' => $accent, 'wash' => $wash, 'ink' => $ink] = $colors;
        $paper = $colors['paper'] ?? '#ffffff';
        $dark = Site::darken($primary, .72);
        // O texto de apoio clareia só até onde ainda se lê no fundo mais escuro dos dois.
        for ($part = .42; Site::contrast($muted = Site::blend($ink, $paper, $part), $wash) < 4.6 && $part > 0; $part -= .04);
        // $filled: o destaque da estrutura fica sobre a cor principal.
        return [
            'primary' => $primary, 'primary-dark' => $dark, 'secondary' => $primary, 'accent' => $accent, 'on-primary' => Site::ink($primary), 'on-accent' => Site::ink($accent),
            'ink' => $ink, 'muted' => $muted, 'line' => Site::blend($ink, $paper, .86), 'paper' => $paper, 'wash' => $wash, 'footer' => $colors['footer'] ?? $dark,
            'hero-ink' => $filled ? Site::ink($primary) : $ink, 'hero-mark' => 'currentColor', 'hero-back' => 'transparent',
        ];
    }

    /** Fontes compartilhadas entre os modelos. @return array<string,array{0:string,1:string,2:string,3:string}> */
    private static function letters(): array
    {
        static $letters = null;
        return $letters ??= require self::base('layouts/comum') . '/fontes.php';
    }

    private static function complete(array $manifest, string $directory, bool $free): array
    {
        return [
            'name' => (string)$manifest['name'], 'segment' => (string)($manifest['segment'] ?? ''), 'description' => (string)($manifest['description'] ?? ''),
            'version' => (string)($manifest['version'] ?? '1.0.0'), 'price' => (float)($manifest['price'] ?? 0), 'free' => $free,
            'directory' => $directory, 'theme' => (array)($manifest['theme'] ?? []), 'fonts' => (array)($manifest['fonts'] ?? []), 'families' => (array)($manifest['families'] ?? []),
            'group' => (string)($manifest['group'] ?? ''), 'words' => (string)($manifest['words'] ?? ''), 'structure' => basename($directory), 'cover' => (string)($manifest['cover'] ?? 'capa.webp'), 'sale' => (string)($manifest['sale'] ?? 'cart'), 'kit' => (array)($manifest['kit'] ?? []), 'tiles' => max(1, min(12, (int)($manifest['tiles'] ?? 4))), 'varied' => !empty($manifest['varied']), 'hero' => empty($manifest['hero']) ? null : max(400, min(1200, (int)$manifest['hero'])), 'photo' => max(1.0, min(2.0, (float)($manifest['photo'] ?? 1))),
        ];
    }

    private static function address(string $directory, string $path): string
    {
        $root = dirname(__DIR__, 3);
        return url(str_replace('\\', '/', substr($directory, strlen($root))) . "/assets/{$path}") . '?v=' . (is_file("{$directory}/assets/{$path}") ? filemtime("{$directory}/assets/{$path}") : 0);
    }

    private static function base(string $folder): string
    {
        return $folder === 'v1' ? moves_container_path('web', CONF_VIEW_THEMES) : dirname(__DIR__, 3) . "/container/web/loja/{$folder}";
    }
}
