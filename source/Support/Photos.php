<?php

declare(strict_types=1);

namespace Source\Support;

use MovesCode\Cropper\Cropper;

/**
 * Fotos das páginas da loja: WebP em vários tamanhos, para cada tela baixar só o que mostra.
 *
 * Enquanto uma página é montada, image() e Site::asset() registram aqui o que usaram, e dress() completa as tags da página
 * pronta. Por isso vale para qualquer layout, sem mudar os templates. O tamanho que ainda não existe ganha um endereço
 * assinado, que o desenha no primeiro pedido: a página não espera por ele.
 */
final class Photos
{
    private const WIDTHS = [160, 320, 480, 640, 800, 1080, 1440];
    private const QUALITY = 80;
    /** Quantas fotos podem ser desenhadas ao mesmo tempo. As outras esperam a vez, para uma loja nova não esgotar a memória. */
    private const AT_ONCE = 3;

    private static bool $on = false;
    /** @var array<string,array{width:int,height:int,set:string}> Endereço usado na página => o que completar na tag. */
    private static array $known = [];
    /** @var array<string,?array{file:string,key:string,width:int,height:int}> */
    private static array $files = [];

    /** @param callable():string $page Monta a página com as fotos ligadas e devolve o HTML completo. */
    public static function dressed(callable $page): string
    {
        self::$on = true;
        self::$known = [];
        try {
            return self::dress($page());
        } finally {
            self::$on = false;
        }
    }

    /** Endereço de uma foto enviada, no maior tamanho que esta página pode precisar. Nulo fora da página ou se não for uma foto. */
    public static function upload(string $path, int $width, ?int $height): ?string
    {
        return self::$on ? self::address("e/{$path}", $width, $height) : null;
    }

    /** O mesmo para uma imagem que veio com o tema. $address é o arquivo inteiro. */
    public static function theme(string $file, string $address): string
    {
        $root = self::root() . '/container/';
        if (!self::$on || !preg_match('/\.(?:webp|png|jpe?g)$/i', $file) || !str_starts_with($file, $root)) {
            return $address;
        }
        $path = 't/' . substr($file, strlen($root));
        // Miúdas não compensam: o pedido a mais custa o mesmo que a imagem.
        return ($found = self::find($path)) && $found['width'] > 320 ? (string)self::address($path, $found['width'], null) : $address;
    }

    private static function address(string $path, int $width, ?int $height): ?string
    {
        $file = self::find($path);
        if ($file === null || $width < 1 || $height !== null && $height < 1) {
            return null;
        }
        $ratio = $height === null ? $file['height'] / $file['width'] : $height / $width;
        // Ampliar só pesa: o teto é o que a foto original tem naquele recorte.
        $top = max(1, min($width, $file['width'], (int)floor($file['height'] / $ratio)));
        $set = [];
        foreach ([...array_filter(self::WIDTHS, static fn(int $w): bool => $w > $top / 7 && $w < $top * .88), $top] as $w) {
            $set[$w] = self::variant($path, $file, $w, max(1, (int)round($w * $ratio)));
        }
        $address = $set[$top];
        self::$known[$address] = ['width' => $width, 'height' => max(1, (int)round($width * $ratio)), 'set' => implode(', ', array_map(static fn(string $url, int $w): string => parse_url($url, PHP_URL_PATH) . " {$w}w", $set, array_keys($set)))];
        return $address;
    }

    /** @return ?array{file:string,key:string,width:int,height:int} */
    private static function find(string $path): ?array
    {
        if (array_key_exists($path, self::$files)) {
            return self::$files[$path];
        }
        $file = realpath(self::root() . (str_starts_with($path, 't/') ? '/container/' : '/' . CONF_UPLOAD_DIR . '/') . substr($path, 2));
        $size = $file && is_file($file) ? @getimagesize($file) : false;
        if (!$size || !$size[0] || !$size[1] || !in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return self::$files[$path] = null;
        }
        // O começo do nome é o da miniatura, para apagar a foto apagar também os tamanhos. O fim muda quando o arquivo muda.
        return self::$files[$path] = ['file' => $file, 'key' => hash('sha256', $file) . '-' . base_convert((string)filemtime($file), 10, 36), 'width' => $size[0], 'height' => $size[1]];
    }

    private static function variant(string $path, array $file, int $width, int $height): string
    {
        $name = "{$file['key']}-{$width}x{$height}.webp";
        if (is_file(self::folder() . "/{$name}")) {
            return url('/' . CONF_IMAGE_CACHE . "/{$name}");
        }
        return url("/foto/{$width}x{$height}/" . self::sign($path, $width, $height) . '/' . rtrim(strtr(base64_encode($path), '+/', '-_'), '=') . '.webp');
    }

    private static function sign(string $path, int $width, int $height): string
    {
        return substr(hash_hmac('sha256', "foto|{$path}|{$width}|{$height}", (string)getenv('APP_KEY')), 0, 24);
    }

    /** Responde a um endereço assinado: desenha, guarda e entrega. Falso quando o pedido não é de uma foto. */
    public static function serve(string $path): bool
    {
        if (!preg_match('~/foto/(\d{1,4})x(\d{1,4})/([a-f0-9]{24})/([\w-]+)\.webp$~', $path, $asked)) {
            return false;
        }
        [, $width, $height, $sign, $name] = $asked;
        $source = (string)base64_decode(strtr($name, '-_', '+/'), true);
        $file = hash_equals(self::sign($source, (int)$width, (int)$height), $sign) ? self::find($source) : null;
        $made = $file ? self::make($file, (int)$width, (int)$height) : null;
        if ($made === null) {
            http_response_code(404);
            return true;
        }
        header('Content-Type: image/webp');
        header('Content-Length: ' . filesize($made));
        header('Cache-Control: public, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        readfile($made);
        return true;
    }

    private static function make(array $file, int $width, int $height): ?string
    {
        $ready = self::folder() . "/{$file['key']}-{$width}x{$height}.webp";
        if (is_file($ready)) {
            return $ready;
        }
        $turn = fopen(sys_get_temp_dir() . '/fotos-' . substr(hash('sha256', self::root()), 0, 12) . '-' . random_int(1, self::AT_ONCE), 'c');
        if ($turn) {
            flock($turn, LOCK_EX);
        }
        $draft = self::folder() . '/novo-' . bin2hex(random_bytes(6));
        try {
            clearstatcache(true, $ready);
            if (!is_file($ready)) {
                // Desenhada à parte e só então posta no lugar: ninguém recebe um arquivo pela metade.
                $made = (new Cropper($draft, self::QUALITY, 5, true))->make($file['file'], $width, $height);
                if ($made === null || !rename($made, $ready)) {
                    return null;
                }
            }
            return $ready;
        } catch (\RuntimeException $exception) {
            AppLogger::log('warning', $exception->getMessage(), ['image' => basename($file['file'])], 'media');
            return null;
        } finally {
            if (is_dir($draft)) {
                array_map('unlink', glob("{$draft}/*") ?: []);
                rmdir($draft);
            }
            if ($turn) {
                flock($turn, LOCK_UN);
                fclose($turn);
            }
        }
    }

    /** Completa cada foto com os tamanhos, a medida que reserva o lugar e a marca da tela de carregamento. data-plain deixa a tag como está. */
    private static function dress(string $html): string
    {
        return (string)preg_replace_callback('~<(img|source|button)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~', static function (array $found): string {
            [$tag, $name] = $found;
            $attribute = ['img' => 'src', 'source' => 'srcset', 'button' => 'data-full'][$name];
            if (!preg_match('~\s' . $attribute . '="([^"]*)"~', $tag, $value) || str_contains($tag, ' data-plain')) {
                return $tag;
            }
            $photo = self::$known[htmlspecialchars_decode($value[1])] ?? null;
            if ($photo === null) {
                return $tag;
            }
            $has = static fn(string $other): bool => str_contains($tag, " {$other}=");
            $set = htmlspecialchars($photo['set']);
            if ($name === 'button') {
                return substr($tag, 0, -1) . " data-full-set=\"{$set}\">";
            }
            $more = $has('width') || $has('height') ? '' : " width=\"{$photo['width']}\" height=\"{$photo['height']}\"";
            if ($name === 'source') {
                return str_replace($value[0], " srcset=\"{$set}\"", substr($tag, 0, -1)) . ($has('sizes') ? '' : ' sizes="100vw"') . "{$more}>";
            }
            $now = $has('fetchpriority') || str_contains($tag, 'loading="eager"');
            if (!$now && !$has('loading')) {
                $more .= ' loading="lazy"';
            }
            if (!$has('sizes')) {
                $more .= ' sizes="' . ($now ? '' : 'auto, ') . self::sizes($photo['width'], $photo['height']) . '"';
            }
            return substr($tag, 0, -1) . ($has('srcset') ? '' : " srcset=\"{$set}\"") . "{$more} decoding=\"async\" data-photo>";
        }, $html);
    }

    /** Largura aproximada na tela, para quem ainda não entende sizes="auto" e para a foto do topo, que não espera o layout. */
    private static function sizes(int $width, int $height): string
    {
        return match (true) {
            // De ponta a ponta. Quando a caixa é mais alta que a foto, ela é ampliada, e a largura da tela seria pouco.
            $width >= 1600 => '(max-width:900px) 200vw, max(100vw, 1365px)',
            $width >= 1000 => '(max-width:900px) 100vw, 50vw',
            $width >= 500 => '(max-width:900px) 50vw, 25vw',
            default => (int)ceil($width / 2) . 'px',
        };
    }

    private static function folder(): string
    {
        return self::root() . '/' . CONF_IMAGE_CACHE;
    }

    private static function root(): string
    {
        return str_replace('\\', '/', dirname(__DIR__, 2));
    }
}
