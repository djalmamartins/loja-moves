<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Vídeos em pé da loja. O arquivo chega em pedaços, para não depender do limite de envio do servidor e para continuar
 * de onde parou quando a conexão cai. Só vira um vídeo da loja quando a pessoa salva.
 */
final class Reels
{
    public const MAX_BYTES = 104857600;
    public const MAX_SECONDS = 180;
    /** Cabe no limite de envio que o PHP traz de fábrica, 2 MB. */
    public const PIECE = 1048576;
    /** Quantos a loja guarda. Quantos aparecem numa seção é HomePage::VIDEOS. */
    public const LIMIT = 30;
    /** Produtos num vídeo, contando o principal. */
    public const PRODUCTS = 5;
    private const RULES = 'Envie um vídeo em pé, MP4 ou MOV, de até 100 MB e 3 minutos.';
    /** Um envio parado some depois disto. */
    private const KEEP = 172800;
    /** O que sobra de espaço no servidor depois do envio. */
    private const SPARE = 524288000;

    /* Envio */

    /** Começa ou retoma. @return array{token:string,received:int} */
    public static function start(int $userId, string $name, int $size, int $modified): array
    {
        if ($size < 1 || !preg_match('/\.(?:mp4|m4v|mov)$/i', $name)) {
            throw new ShopException('Este arquivo não serve. ' . self::RULES);
        }
        if ($size > self::MAX_BYTES) {
            throw new ShopException('O vídeo tem ' . number_format($size / 1048576, 0, ',', '.') . ' MB. ' . self::RULES);
        }
        $folder = self::folder();
        foreach (glob("{$folder}/*.part") ?: [] as $old) {
            if (filemtime($old) < time() - self::KEEP) {
                @unlink($old);
            }
        }
        if ($full = PlanLimits::full($size)) {
            throw new ShopException($full);
        }
        $token = sha1("{$userId}|{$name}|{$size}|{$modified}") . "-{$size}";
        $path = self::part($userId, $token);
        clearstatcache();
        $received = is_file($path) ? (int)filesize($path) : 0;
        $free = @disk_free_space($folder);
        if ($free !== false && $free < $size - $received + self::SPARE) {
            throw new ShopException('O servidor está sem espaço para este vídeo. Fale com o suporte.');
        }
        if (!is_file($path) && !@touch($path)) {
            throw new \RuntimeException("Sem permissão para gravar em {$folder}.");
        }
        return ['token' => $token, 'received' => $received];
    }

    /**
     * Junta um pedaço. Um pedaço repetido ou fora de lugar não estraga o arquivo: a resposta diz de onde continuar.
     *
     * @return array{received:int,ready:bool,seconds:int}
     */
    public static function piece(int $userId, string $token, int $offset, string $bytes): array
    {
        $path = self::part($userId, $token);
        $size = (int)substr($token, 41);
        $file = is_file($path) ? fopen($path, 'r+b') : false;
        if (!$file || !flock($file, LOCK_EX)) {
            throw new ShopException('O envio expirou. Escolha o vídeo de novo.');
        }
        $received = (int)fstat($file)['size'];
        if ($offset === $received && $bytes !== '' && $received + strlen($bytes) <= $size) {
            fseek($file, $received);
            if (fwrite($file, $bytes) !== strlen($bytes) || !fflush($file)) {
                ftruncate($file, $received);
                fclose($file);
                throw new ShopException('O servidor não conseguiu guardar o vídeo. Tente de novo em alguns minutos.');
            }
            $received += strlen($bytes);
        }
        fclose($file);
        return ['received' => $received, 'ready' => $received === $size, 'seconds' => $received === $size ? self::check($path) : 0];
    }

    public static function cancel(int $userId, string $token): void
    {
        @unlink(self::part($userId, $token));
    }

    /** Confere o vídeo inteiro e devolve a duração. O que não serve é apagado. */
    private static function check(string $path): int
    {
        $video = Mp4::read($path);
        $problem = match (true) {
            $video === null => 'O arquivo não é um vídeo ou está incompleto.',
            in_array($video['codec'], ['hvc1', 'hev1', 'dvh1', 'dvhe'], true) => 'Este vídeo está em HEVC, que muitos navegadores não tocam. No iPhone, abra Ajustes, Câmera, Formatos e escolha Mais compatível, ou exporte o vídeo em H.264.',
            !in_array($video['codec'], ['avc1', 'avc3'], true) || !in_array($video['profile'], [66, 77, 88, 100], true) => 'A codificação deste vídeo não toca em todos os navegadores. Exporte em MP4 com H.264.',
            $video['height'] <= $video['width'] => 'Este vídeo está deitado. Grave com o celular em pé, no formato 9:16.',
            $video['seconds'] > self::MAX_SECONDS + 1 => 'O vídeo passa de 3 minutos.',
            default => '',
        };
        if ($problem !== '') {
            @unlink($path);
            throw new ShopException($problem);
        }
        return max(1, (int)round($video['seconds']));
    }

    /* Cadastro */

    public static function find(int $id): ?object
    {
        return Db::one('SELECT r.*, p.name product_name, p.slug product_slug FROM shop_reels r LEFT JOIN shop_products p ON p.id=r.product_id WHERE r.id=:i', ['i' => $id]);
    }

    /** @return list<object> todos, na ordem da loja, com a foto do produto em picture quando falta a capa */
    public static function all(): array
    {
        return self::withPicture(Db::all('SELECT r.*, p.name product_name, p.slug product_slug FROM shop_reels r LEFT JOIN shop_products p ON p.id=r.product_id ORDER BY r.sort_order, r.id'));
    }

    /**
     * Os publicados, no formato da seção de vídeo da página.
     *
     * @return list<array{id:int,player:string,clip:bool,image:string,title:string,product:?object,products:list<object>,theme:string}>
     */
    public static function shown(int $limit): array
    {
        $reels = [];
        foreach (self::withPicture(Db::all("SELECT * FROM shop_reels WHERE status='post' ORDER BY sort_order, id")) as $reel) {
            // Sem capa e sem foto de produto não há o que mostrar enquanto o vídeo não carrega.
            if ($reel->picture !== '' && count($reels) < $limit) {
                $reels[] = ['id' => (int)$reel->id, 'player' => self::address($reel->video), 'clip' => true, 'image' => $reel->picture, 'title' => $reel->title !== '' ? $reel->title : ($reel->products[0]->name ?? ''), 'product' => $reel->products[0] ?? null, 'products' => $reel->products, 'theme' => $reel->theme];
            }
        }
        return $reels;
    }

    /** A página só de vídeos existe? Ligada e com algum vídeo publicado. */
    public static function hasPage(): bool
    {
        return Store::enabled('reels.page') && self::shown(1) !== [];
    }

    /** As bolinhas: os temas que o lojista escreveu, na ordem dos vídeos. @return list<array{name:string,items:list<array>}> */
    public static function themes(): array
    {
        $themes = [];
        foreach (Store::enabled('reels.themes') ? self::shown(self::LIMIT) : [] as $video) {
            if ($video['theme'] !== '') {
                // "Praia" e "praia" são o mesmo tema; vale a primeira grafia.
                $key = mb_strtolower($video['theme']);
                $themes[$key] ??= ['name' => $video['theme'], 'items' => []];
                $themes[$key]['items'][] = $video;
            }
        }
        return array_values($themes);
    }

    /** Os vídeos do próprio produto, para a página dele. O cartão do produto não entra: o cliente já está nela. */
    public static function ofProduct(int $productId): array
    {
        if (!Store::enabled('reels.product')) {
            return [];
        }
        $reels = [];
        foreach (self::withPicture(Db::all("SELECT * FROM shop_reels WHERE status='post' AND (product_id=:p OR id IN (SELECT reel_id FROM shop_reel_products WHERE product_id=:q)) ORDER BY sort_order, id LIMIT " . HomePage::VIDEOS, ['p' => $productId, 'q' => $productId])) as $reel) {
            if ($reel->picture !== '') {
                $reels[] = ['id' => (int)$reel->id, 'player' => self::address($reel->video), 'clip' => true, 'image' => $reel->picture, 'title' => $reel->title, 'product' => null, 'products' => []];
            }
        }
        return $reels;
    }

    /** A tela cheia vende? Só se o lojista ligou, e nunca onde o preço ou a compra não aparecem. */
    public static function sells(): bool
    {
        return Store::enabled('reels.buy') && Layouts::sale() === 'cart' && !Wholesale::hidden();
    }

    /** O que vai escrito com o nome do produto: o preço, o aviso de esgotado ou nada, onde o preço não aparece. */
    public static function price(object $product): string
    {
        return match (true) {
            !$product->available => 'Esgotado',
            Wholesale::hidden() || Layouts::sale() === 'quote' => '',
            default => ($product->price_max > $product->price_min ? 'a partir de ' : '') . Money::format(Money::cents($product->price_min)),
        };
    }

    /** @return list<object> os outros produtos do vídeo, para o formulário */
    public static function others(int $id): array
    {
        return Db::all('SELECT p.id, p.name, p.slug FROM shop_reel_products x JOIN shop_products p ON p.id=x.product_id WHERE x.reel_id=:i ORDER BY x.position', ['i' => $id]);
    }

    public static function address(string $video): string
    {
        return url('/' . CONF_UPLOAD_DIR . "/{$video}");
    }

    /** O vídeo tem áudio? null quando o arquivo não está nesta loja e não dá para saber. */
    public static function sound(string $address): ?bool
    {
        $folder = '/' . CONF_UPLOAD_DIR . '/';
        $path = str_starts_with($address, url($folder)) ? substr($address, strlen(url(''))) : $address;
        $path = rawurldecode((string)strtok($path, '?'));
        if (!str_starts_with($path, $folder) || str_contains($path, '..')) {
            return null;
        }
        return Mp4::read(dirname(__DIR__, 3) . $path)['sound'] ?? null;
    }

    /** De quantos em quantos segundos, no máximo, o carrossel passa sozinho. 0 é só quando a pessoa mexe. */
    public static function pace(): int
    {
        return Store::enabled('reels.auto') ? max(3, min(60, (int)Store::setting('reels.auto_seconds', '8'))) : 0;
    }

    /** @param ?string $cover imagem nova, ou null para manter a que está */
    public static function save(?object $reel, array $data, ?string $cover, int $userId): int
    {
        $products = [];
        foreach ([$data['product'] ?? '', ...array_values(is_array($data['more'] ?? null) ? $data['more'] : [])] as $link) {
            $link = is_string($link) ? trim($link) : '';
            if ($link !== '') {
                $slug = preg_match('~^/produto/([a-z0-9-]+)$~', $link, $match) ? $match[1] : '';
                $found = Db::one("SELECT id FROM shop_products WHERE slug=:s AND status='active'", ['s' => $slug]) ?? throw new ShopException('Escolha na lista um produto que está à venda, ou deixe o campo vazio.');
                $products[(int)$found->id] = $found;
            }
        }
        if (count($products) > self::PRODUCTS) {
            throw new ShopException('Um vídeo leva até ' . self::PRODUCTS . ' produtos.');
        }
        // O primeiro preenchido é o principal.
        $product = array_shift($products);
        $token = is_string($data['upload'] ?? null) ? $data['upload'] : '';
        if ($token === '' && !$reel) {
            throw new ShopException('Escolha o vídeo e espere o envio terminar.');
        }
        $row = [
            'title' => Site::text($data['title'] ?? '', 80), 'theme' => Site::text($data['theme'] ?? '', 24), 'product_id' => $product?->id, 'cover' => $cover ?? $reel->cover ?? '',
            'status' => ($data['status'] ?? '') === 'post' ? 'post' : 'draft', 'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($row['status'] === 'post' && $row['cover'] === '' && !($product && Catalog::listing(['ids' => [(int)$product->id]], 'novidades', 1)['items'][0]->image ?? null)) {
            throw new ShopException('Escolha uma capa antes de publicar.');
        }
        if (!$reel && (int)Db::value('SELECT COUNT(*) FROM shop_reels') >= self::LIMIT) {
            throw new ShopException('A loja guarda até ' . self::LIMIT . ' vídeos. Exclua um antigo para enviar outro.');
        }
        if ($token !== '') {
            $row += self::keep($userId, $token);
        }
        try {
            $id = Db::transaction(static function () use ($reel, $row, $products): int {
                if ($reel) {
                    Db::update('shop_reels', (int)$reel->id, $row);
                    $id = (int)$reel->id;
                } else {
                    $id = Db::insert('shop_reels', $row + ['sort_order' => 1 + (int)Db::value('SELECT COALESCE(MAX(sort_order),0) FROM shop_reels')]);
                }
                Db::run('DELETE FROM shop_reel_products WHERE reel_id=:i', ['i' => $id]);
                foreach ($products as $place => $other) {
                    Db::run('INSERT INTO shop_reel_products (reel_id, product_id, position) VALUES (:r, :p, :o)', ['r' => $id, 'p' => $other->id, 'o' => $place]);
                }
                return $id;
            });
        } catch (\Throwable $error) {
            if (isset($row['video'])) {
                self::erase($row['video']);
            }
            throw $error;
        }
        if ($reel && isset($row['video'])) {
            self::erase($reel->video);
        }
        return $id;
    }

    public static function publish(object $reel, bool $show): void
    {
        if ($show && self::withPicture([$reel])[0]->picture === '') {
            throw new ShopException('Escolha uma capa antes de publicar.');
        }
        Db::update('shop_reels', (int)$reel->id, ['status' => $show ? 'post' : 'draft', 'updated_at' => date('Y-m-d H:i:s')]);
    }

    public static function move(int $id, bool $up): void
    {
        Db::transaction(static function () use ($id, $up): void {
            $ids = array_map(static fn(object $r): int => (int)$r->id, Db::all('SELECT id FROM shop_reels ORDER BY sort_order, id FOR UPDATE'));
            $from = array_search($id, $ids, true);
            $to = (int)$from + ($up ? -1 : 1);
            if ($from === false || !isset($ids[$to])) {
                return;
            }
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            foreach ($ids as $place => $item) {
                Db::run('UPDATE shop_reels SET sort_order=:o WHERE id=:i', ['o' => $place + 1, 'i' => $item]);
            }
        });
    }

    /** A capa fica: ela pode ter vindo da biblioteca e estar em outro lugar da loja. */
    public static function remove(object $reel): void
    {
        Db::run('DELETE FROM shop_reels WHERE id=:i', ['i' => $reel->id]);
        self::erase($reel->video);
    }

    /* Página inicial */

    /** A página inicial publicada mostra os vídeos desta tela? */
    public static function atHome(): bool
    {
        foreach (HomePage::current()['sections'] as $section) {
            if ($section['type'] === 'video' && $section['show'] && ($section['source'] ?? '') === 'reels') {
                return true;
            }
        }
        return false;
    }

    /**
     * Põe os Reels na página inicial: na seção de vídeos em pé que já existe ou, sem ela, depois da primeira vitrine.
     *
     * @return bool true quando já foi para a loja; false quando ficou no rascunho que alguém estava montando
     */
    public static function putAtHome(int $userId): bool
    {
        $draft = HomePage::draft();
        $page = $draft->page ?? HomePage::current();
        $types = array_column($page['sections'], 'type');
        $at = null;
        foreach ($page['sections'] as $n => $section) {
            if ($section['type'] === 'video' && ($section['shape'] ?? '') === 'tall') {
                $at = $n;
                break;
            }
        }
        if ($at !== null) {
            $page['sections'][$at] = ['source' => 'reels', 'show' => true] + $page['sections'][$at];
        } else {
            if (count($types) >= HomePage::LIMIT) {
                throw new ShopException('A página inicial já tem ' . HomePage::LIMIT . ' seções. Tire uma para mostrar os Reels.');
            }
            $after = array_search('products', $types, true);
            array_splice($page['sections'], $after === false ? count($types) : $after + 1, 0, [['id' => 'reels' . bin2hex(random_bytes(3)), 'type' => 'video', 'show' => true, 'title' => 'Reels', 'source' => 'reels', 'shape' => 'tall', 'items' => []]]);
        }
        $revision = HomePage::saveDraft($page, (int)($draft->revision ?? 0), $userId);
        if ($draft) {
            return false;
        }
        HomePage::publish($revision, $userId);
        return true;
    }

    /* Arquivos */

    /** Guarda de vez o envio terminado. @return array{video:string,seconds:int} */
    private static function keep(int $userId, string $token): array
    {
        $path = self::part($userId, $token);
        clearstatcache();
        if (!is_file($path) || filesize($path) !== (int)substr($token, 41)) {
            throw new ShopException('O envio do vídeo não terminou. Escolha o arquivo de novo para continuar.');
        }
        // Dois envios ao mesmo tempo podem caber sozinhos e não caber juntos.
        if ($full = PlanLimits::full((int)filesize($path))) {
            throw new ShopException($full);
        }
        $seconds = self::check($path);
        $video = CONF_UPLOAD_MEDIA_DIR . '/reels/' . date('Y/m') . '/reel-' . bin2hex(random_bytes(8)) . '.mp4';
        $target = self::root() . "/{$video}";
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
            throw new \RuntimeException('Sem permissão para criar a pasta dos vídeos.');
        }
        if (!rename($path, $target)) {
            throw new \RuntimeException('O vídeo não pôde ser guardado.');
        }
        chmod($target, 0644);
        return ['video' => $video, 'seconds' => $seconds];
    }

    private static function erase(string $video): void
    {
        if (preg_match('~^' . CONF_UPLOAD_MEDIA_DIR . '/reels/\d{4}/\d{2}/reel-[a-f0-9]{16}\.mp4$~', $video)) {
            @unlink(self::root() . "/{$video}");
        }
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR;
    }

    /** Fora do alcance do navegador. */
    private static function folder(): string
    {
        $folder = self::root() . '/temp/reels';
        if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
            throw new \RuntimeException("Sem permissão para criar {$folder}.");
        }
        return $folder;
    }

    /** O envio é da pessoa que começou. */
    private static function part(int $userId, string $token): string
    {
        if (!preg_match('/^[a-f0-9]{40}-[1-9]\d{0,8}$/', $token)) {
            throw new ShopException('O envio expirou. Escolha o vídeo de novo.');
        }
        return self::folder() . "/{$userId}-{$token}.part";
    }

    /** Junta a cada vídeo os produtos à venda, o principal primeiro, e a imagem que o representa. */
    private static function withPicture(array $reels): array
    {
        $wanted = [];
        foreach ($reels as $reel) {
            $wanted[(int)$reel->id] = array_filter([(int)$reel->product_id]);
        }
        if ($wanted) {
            foreach (Db::all('SELECT reel_id, product_id FROM shop_reel_products WHERE reel_id IN (' . implode(',', array_keys($wanted)) . ') ORDER BY reel_id, position') as $other) {
                $wanted[(int)$other->reel_id][] = (int)$other->product_id;
            }
        }
        $ids = array_values(array_unique(array_merge([], ...array_values($wanted))));
        $products = $ids ? array_column(Catalog::listing(['ids' => $ids], 'novidades', count($ids))['items'], null, 'id') : [];
        foreach ($reels as $reel) {
            $reel->product = $products[(int)$reel->product_id] ?? null;
            $reel->products = array_values(array_filter(array_map(static fn(int $id): ?object => $products[$id] ?? null, $wanted[(int)$reel->id])));
            $reel->picture = $reel->cover !== '' ? $reel->cover : (string)($reel->products[0]->image ?? '');
        }
        return $reels;
    }
}
