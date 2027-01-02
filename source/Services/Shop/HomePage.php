<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Sites\Contents;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

/**
 * Página inicial montada por seções, com rascunho e versões. As landing pages usam o mesmo formato: nelas, $landing é
 * o número da página e 'meta' guarda título e endereço (ver Landings). Zero é a página inicial.
 *
 * Quem edita mexe só no rascunho; a loja lê a última versão publicada. Enquanto nada foi publicado por
 * aqui, a página sai dos blocos fixos de antes, com a mesma ordem, textos e imagens.
 *
 * Formato: ['sections' => [['id', 'type', 'show', ...campos]], 'texts' => [...], 'picture' => caminho].
 */
final class HomePage
{
    /** tipo => nome, explicação, ícone e quantas vezes pode aparecer */
    public const TYPES = [
        'cover' => ['Capa', 'Uma imagem grande com título e botão, no alto da página.', 'image-outline', 1],
        'hero' => ['Banners do topo', 'O carrossel grande, com os banners cadastrados.', 'albums-outline', 1],
        'products' => ['Vitrine de produtos', 'Uma fileira de produtos: em destaque, novos, em oferta, de uma categoria ou escolhidos um a um.', 'shirt-outline', 0],
        'looks' => ['Fotos para comprar', 'Fotos grandes, cada uma com a peça que aparece nela e o botão para comprar ali mesmo.', 'camera-outline', 0],
        'collections' => ['Coleções', 'As páginas de coleção que estão no ar, com a capa de cada uma.', 'layers-outline', 1],
        'banners' => ['Chamadas com imagem', 'Imagens grandes que levam para uma categoria ou página.', 'image-outline', 0],
        'tiles' => ['Atalhos de categoria', 'As categorias da loja, com foto.', 'grid-outline', 0],
        'finder' => ['Busca por opção', 'O cliente escolhe o aparelho, o carro ou outra opção e vê só o que serve.', 'search-outline', 0],
        'text' => ['Texto', 'Título, parágrafo e botão sobre a cor da loja.', 'document-text-outline', 0],
        'benefits' => ['Vantagens da loja', 'Até quatro frases curtas com ícone.', 'shield-checkmark-outline', 0],
        'video' => ['Reels e vídeos', 'Os vídeos em pé da tela Reels, ou vídeos do YouTube, do Vimeo e arquivos .mp4, cada um com o produto que aparece nele.', 'play-circle-outline', 0],
        'testimonials' => ['Depoimentos', 'O que os clientes disseram, das avaliações da loja ou escrito por você.', 'chatbubbles-outline', 0],
        'news' => ['Notícias', 'Os últimos textos publicados no blog.', 'newspaper-outline', 0],
        'capture' => ['Cadastro de contatos', 'Pede o e-mail do cliente, com ou sem cupom na hora.', 'mail-outline', 1],
        'gallery' => ['Instagram e fotos', 'O arroba da loja com as últimas publicações, ou com até seis fotos escolhidas por você.', 'images-outline', 0],
    ];
    /** Só um dos dois abre cada página: os banners da loja são da inicial; a capa, de uma landing page. */
    private const ONLY = ['hero' => false, 'cover' => true];
    /** Seções que mostram produtos ou a lista de contatos: sem a loja ligada no site, não aparecem. */
    private const SHOP = ['products', 'looks', 'collections', 'tiles', 'finder', 'capture'];
    public const LIMIT = 20;
    public const SOURCES = ['featured' => 'Em destaque', 'latest' => 'Mais novos, sem repetir os em destaque', 'offers' => 'Em oferta', 'sold' => 'Mais vendidos', 'sets' => 'Conjuntos', 'picked' => 'Escolhidos por mim'];
    public const VIDEOS = 10;
    /** Fotos da seção Fotos para comprar e produtos de uma vitrine escolhida à mão. */
    public const PHOTOS = 24;
    public const PICKS = 24;
    /** Quantas notícias cabem na seção. */
    public const NEWS = [3, 4, 6, 8];

    /** Textos que aparecem em toda a loja e são publicados junto. */
    private const TEXTS = ['topbar' => 120, 'search' => 60, 'newsletter' => 80, 'newsletter_text' => 160, 'signature' => 40];
    private const HISTORY = 10;

    /** Tipos que podem entrar na página. */
    public static function types(bool $landing = false): array
    {
        return array_filter(self::TYPES, static fn(string $type): bool => (self::ONLY[$type] ?? $landing) === $landing && self::fits($type), ARRAY_FILTER_USE_KEY);
    }

    private static function fits(string $type): bool
    {
        return !in_array($type, self::SHOP, true) || Modules::on('produtos', Sites::context()->id);
    }

    /** O que está no ar. */
    public static function current(int $landing = 0): array
    {
        $page = self::decode(Db::value("SELECT page FROM shop_home_versions WHERE site_id=:s AND landing_id=:l AND status='published' ORDER BY id DESC LIMIT 1", ['s' => Sites::context()->id, 'l' => $landing]));
        if ($landing) {
            return $page ?? self::read([], true);
        }
        return ['sections' => $page['sections'] ?? self::fixedBlocks()] + self::everywhere();
    }

    /** @return ?object rascunho com page, revision, updated_at e author */
    public static function draft(int $landing = 0): ?object
    {
        $row = Db::one("SELECT h.*, u.first_name author FROM shop_home_versions h LEFT JOIN users u ON u.id=h.user_id WHERE h.site_id=:s AND h.landing_id=:l AND h.status='draft' ORDER BY h.id DESC LIMIT 1", ['s' => Sites::context()->id, 'l' => $landing]);
        if ($row) {
            $row->page = self::decode($row->page) ?? self::current($landing);
        }
        return $row;
    }

    /** @return list<object> publicações, da mais nova para a mais antiga; a primeira está no ar */
    public static function versions(int $landing = 0): array
    {
        return Db::all("SELECT h.id, h.note, h.updated_at, u.first_name author FROM shop_home_versions h LEFT JOIN users u ON u.id=h.user_id WHERE h.site_id=:s AND h.landing_id=:l AND h.status='published' ORDER BY h.id DESC", ['s' => Sites::context()->id, 'l' => $landing]);
    }

    /**
     * Guarda o rascunho mesmo incompleto. A revisão impede que uma aba antiga apague o que outra pessoa fez.
     *
     * @return int nova revisão
     */
    public static function saveDraft(array $page, int $revision, int $userId, int $landing = 0): int
    {
        return Db::transaction(static function () use ($page, $revision, $userId, $landing): int {
            // Trava uma linha que sempre existe, para dois primeiros salvamentos não criarem dois rascunhos.
            Db::run("INSERT IGNORE INTO shop_settings (name, value) VALUES ('home.lock', '')");
            Db::one("SELECT name FROM shop_settings WHERE name='home.lock' FOR UPDATE");
            $draft = Db::one("SELECT id, revision FROM shop_home_versions WHERE site_id=:s AND landing_id=:l AND status='draft' ORDER BY id DESC LIMIT 1", ['s' => Sites::context()->id, 'l' => $landing]);
            if ((int)($draft->revision ?? 0) !== $revision) {
                throw new ShopException('O rascunho mudou em outra aba ou por outra pessoa. Atualize a página para continuar.');
            }
            $row = ['page' => self::encode($page), 'revision' => $revision + 1, 'user_id' => $userId, 'updated_at' => date('Y-m-d H:i:s')];
            $draft ? Db::update('shop_home_versions', (int)$draft->id, $row) : Db::insert('shop_home_versions', ['site_id' => Sites::context()->id, 'landing_id' => $landing, 'status' => 'draft'] + $row);
            return $revision + 1;
        });
    }

    public static function publish(int $revision, int $userId, int $landing = 0): void
    {
        Db::transaction(static function () use ($revision, $userId, $landing): void {
            $draft = Db::one("SELECT * FROM shop_home_versions WHERE site_id=:s AND landing_id=:l AND status='draft' ORDER BY id DESC LIMIT 1 FOR UPDATE", ['s' => Sites::context()->id, 'l' => $landing]);
            if (!$draft) {
                throw new ShopException('Não há nada novo para publicar.');
            }
            if ((int)$draft->revision !== $revision) {
                throw new ShopException('O rascunho mudou em outra aba ou por outra pessoa. Atualize a página e confira antes de publicar.');
            }
            $page = self::decode($draft->page) ?? [];
            if ($problems = self::problems($page, $landing)) {
                throw new ShopException('Antes de publicar: ' . $problems[0]);
            }
            $now = date('Y-m-d H:i:s');
            // A página de antes do editor vira a primeira versão, para dar para voltar a ela.
            if (!$landing && !Db::value("SELECT 1 FROM shop_home_versions WHERE site_id=:s AND landing_id=0 AND status='published' LIMIT 1", ['s' => Sites::context()->id])) {
                Db::insert('shop_home_versions', ['site_id' => Sites::context()->id, 'status' => 'published', 'page' => self::encode(self::current()), 'note' => 'Como estava antes do editor', 'updated_at' => $now]);
            }
            Db::insert('shop_home_versions', ['site_id' => Sites::context()->id, 'landing_id' => $landing, 'status' => 'published', 'page' => self::encode($page), 'user_id' => $userId, 'updated_at' => $now]);
            Db::run('DELETE FROM shop_home_versions WHERE id=:id', ['id' => $draft->id]);
            if ($landing) {
                Landings::wentLive($landing, $page['meta']);
            } else {
                $saved = json_decode((string)Db::value("SELECT value FROM site_settings WHERE site_id=:s AND name='site.texts'", ['s' => Sites::context()->id]), true) ?: [];
                Store::set('site.texts', self::encode(array_replace($saved, $page['texts'])));
                Store::set('site.newsletter_image', self::encode($page['picture'] ?: null));
            }
            $old = Db::all("SELECT id FROM shop_home_versions WHERE site_id=:s AND landing_id=:l AND status='published' ORDER BY id DESC LIMIT 100 OFFSET " . self::HISTORY, ['s' => Sites::context()->id, 'l' => $landing]);
            foreach ($old as $row) {
                Db::run('DELETE FROM shop_home_versions WHERE id=:id', ['id' => $row->id]);
            }
        });
    }

    public static function discard(int $landing = 0): void
    {
        Db::run("DELETE FROM shop_home_versions WHERE site_id=:s AND landing_id=:l AND status='draft'", ['s' => Sites::context()->id, 'l' => $landing]);
    }

    /** Traz uma publicação antiga para o rascunho. A loja só muda quando a pessoa publicar. */
    public static function restore(int $versionId, int $revision, int $userId, int $landing = 0): void
    {
        $page = self::decode(Db::value("SELECT page FROM shop_home_versions WHERE id=:id AND site_id=:s AND landing_id=:l AND status='published'", ['id' => $versionId, 's' => Sites::context()->id, 'l' => $landing]));
        self::saveDraft($page ?? throw new ShopException('Essa versão não existe mais.'), $revision, $userId, $landing);
    }

    /** Põe no rascunho a página que vem com a loja. */
    public static function startOver(int $revision, int $userId): void
    {
        $profile = Store::original();
        $texts = [];
        foreach (self::TEXTS as $key => $limit) {
            $texts[$key] = (string)($profile['texts'][$key] ?? '');
        }
        self::saveDraft(['sections' => self::fromBlocks(Site::arrange((array)($profile['home'] ?? [])), $profile), 'texts' => $texts, 'picture' => (string)($profile['newsletter_image'] ?? '')], $revision, $userId);
    }

    /** Lê o formulário do editor. Nada é recusado aqui: o que falta aparece em problems(). */
    public static function read(array $input, bool $landing = false): array
    {
        $types = self::types($landing);
        $sections = [];
        $used = [];
        foreach (array_slice((array)($input['sections'] ?? []), 0, self::LIMIT, true) as $id => $row) {
            $type = is_array($row) ? ($row['type'] ?? '') : '';
            $limit = is_string($type) ? ($types[$type][3] ?? null) : null;
            if ($limit === null || !preg_match('/^[a-z0-9]{1,24}$/', (string)$id) || ($limit && ($used[$type] ?? 0) >= $limit)) {
                continue;
            }
            $used[$type] = ($used[$type] ?? 0) + 1;
            $sections[] = ['id' => (string)$id, 'type' => $type, 'show' => !empty($row['show'])] + self::fields($type, $row);
        }
        if ($landing) {
            return ['meta' => Landings::read($input['meta'] ?? null), 'sections' => $sections];
        }
        $texts = [];
        foreach (self::TEXTS as $key => $limit) {
            $texts[$key] = Site::text($input['texts'][$key] ?? '', $limit);
        }
        return ['sections' => $sections, 'texts' => $texts, 'picture' => Site::keepImage($input['picture'] ?? '') ?? ''];
    }

    private static function fields(string $type, array $row): array
    {
        $rows = static fn(int $limit): array => array_filter(array_slice(array_values((array)($row['items'] ?? [])), 0, $limit), 'is_array');
        $link = static fn(mixed $value): string => is_string($value) ? mb_substr(trim($value), 0, 255) : '';
        switch ($type) {
            case 'cover':
                return [
                    'image' => Site::keepImage($row['image'] ?? '') ?? '', 'image_mobile' => Site::keepImage($row['image_mobile'] ?? '') ?? '', 'title' => Site::text($row['title'] ?? '', 120), 'text' => Site::text($row['text'] ?? '', 200),
                    'button' => Site::text($row['button'] ?? '', 40), 'link' => $link($row['link'] ?? ''), 'position' => in_array($row['position'] ?? '', ['center', 'right'], true) ? $row['position'] : 'left', 'show_text' => !empty($row['show_text']),
                ];
            case 'products':
                $source = (string)(is_string($row['source'] ?? null) ? $row['source'] : '');
                return ['eyebrow' => Site::text($row['eyebrow'] ?? '', 40), 'title' => Site::text($row['title'] ?? '', 80), 'source' => isset(self::SOURCES[$source]) || preg_match('/^category:\d{1,9}$/', $source) ? $source : 'latest', 'count' => in_array((int)($row['count'] ?? 5), [10, 15], true) ? (int)$row['count'] : 5, 'carousel' => !empty($row['carousel']),
                    'picks' => self::picks($row['picks'] ?? null), 'buy' => !empty($row['buy']), 'button' => Site::text($row['button'] ?? '', 40), 'link' => $link($row['link'] ?? '')];
            case 'looks':
                $items = [];
                foreach ($rows(self::PHOTOS) as $item) {
                    if ($image = Site::keepImage($item['image'] ?? '')) {
                        $items[] = ['image' => $image, 'product' => $link($item['product'] ?? ''), 'alt' => Site::text($item['alt'] ?? '', 120)];
                    }
                }
                return ['title' => Site::text($row['title'] ?? '', 80), 'text' => Site::text($row['text'] ?? '', 300), 'items' => $items];
            case 'collections':
                return ['title' => Site::text($row['title'] ?? '', 80), 'text' => Site::text($row['text'] ?? '', 300)];
            case 'tiles':
                return ['title' => Site::text($row['title'] ?? '', 80), 'categories' => array_slice(array_values(array_unique(array_filter(array_map('intval', array_filter((array)($row['categories'] ?? []), 'is_scalar'))))), 0, Layouts::tiles())];
            case 'finder':
                return ['title' => Site::text($row['title'] ?? '', 80), 'text' => Site::text($row['text'] ?? '', 160), 'option' => Site::text($row['option'] ?? '', 60), 'button' => Site::text($row['button'] ?? '', 40)];
            case 'text':
                return ['title' => Site::text($row['title'] ?? '', 80), 'text' => Site::text($row['text'] ?? '', 600), 'button' => Site::text($row['button'] ?? '', 40), 'link' => $link($row['link'] ?? '')];
            case 'benefits':
                $items = [];
                foreach ($rows(4) as $item) {
                    if (($title = Site::text($item['title'] ?? '', 40)) !== '') {
                        $items[] = [is_string($item['icon'] ?? null) && isset(Site::ICONS[$item['icon']]) ? $item['icon'] : 'box', $title, Site::text($item['text'] ?? '', 60)];
                    }
                }
                return ['items' => $items];
            case 'banners':
                $items = [];
                foreach ($rows(6) as $item) {
                    $banner = [
                        'label' => Site::text($item['label'] ?? '', 40), 'title' => Site::text($item['title'] ?? '', 80), 'text' => Site::text($item['text'] ?? '', 120), 'button' => Site::text($item['button'] ?? '', 40), 'link' => $link($item['link'] ?? ''),
                        'image' => Site::keepImage($item['image'] ?? '') ?? '', 'tone' => ($item['tone'] ?? '') === 'dark' ? 'dark' : 'light', 'script' => !empty($item['script']),
                        // Arte que já traz o texto: aparece inteira, na largura do conteúdo.
                        'whole' => !empty($item['whole']), 'image_mobile' => Site::keepImage($item['image_mobile'] ?? '') ?? '',
                    ];
                    if ($banner['title'] . $banner['text'] . $banner['image'] . $banner['link'] !== '') {
                        $items[] = $banner;
                    }
                }
                return ['items' => $items];
            case 'video':
                $items = [];
                foreach ($rows(self::VIDEOS) as $item) {
                    $video = ['video' => $link($item['video'] ?? ''), 'image' => Site::keepImage($item['image'] ?? '') ?? '', 'product' => $link($item['product'] ?? ''), 'title' => Site::text($item['title'] ?? '', 80)];
                    if (implode('', $video) !== '') {
                        $items[] = $video;
                    }
                }
                // Quem não diz de onde vêm os vídeos escreveu os endereços, ou ainda não tem nenhum e começa pela tela Reels.
                $source = in_array($row['source'] ?? '', ['reels', 'links'], true) ? $row['source'] : ($items || ($row['shape'] ?? '') === 'wide' ? 'links' : 'reels');
                return ['title' => Site::text($row['title'] ?? '', 80), 'source' => $source, 'shape' => $source === 'reels' || ($row['shape'] ?? '') === 'tall' ? 'tall' : 'wide', 'items' => $items];
            case 'testimonials':
                $items = [];
                foreach ($rows(6) as $item) {
                    $said = ['text' => Site::text($item['text'] ?? '', 400), 'name' => Site::text($item['name'] ?? '', 60), 'detail' => Site::text($item['detail'] ?? '', 60)];
                    if (implode('', $said) !== '') {
                        $rating = is_scalar($item['rating'] ?? null) ? (int)$item['rating'] : 0;
                        $items[] = $said + ['rating' => $rating >= 1 && $rating <= 5 ? $rating : 0];
                    }
                }
                return ['title' => Site::text($row['title'] ?? '', 80), 'items' => $items];
            case 'capture':
                return [
                    'title' => Site::text($row['title'] ?? '', 80), 'text' => Site::text($row['text'] ?? '', 300), 'button' => Site::text($row['button'] ?? '', 30), 'done' => Site::text($row['done'] ?? '', 160),
                    'image' => Site::keepImage($row['image'] ?? '') ?? '', 'ask_name' => !empty($row['ask_name']), 'wheel' => is_scalar($row['wheel'] ?? null) ? max(0, (int)$row['wheel']) : 0,
                ];
            case 'news':
                return ['title' => Site::text($row['title'] ?? '', 80), 'count' => in_array((int)($row['count'] ?? 3), self::NEWS, true) ? (int)$row['count'] : 3];
            case 'gallery':
                $items = [];
                foreach ($rows(6) as $item) {
                    if ($image = Site::keepImage($item['image'] ?? '')) {
                        $items[] = ['image' => $image, 'link' => $link($item['link'] ?? '')];
                    }
                }
                return ['profile' => Site::text($row['profile'] ?? '', 80), 'source' => ($row['source'] ?? '') === 'own' ? 'own' : 'instagram', 'title' => Site::text($row['title'] ?? '', 40), 'text' => Site::text($row['text'] ?? '', 120), 'items' => $items];
        }
        return [];
    }

    /** Endereços escolhidos à mão, um por linha ou em lista. @return list<string> */
    private static function picks(mixed $list): array
    {
        $links = array_map(static fn(mixed $link): string => is_string($link) ? mb_substr(trim($link), 0, 255) : '', array_slice(array_values((array)$list), 0, self::PICKS));
        return array_values(array_unique(array_filter($links, static fn(string $link): bool => $link !== '')));
    }

    /** @return list<string> o que impede de publicar, na ordem da página */
    public static function problems(array $page, int $landing = 0): array
    {
        $problems = isset($page['meta']) ? Landings::problems($page['meta'], $landing) : [];
        $bad = static fn(string $link): bool => $link !== '' && Site::href($link) === null;
        foreach ($page['sections'] ?? [] as $section) {
            if (!$section['show']) {
                continue;
            }
            $name = self::TYPES[$section['type']][0];
            if ($section['type'] === 'cover') {
                if ($section['image'] === '') {
                    $problems[] = "em {$name}, escolha a imagem do computador.";
                }
                if ($section['title'] === '') {
                    $problems[] = "em {$name}, escreva o título.";
                }
                if ($bad($section['link']) || ($section['button'] !== '' && $section['link'] === '')) {
                    $problems[] = "em {$name}, confira para onde ela leva. Use um endereço que começa com / ou https://.";
                }
            } elseif ($section['type'] === 'banners') {
                foreach ($section['items'] as $item) {
                    $which = $item['title'] !== '' ? "a chamada \"{$item['title']}\"" : 'uma chamada';
                    if ($item['title'] === '') {
                        $problems[] = "em {$name}, escreva o título de uma chamada.";
                    }
                    if ($item['image'] === '') {
                        $problems[] = "em {$name}, escolha a imagem d{$which}.";
                    }
                    if ($item['link'] === '' || $bad($item['link'])) {
                        $problems[] = "em {$name}, confira para onde leva {$which}. Use um endereço que começa com / ou https://.";
                    }
                }
            } elseif ($section['type'] === 'products' && ($bad($section['link'] ?? '') || (($section['button'] ?? '') !== '' && ($section['link'] ?? '') === ''))) {
                $problems[] = "em {$name}, confira para onde leva o botão. Use um endereço que começa com / ou https://.";
            } elseif ($section['type'] === 'products' && $section['source'] === 'picked' && !($section['picks'] ?? [])) {
                $problems[] = "em {$name}, escolha os produtos ou troque a lista.";
            } elseif (($wrong = self::unreadable($section)) !== null) {
                $problems[] = "em {$name}, o endereço \"{$wrong}\" não é de um produto. Escreva o nome e escolha na lista.";
            } elseif ($section['type'] === 'finder' && !isset(Store::profile('options', [])[$section['option']])) {
                $problems[] = "em {$name}, escolha a opção que o cliente vai procurar.";
            } elseif ($section['type'] === 'text' && ($bad($section['link']) || ($section['button'] !== '' && $section['link'] === ''))) {
                $problems[] = "em {$name}, confira para onde leva o botão. Use um endereço que começa com / ou https://.";
            } elseif ($section['type'] === 'video' && ($section['source'] ?? '') !== 'reels') {
                foreach ($section['items'] as $n => $item) {
                    $which = 'do vídeo ' . ($n + 1);
                    if (Site::video($item['video']) === null) {
                        $problems[] = "em {$name}, confira o endereço {$which}. Copie do YouTube ou do Vimeo, ou use um endereço que termina em .mp4.";
                    }
                    if ($item['product'] !== '' && !self::product($item['product'])) {
                        $problems[] = "em {$name}, o produto {$which} não está à venda. Escolha outro ou deixe vazio.";
                    } elseif ($item['image'] === '' && !(self::product($item['product'])->image ?? null)) {
                        $problems[] = "em {$name}, escolha a capa {$which}.";
                    }
                }
            } elseif ($section['type'] === 'testimonials') {
                foreach ($section['items'] as $item) {
                    if ($item['text'] === '' || $item['name'] === '') {
                        $problems[] = "em {$name}, cada depoimento precisa do texto e do nome de quem falou.";
                        break;
                    }
                }
            } elseif ($section['type'] === 'capture' && $section['wheel']) {
                $wheel = Wheels::find($section['wheel']);
                if (!$wheel || $wheel->state === 'off' || $wheel->state === 'ended') {
                    $problems[] = "em {$name}, " . ($wheel ? "ligue \"{$wheel->name}\" em Marketing, Roleta de descontos, ou escolha outra opção." : 'a roleta escolhida não existe mais.');
                }
            } elseif ($section['type'] === 'capture' && $section['title'] === '') {
                $problems[] = "em {$name}, escreva o título.";
            } elseif ($section['type'] === 'gallery' && ($section['profile'] ?? '') !== '' && !Instagram::handle($section['profile'])) {
                $problems[] = "em {$name}, confira o arroba. Use só o nome do perfil, como @sualoja.";
            } elseif ($section['type'] === 'gallery' && array_filter($section['items'], static fn(array $item): bool => $bad($item['link']))) {
                $problems[] = "em {$name}, confira para onde levam as fotos. Use endereços que começam com / ou https://.";
            }
        }
        if (!array_filter($page['sections'] ?? [], static fn(array $section): bool => $section['show'])) {
            $problems[] = 'deixe pelo menos uma seção visível.';
        }
        return $problems;
    }

    /** Um endereço escolhido à mão que não é de produto nem de conjunto. Peça em rascunho pode: ela aparece quando for publicada. */
    private static function unreadable(array $section): ?string
    {
        $links = match (true) {
            $section['type'] === 'looks' => array_filter(array_column($section['items'], 'product'), static fn(string $link): bool => $link !== ''),
            $section['type'] === 'products' && $section['source'] === 'picked' => $section['picks'] ?? [],
            default => [],
        };
        return array_values(array_filter($links, static fn(string $link): bool => Picks::read($link) === null))[0] ?? null;
    }

    /**
     * Seções visíveis com os produtos e categorias de agora.
     *
     * @return list<array>
     */
    public static function ready(array $page): array
    {
        $featured = Catalog::listing(['featured' => true], 'novidades', 15)['items'];
        $products = static function (string $source, int $count) use ($featured): array {
            return match (true) {
                $source === 'featured' => array_slice($featured, 0, $count),
                $source === 'latest' => Catalog::listing($featured ? ['featured' => false] : [], 'novidades', $count)['items'],
                $source === 'offers' => Catalog::listing(['offers' => true], 'novidades', $count)['items'],
                $source === 'sold' => Catalog::bestsellers($count),
                $source === 'sets' => Layouts::quotes() ? [] : array_map(Bundles::card(...), Bundles::available(null, $count, true)),
                default => Catalog::listing(['category' => (int)substr($source, 9)], 'novidades', $count)['items'],
            };
        };
        $categories = null;
        $ready = $seen = [];
        foreach ($page['sections'] as $section) {
            if (!$section['show'] || !self::fits($section['type'])) {
                continue;
            }
            if ($section['type'] === 'products' || $section['type'] === 'tiles') {
                $categories ??= array_column(Catalog::categories(), null, 'id');
            }
            switch ($section['type']) {
                case 'cover':
                    // O mesmo formato de um banner do topo, para a capa seguir o desenho de cada layout.
                    $section['slide'] = $section['image'] === '' ? null : (object)[
                        'cover' => $section['image'], 'cover_mobile' => $section['image_mobile'], 'title' => $section['title'], 'subtitle' => $section['text'], 'button' => $section['button'] !== '' ? $section['button'] : 'Ver mais',
                        'link' => Site::href($section['link']) === null ? '' : $section['link'], 'position' => $section['position'], 'show_text' => $section['show_text'],
                    ];
                    break;
                case 'products':
                    $category = str_starts_with($section['source'], 'category:') ? $categories[(int)substr($section['source'], 9)] ?? null : null;
                    if ($section['source'] === 'picked') {
                        // A ordem é a de quem escolheu, com os esgotados no fim. Repetidos ficam, porque foram escolhidos.
                        $section['items'] = Picks::cards($section['picks'] ?? []);
                        $seen += Layouts::varied() ? array_fill_keys(array_column(array_slice($section['items'], 0, 4), 'id'), true) : [];
                        $section['more'] = '/loja';
                        $section['title'] = $section['title'] !== '' ? $section['title'] : 'Escolhidos da loja';
                        break;
                    }
                    // Categoria apagada ou escondida: a seção fica vazia, em vez de mostrar outra coisa.
                    $section['items'] = $category || isset(self::SOURCES[$section['source']]) ? $products($section['source'], $section['count'] + count($seen)) : [];
                    // Num layout que pede variedade, o que já apareceu numa vitrine de cima vai para o fim da fileira. Nada some.
                    $section['items'] = array_slice([...array_filter($section['items'], static fn(object $p): bool => !isset($seen[$p->id])), ...array_filter($section['items'], static fn(object $p): bool => isset($seen[$p->id]))], 0, $section['count']);
                    // Só conta como visto o que cabe na tela sem passar a fileira.
                    $seen += Layouts::varied() ? array_fill_keys(array_column(array_slice($section['items'], 0, 4), 'id'), true) : [];
                    $section['more'] = $category ? "/categoria/{$category->slug}" : (['offers' => '/ofertas', 'sets' => '/kits'][$section['source']] ?? '/loja');
                    $section['title'] = $section['title'] !== '' ? $section['title'] : ($category->name ?? ['featured' => 'Destaques', 'offers' => 'Ofertas', 'sold' => 'Mais vendidos', 'sets' => 'Conjuntos'][$section['source']] ?? 'Novidades');
                    break;
                case 'looks':
                    $section['rows'] = Picks::rows(array_map(static function (array $item): array {
                        $card = $item['product'] === '' ? null : Picks::card($item['product']);
                        return $item + ['card' => $card, 'soon' => !$card && $item['product'] !== '' && Picks::soon($item['product'])];
                    }, $section['items']));
                    break;
                case 'collections':
                    $section['items'] = Landings::collections($page['meta']['slug'] ?? '');
                    break;
                case 'tiles':
                    $chosen = $section['categories']
                        ? array_filter(array_map(static fn(int $id): ?object => $categories[$id] ?? null, $section['categories']))
                        : array_filter($categories, static fn(object $c): bool => $c->parent_id === null);
                    $section['items'] = array_slice(array_values(array_filter($chosen, static fn(object $c): bool => (bool)$c->image)), 0, Layouts::tiles());
                    break;
                case 'finder':
                    $section['groups'] = $section['option'] === '' ? [] : Catalog::grouped($section['option']);
                    break;
                case 'banners':
                    $section['items'] = array_values(array_filter($section['items'], static fn(array $item): bool => $item['image'] !== '' && $item['title'] !== ''));
                    break;
                case 'video':
                    if (($section['source'] ?? '') === 'reels') {
                        $section['items'] = Reels::shown(self::VIDEOS);
                        $section['themes'] = Reels::themes();
                        break;
                    }
                    $videos = [];
                    foreach ($section['items'] as $item) {
                        $product = self::product($item['product']);
                        $picture = $item['image'] !== '' ? $item['image'] : (string)($product->image ?? '');
                        if (($player = Site::video($item['video'])) && $picture !== '') {
                            $videos[] = ['player' => $player, 'clip' => Site::clip($item['video']), 'image' => $picture, 'title' => $item['title'] !== '' ? $item['title'] : ($product->name ?? ''), 'product' => $product];
                        }
                    }
                    $section['items'] = $videos;
                    break;
                case 'testimonials':
                    $section['written'] = (bool)$section['items'];
                    $section['items'] = $section['items']
                        ? array_values(array_filter($section['items'], static fn(array $item): bool => $item['text'] !== '' && $item['name'] !== ''))
                        : Reviews::best(6);
                    // A nota geral só vale quando os depoimentos são as avaliações da loja.
                    $section['total'] = $section['written'] ? null : Reviews::total();
                    break;
                case 'news':
                    $section['items'] = Db::all("SELECT title, subtitle, uri, cover, post_at FROM posts WHERE status='post' AND deleted_at IS NULL AND " . Contents::where('post', Sites::context()->id) . " AND post_at<=NOW() ORDER BY post_at DESC, id DESC LIMIT " . (int)$section['count']);
                    break;
                case 'capture':
                    $wheel = Wheels::find($section['wheel']);
                    // Desligada, encerrada ou sem prêmios, a seção vira só o cadastro.
                    $section['odds'] = $wheel && $wheel->state === 'running' ? WheelSpin::odds($wheel) : [];
                    $section['wheel'] = $section['odds'] ? $wheel : null;
                    break;
                case 'gallery':
                    $section = self::gallery($section);
                    $section['photos'] = $section['items'] ? [] : array_slice(array_filter([...$products('latest', 5), ...$products('featured', 5)], static fn(object $item): bool => (bool)$item->image), 0, 6);
                    break;
            }
            $ready[] = $section;
        }
        return $ready;
    }

    /**
     * As publicações do Instagram, quando há conta conectada; senão, as fotos escolhidas. Foto sem endereço abre o perfil.
     */
    private static function gallery(array $section): array
    {
        $feed = ($section['source'] ?? '') === 'own' ? null : Instagram::feed();
        // O arroba vem de Redes e anúncios. O escrito na página, de antes daquela tela, só vale enquanto ela estiver vazia.
        $handle = $feed['username'] ?? Instagram::handle((string)CONF_SOCIAL_INSTAGRAM_PAGE) ?? Instagram::handle((string)($section['profile'] ?? ''));
        $section['handle'] = $handle ?? '';
        $section['profile_url'] = $handle ? Instagram::profileUrl($handle) : '';
        // Título vazio ou que é só um arroba acompanha o arroba da loja, para o texto e o endereço não discordarem.
        if ($handle && preg_match('/^(?:@[a-z0-9._]+)?$/i', $section['title'])) {
            $section['title'] = "@{$handle}";
        }
        $names = $feed || !$section['items'] ? [] : Site::destinations();
        $section['items'] = array_map(static fn(array $item): array => ['image' => $item['image'], 'link' => $item['link'] ?: $section['profile_url'], 'label' => match (true) {
            $feed !== null => 'Publicação no Instagram' . ($item['text'] !== '' ? ": {$item['text']}" : ''),
            $item['link'] === '' => "Abrir @{$handle} no Instagram",
            default => $names[$item['link']] ?? 'Foto da galeria',
        }], $feed['posts'] ?? $section['items']);
        return $section;
    }

    /** Produto à venda de um endereço /produto/nome, com os dados do cartão da vitrine. */
    private static function product(string $link): ?object
    {
        if (!preg_match('~^/produto/([a-z0-9-]+)$~', $link, $slug)) {
            return null;
        }
        $id = (int)Db::value("SELECT id FROM shop_products WHERE slug=:s AND status='active'", ['s' => $slug[1]]);
        return $id ? Catalog::listing(['ids' => [$id]], 'novidades', 1)['items'][0] ?? null : null;
    }

    /**
     * Página com que um modelo começa. Só entra numa loja que nunca mexeu na página inicial; as seções que ainda
     * dependem de foto ou vídeo da loja vêm desligadas.
     *
     * @param list<array> $sections
     */
    public static function begin(array $sections, string $note): void
    {
        $rows = [];
        foreach ($sections as $i => $section) {
            $rows['s' . ($i + 1)] = $section + ['show' => '1'];
        }
        $page = self::read(['sections' => $rows] + self::everywhere());
        Db::insert('shop_home_versions', ['site_id' => Sites::context()->id, 'status' => 'published', 'page' => self::encode($page), 'note' => $note, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    /** Os oito blocos fixos que existiam antes do editor, já como seções. */
    private static function fixedBlocks(): array
    {
        $profile = [];
        foreach (['texts', 'benefits', 'banners', 'gallery', 'carousels'] as $key) {
            $profile[$key] = Store::profile($key, []);
        }
        return self::fromBlocks(Site::blocks(), $profile);
    }

    /** @param array<string,bool> $blocks */
    private static function fromBlocks(array $blocks, array $profile): array
    {
        $text = static fn(string $key, string $default = ''): string => (string)($profile['texts'][$key] ?? $default);
        $sections = [];
        foreach ($blocks as $block => $show) {
            [$type, $fields] = match ($block) {
                'featured', 'latest' => ['products', ['eyebrow' => $text("{$block}_eyebrow"), 'title' => $text($block, $block === 'featured' ? 'Destaques' : 'Novidades'), 'source' => $block, 'count' => 5, 'carousel' => in_array($block, (array)($profile['carousels'] ?? []), true)]],
                'tiles' => ['tiles', ['categories' => []]],
                'benefits' => ['benefits', ['items' => (array)($profile['benefits'] ?? [])]],
                'banners' => ['banners', ['items' => array_map(static fn(array $item): array => $item + ['title' => '', 'text' => '', 'button' => '', 'link' => '', 'image' => '', 'tone' => 'light', 'script' => false, 'whole' => false, 'image_mobile' => ''], array_values((array)($profile['banners'] ?? [])))]],
                'manifesto' => ['text', ['title' => $text('manifesto_title'), 'text' => $text('manifesto'), 'button' => 'Conheça a loja', 'link' => '/p/sobre']],
                'community' => ['gallery', ['title' => $text('social'), 'text' => $text('social_text'), 'items' => array_map(static fn(array $item): array => $item + ['link' => ''], array_values((array)($profile['gallery'] ?? [])))]],
                default => ['hero', []],
            };
            $sections[] = ['id' => $block, 'type' => $type, 'show' => $show] + $fields;
        }
        return $sections;
    }

    private static function everywhere(): array
    {
        $texts = [];
        foreach (self::TEXTS as $key => $limit) {
            $texts[$key] = (string)Store::profile("texts.{$key}", '');
        }
        return ['texts' => $texts, 'picture' => (string)Store::profile('newsletter_image', '')];
    }

    private static function decode(mixed $json): ?array
    {
        $page = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($page) || !isset($page['sections'])) {
            return null;
        }
        // Um tipo que esta versão do código não conhece fica de fora, em vez de derrubar a página.
        $page['sections'] = array_values(array_filter($page['sections'], static fn(array $section): bool => isset(self::TYPES[$section['type'] ?? ''])));
        return $page;
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
