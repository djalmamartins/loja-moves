<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Sites\Contents;
use Source\Services\Sites\Sites;

/** Imagens de divulgação em quatro lugares da loja, com data para entrar e para sair. Ficam na tabela slides. */
final class Banners
{
    /** Nome, onde aparece, quantos cabem, medida no computador e medida no celular. */
    public const PLACES = [
        'home' => ['Topo da página inicial', 'O carrossel grande, na ordem da lista.', 12, [1920, 850], [1080, 1350]],
        'strip' => ['Faixa em todas as páginas', 'Uma faixa fina acima do menu. Vale a primeira da lista que estiver no ar.', 1, [1920, 90], [1080, 160]],
        'category' => ['Topo da categoria', 'Acima dos produtos. Com mais de um, vira carrossel. Os da própria categoria passam na frente dos gerais.', 6, [1920, 400], [1080, 600]],
        'menu' => ['Menu grande', 'Ao lado das subcategorias, só no computador. Aparece quando o menu grande está ligado em Menus.', 1, [600, 720], [600, 720]],
    ];

    /** Lugares em que o banner pode ser de uma categoria só. */
    public const BY_CATEGORY = ['category', 'menu'];

    /** Segundos de cada banner nos carrosséis: o menor, o maior e o de quem ainda não escolheu. */
    public const SECONDS = [3, 30, 7];

    /** Quanto cada banner fica à vista antes de passar sozinho. Zero: só troca à mão. */
    public static function seconds(): int
    {
        return Store::setting('banners.auto', '1') === '1' ? self::pace() : 0;
    }

    /** O tempo escolhido, mesmo com a troca automática desligada. */
    public static function pace(): int
    {
        return max(self::SECONDS[0], min(self::SECONDS[1], (int)Store::setting('banners.seconds', (string)self::SECONDS[2])));
    }

    public static function saveMotion(array $data): void
    {
        $height = $data['height'] ?? null;
        $auto = !empty($data['auto']);
        $typed = filter_var($data['seconds'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => self::SECONDS[0], 'max_range' => self::SECONDS[1]]]);
        if ($auto && $typed === false) {
            throw new ShopException('Escolha de ' . self::SECONDS[0] . ' a ' . self::SECONDS[1] . ' segundos para cada banner.');
        }
        Store::set('banners.auto', $auto ? '1' : '0');
        if ($typed !== false) {
            Store::set('banners.seconds', (string)$typed);
        }
        if (is_string($height) && isset(self::HEIGHTS[$height])) {
            Store::set('banners.height', $height);
        }
    }

    /** Atributo que liga a troca automática no carrossel da página. */
    public static function auto(): string
    {
        return ($seconds = self::seconds()) ? " data-auto=\"{$seconds}\"" : '';
    }

    /** Altura do topo da página inicial, igual para todos os banners. 'image' é a do layout, como sempre foi. */
    public const HEIGHTS = [
        'image' => ['Pela imagem', 'Segue a medida da arte.'],
        'full' => ['Tela inteira', 'Ocupa o que sobra da tela, sem rolar.'],
        'tall' => ['Alta', 'Quatro quintos da tela.'],
        'medium' => ['Média', 'Três quintos da tela.'],
    ];

    public const FITS = ['auto' => 'Automático', 'cover' => 'Preencher o espaço', 'whole' => 'Mostrar a arte inteira', 'below' => 'Começar abaixo do menu', 'above' => 'Terminar acima do texto, no celular'];

    public static function height(): string
    {
        $height = (string)Store::setting('banners.height', 'image');
        return isset(self::HEIGHTS[$height]) ? $height : 'image';
    }

    /** Atributo do carrossel da página inicial com a altura escolhida. A capa de landing page e o topo da categoria seguem a própria medida. */
    public static function stage(array $slides): string
    {
        return ($slides[0]->place ?? '') === 'home' && self::height() !== 'image' ? ' data-stage="' . self::height() . '"' : '';
    }

    /** Diz ao CSS, antes de a página aparecer, quanto da tela já está ocupado acima do topo. */
    public static function ruler(array $slides): string
    {
        return self::stage($slides) === '' ? '' : '<script>(s=>s.style.setProperty("--above",s.getBoundingClientRect().top+scrollY+"px"))(document.currentScript.parentElement)</script>';
    }

    /** Atributos do banner: ponto de foco, como a arte ocupa o espaço e o estilo que o layout já usa. */
    public static function frame(object $slide, string $style = ''): string
    {
        $spot = static fn(string $focus): string => str_replace(' ', '% ', $focus) . '%';
        $focus = (string)($slide->focus ?? '');
        // Com imagem própria, o celular só muda se ela tiver o próprio ponto; sem ela, a do computador leva o dela junto.
        $mobile = empty($slide->cover_mobile) ? $focus : (string)($slide->focus_mobile ?? '');
        $styles = array_filter([$style, $focus === '' ? '' : '--focus:' . $spot($focus), $mobile === '' ? '' : '--focus-mobile:' . $spot($mobile)]);
        return ($styles ? ' style="' . implode(';', $styles) . '"' : '') . ($focus === '' ? '' : ' data-focus') . ($mobile === '' ? '' : ' data-focus-mobile') . ' data-fit="' . ($slide->fit ?? 'auto') . '"';
    }

    /** Quando entra a imagem do celular. Com altura escolhida, celular deitado usa a do computador, que é larga como ele. */
    public static function media(array $slides): string
    {
        return '(max-width:900px)' . (self::stage($slides) === '' ? '' : ' and (orientation:portrait)');
    }

    /** Altura do recorte da imagem. Com altura escolhida, a arte vai com a medida dela e quem recorta é a tela. */
    public static function crop(array $slides, int $height): ?int
    {
        return self::stage($slides) === '' ? $height : null;
    }

    /** Ponto de foco digitado, "50 30", ou nulo. */
    private static function spot(mixed $typed): ?string
    {
        return is_string($typed) && preg_match('/\A(\d{1,3}) (\d{1,3})\z/', $typed, $at) && $at[1] <= 100 && $at[2] <= 100 ? (int)$at[1] . ' ' . (int)$at[2] : null;
    }

    /** Os que o cliente vê agora. Na categoria e no menu: os dela; sem eles, os da categoria acima; sem eles, os gerais. */
    public static function shown(string $place, ?object $category = null): array
    {
        $order = 'sort_order, id';
        $where = '';
        if (in_array($place, self::BY_CATEGORY, true)) {
            $near = array_values(array_unique([(int)($category->id ?? 0), (int)($category->parent_id ?? 0), 0]));
            $where = ' AND category_id IN (' . implode(',', $near) . ')';
            $order = 'FIELD(category_id,' . implode(',', $near) . '), ' . $order;
        }
        $found = Db::all(
            "SELECT * FROM slides WHERE status='post' AND deleted_at IS NULL AND place=:p{$where} AND " . Contents::where('slide', Sites::context()->id) . "
             AND (starts_at IS NULL OR starts_at<=:a) AND (ends_at IS NULL OR ends_at>:b) ORDER BY {$order} LIMIT " . self::PLACES[$place][2],
            ['p' => $place, 'a' => $now = date('Y-m-d H:i:s'), 'b' => $now]
        );
        // Os de uma categoria não se misturam com os da categoria acima nem com os gerais.
        return $where === '' ? $found : array_values(array_filter($found, static fn(object $b): bool => (int)$b->category_id === (int)$found[0]->category_id));
    }

    /** @return 'draft'|'waiting'|'running'|'ended' */
    public static function state(object $banner): string
    {
        $now = date('Y-m-d H:i:s');
        return match (true) {
            $banner->status !== 'post' => 'draft',
            $banner->ends_at !== null && $banner->ends_at <= $now => 'ended',
            $banner->starts_at !== null && $banner->starts_at > $now => 'waiting',
            default => 'running',
        };
    }

    /** Os lugares com os banners de cada um, para a lista do painel. */
    public static function grouped(): array
    {
        $groups = array_fill_keys(array_keys(self::PLACES), []);
        foreach (Db::all('SELECT s.*, c.name category_name FROM slides s LEFT JOIN shop_categories c ON c.id=s.category_id WHERE s.deleted_at IS NULL AND s.id IN (SELECT id FROM slides WHERE ' . Contents::where('slide') . ') ORDER BY s.sort_order, s.id') as $banner) {
            $groups[isset($groups[$banner->place]) ? $banner->place : 'home'][] = $banner;
        }
        return $groups;
    }

    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM slides WHERE id=:i AND deleted_at IS NULL AND ' . Contents::where('slide'), ['i' => $id]);
    }

    /** @param array{cover?:?string,cover_mobile?:?string} $images imagens novas; as que faltam ficam como estavam */
    public static function save(?object $banner, array $data, array $images, int $userId): int
    {
        $title = Site::text($data['title'] ?? '', 120);
        if ($title === '') {
            throw new ShopException('Escreva o título do banner.');
        }
        $place = is_string($data['place'] ?? null) && isset(self::PLACES[$data['place']]) ? $data['place'] : 'home';
        $category = in_array($place, self::BY_CATEGORY, true) ? (int)($data['category_id'] ?? 0) : 0;
        if ($category && !Db::value('SELECT id FROM shop_categories WHERE id=:i', ['i' => $category])) {
            throw new ShopException('Escolha uma categoria que ainda existe.');
        }
        $link = trim(is_string($data['link'] ?? null) ? $data['link'] : '');
        [$from, $to] = [self::date($data['starts_at'] ?? ''), self::date($data['ends_at'] ?? '')];
        if ($from && $to && $from >= $to) {
            throw new ShopException('O fim precisa ser depois do começo.');
        }
        $sites = Contents::chosen($data);
        $cover = ($images['cover'] ?? null) ?: ($banner->cover ?? null);
        $mobile = ($images['cover_mobile'] ?? null) ?: (empty($data['remove_mobile']) ? ($banner->cover_mobile ?? null) : null);
        $status = ($data['status'] ?? '') === 'post' ? 'post' : 'draft';
        if ($status === 'post' && !$cover) {
            throw new ShopException('Escolha uma imagem antes de publicar o banner.');
        }
        $row = [
            'title' => $title, 'subtitle' => Site::text($data['subtitle'] ?? '', 300) ?: null, 'button' => Site::text($data['button'] ?? '', 60) ?: null, 'link' => $link === '' ? null : Site::link($link),
            'place' => $place, 'category_id' => $category, 'show_text' => (int)($place === 'home' && !empty($data['show_text'])), 'starts_at' => $from, 'ends_at' => $to,
            'position' => in_array($data['position'] ?? '', ['left', 'center', 'right'], true) ? $data['position'] : 'left', 'cover' => $cover, 'cover_mobile' => $mobile, 'status' => $status, 'author' => $userId,
            'focus' => self::spot($data['focus'] ?? null), 'focus_mobile' => $mobile ? self::spot($data['focus_mobile'] ?? null) : null,
            'fit' => is_string($data['fit'] ?? null) && isset(self::FITS[$data['fit']]) ? $data['fit'] : 'auto',
        ];
        if (!$banner || $banner->place !== $place) {
            $row['sort_order'] = 1 + (int)Db::value('SELECT COALESCE(MAX(sort_order),0) FROM slides WHERE place=:p', ['p' => $place]);
        }
        if ($banner) {
            Db::update('slides', (int)$banner->id, $row);
            Contents::save('slide', (int)$banner->id, $sites);
            return (int)$banner->id;
        }
        // A base exige endereço único e texto, que a loja não usa.
        $id = Db::insert('slides', $row + ['uri' => 'banner-' . bin2hex(random_bytes(6)), 'content' => $title]);
        Contents::save('slide', $id, $sites);
        return $id;
    }

    public static function move(int $id, bool $up): void
    {
        $banner = self::find($id);
        if (!$banner) {
            return;
        }
        $rows = Db::all('SELECT id, sort_order FROM slides WHERE place=:p AND deleted_at IS NULL AND ' . Contents::where('slide') . ' ORDER BY sort_order, id', ['p' => $banner->place]);
        $ids = array_map(static fn(object $b): int => (int)$b->id, $rows);
        // Reusa as posições que a lista já ocupa, para não mexer na ordem dos banners de outro site.
        $places = array_map(static fn(object $b): int => (int)$b->sort_order, $rows);
        if (count(array_unique($places)) < count($places)) {
            $places = range(1, count($places));
        }
        $from = (int)array_search($id, $ids, true);
        $to = $from + ($up ? -1 : 1);
        if (!isset($ids[$to])) {
            return;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        Db::transaction(static function () use ($ids, $places): void {
            foreach ($ids as $place => $item) {
                Db::run('UPDATE slides SET sort_order=:o WHERE id=:i', ['o' => $places[$place], 'i' => $item]);
            }
        });
    }

    public static function remove(int $id): void
    {
        Db::run('DELETE FROM slides WHERE id=:i', ['i' => $id]);
        Contents::forget('slide', $id);
    }

    private static function date(mixed $typed): ?string
    {
        $typed = is_string($typed) ? substr(trim($typed), 0, 16) : '';
        if ($typed === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $typed);
        if (!$date || $date->format('Y-m-d\TH:i') !== $typed) {
            throw new ShopException('Confira as datas digitadas.');
        }
        return $date->format('Y-m-d H:i:s');
    }

    /** Medida do lugar em pixels, no computador ou no celular. O layout em uso pode ter a sua para o topo da página inicial. @return array{int,int} */
    public static function measure(string $place, bool $mobile = false): array
    {
        $fixed = $place === 'home' && !$mobile ? Layouts::hero() : null;
        return $fixed ? [1920, $fixed] : self::PLACES[$place][$mobile ? 4 : 3];
    }

    /** No topo da página inicial, a arte que já traz o texto aparece inteira nestas alturas, para 1920 de largura. Nulo: o layout usa uma medida só. */
    public static function free(): ?array
    {
        return Layouts::hero() ? null : [480, 850];
    }

    /** Parte da imagem, em %, que a loja corta para caber no lugar. Negativo: em cima e embaixo. Positivo: dos lados. */
    public static function cut(object $banner, bool $mobile = false): int
    {
        $size = Site::size((string)($mobile ? $banner->cover_mobile : $banner->cover));
        // Com altura escolhida, o corte depende da tela de cada um: quem cuida é o ponto de foco.
        if (!$size || ($banner->place === 'home' && self::height() !== 'image')) {
            return 0;
        }
        [$width, $height] = self::measure($banner->place, $mobile);
        if ($banner->place === 'home' && !$mobile && !$banner->show_text && ($free = self::free())) {
            $height = max($free[0], min($free[1], 1920 * $size[1] / $size[0]));
        }
        $wide = ($size[0] / $size[1]) / ($width / $height);
        $cut = $wide > 1 ? 100 * (1 - 1 / $wide) : -100 * (1 - $wide);
        // Até 4% é arredondamento de medida, não corte que se perceba.
        return abs($cut) > 4 ? (int)round($cut) : 0;
    }

    /** Altura para mostrar inteira, em 1920 de largura, uma arte do topo que já traz o texto. */
    public static function artHeight(string $cover): int
    {
        $size = Site::size($cover);
        // Mais alta que a medida padrão, a arte empurraria a loja para fora da tela; baixa demais, viraria uma tira.
        return $size ? max(480, min(850, (int)round(1920 * $size[1] / $size[0]))) : 850;
    }
}
