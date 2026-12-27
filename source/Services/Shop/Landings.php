<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Sites\Sites;

/**
 * Páginas de campanha, com endereço próprio e montadas com as seções da página inicial.
 *
 * As seções, o rascunho e as versões ficam em HomePage. Aqui fica o que é só da landing page:
 * o endereço, o que vai para os buscadores e se ela está no ar.
 */
final class Landings
{
    public const PATH = '/especial/';

    /** @return list<object> com situação: draft (nunca foi ao ar), on ou off */
    public static function all(): array
    {
        return array_map([self::class, 'open'], Db::all(
            "SELECT l.*, EXISTS(SELECT 1 FROM shop_home_versions d WHERE d.landing_id=l.id AND d.status='draft') pending FROM shop_landings l WHERE l.site_id=:s ORDER BY l.active DESC, l.updated_at DESC, l.id DESC", ['s' => Sites::context()->id]
        ));
    }

    public static function find(int $id): ?object
    {
        $row = $id > 0 ? Db::one("SELECT l.*, EXISTS(SELECT 1 FROM shop_home_versions d WHERE d.landing_id=l.id AND d.status='draft') pending FROM shop_landings l WHERE l.id=:id AND l.site_id=:s", ['id' => $id, 's' => Sites::context()->id]) : null;
        return $row ? self::open($row) : null;
    }

    private static function open(object $row): object
    {
        $row->state = $row->slug === null ? 'draft' : ((int)$row->active ? 'on' : 'off');
        return $row;
    }

    /** @return list<object> as que estão no ar */
    public static function published(): array
    {
        return Db::all('SELECT id, name, slug, updated_at FROM shop_landings WHERE site_id=:s AND active=1 AND slug IS NOT NULL ORDER BY name', ['s' => Sites::context()->id]);
    }

    public static function live(string $slug): ?object
    {
        return Db::one('SELECT * FROM shop_landings WHERE slug=:s AND active=1 AND site_id=:i', ['s' => $slug, 'i' => Sites::context()->id]) ?: null;
    }

    public static function seen(object $landing): void
    {
        if (Overview::customer()) {
            Db::run('UPDATE shop_landings SET views=views+1 WHERE id=:id', ['id' => $landing->id]);
        }
    }

    /**
     * As páginas de coleção que estão no ar, com a capa de cada uma: a mais nova primeiro.
     *
     * @return list<object> name, href, image e text
     */
    public static function collections(string $except = ''): array
    {
        $list = [];
        foreach (Db::all("SELECT id, name, slug FROM shop_landings WHERE kind='collection' AND active=1 AND slug IS NOT NULL AND slug<>:s AND site_id=:i ORDER BY id DESC LIMIT 24", ['s' => $except, 'i' => Sites::context()->id]) as $landing) {
            $cover = array_values(array_filter(HomePage::current((int)$landing->id)['sections'], static fn(array $s): bool => $s['type'] === 'cover'))[0] ?? [];
            // A arte do celular é em pé, como o cartão.
            $image = ($cover['image_mobile'] ?? '') ?: ($cover['image'] ?? '');
            if ($image !== '') {
                $list[] = (object)['name' => $landing->name, 'href' => self::PATH . $landing->slug, 'image' => $image, 'text' => $cover['text'] ?? ''];
            }
        }
        return $list;
    }

    /** @param string $kind '' (campanha), capture (captação), collection (uma coleção) ou collections (a página que reúne todas) */
    public static function create(string $name, int $userId, string $kind = ''): int
    {
        $name = Site::text($name, 80);
        if (self::slug($name) === '') {
            throw new ShopException('Dê um nome para a página, como Volta às aulas.');
        }
        if ($kind === 'capture') {
            return self::start($name, HomePage::read(['meta' => ['title' => $name, 'bare' => '1'], 'sections' => ['cadastro' => ['type' => 'capture', 'show' => '1', 'title' => $name, 'text' => 'Deixe seu e-mail e receba as novidades antes de todo mundo.']]], true), $userId);
        }
        if ($kind === 'collection') {
            return self::start($name, HomePage::read(['meta' => ['title' => $name], 'sections' => [
                'capa' => ['type' => 'cover', 'show' => '1', 'title' => $name, 'show_text' => '1'],
                'fotos' => ['type' => 'looks', 'show' => '1'],
                'produtos' => ['type' => 'products', 'show' => '1', 'title' => 'Para levar agora', 'source' => 'picked', 'buy' => '1'],
                'colecoes' => ['type' => 'collections', 'show' => '1', 'title' => 'Outras coleções'],
            ]], true), $userId, 'collection');
        }
        if ($kind === 'collections') {
            return self::start($name, HomePage::read(['meta' => ['title' => $name], 'sections' => ['colecoes' => ['type' => 'collections', 'show' => '1', 'title' => $name]]], true), $userId);
        }
        return self::start($name, HomePage::read(['meta' => ['title' => $name], 'sections' => [
            'capa' => ['type' => 'cover', 'show' => '1', 'title' => $name, 'show_text' => '1'],
            'produtos' => ['type' => 'products', 'show' => '1', 'source' => 'latest', 'count' => '10'],
        ]], true), $userId);
    }

    /** A cópia parte do que está sendo editado e nasce fora do ar, com outro endereço. */
    public static function copy(object $landing, int $userId): int
    {
        $page = HomePage::draft((int)$landing->id)->page ?? HomePage::current((int)$landing->id);
        $name = mb_substr('Cópia de ' . $page['meta']['title'], 0, 80);
        return self::start($name, ['meta' => ['title' => $name, 'slug' => self::slug($name)] + $page['meta']] + $page, $userId, (string)$landing->kind);
    }

    private static function start(string $name, array $page, int $userId, string $kind = ''): int
    {
        return Db::transaction(static function () use ($name, $page, $userId, $kind): int {
            for ($slug = $page['meta']['slug'], $n = 2; self::taken($page['meta']['slug'], 0); $n++) {
                $page['meta']['slug'] = mb_substr($slug, 0, 74) . "-{$n}";
            }
            $id = Db::insert('shop_landings', ['site_id' => Sites::context()->id, 'name' => $name, 'kind' => $kind, 'updated_at' => date('Y-m-d H:i:s')]);
            HomePage::saveDraft($page, 0, $userId, $id);
            return $id;
        });
    }

    /** Tira do ar ou põe de volta o que já foi publicado. O endereço continua reservado. */
    public static function show(object $landing, bool $on): void
    {
        if ($landing->slug === null) {
            throw new ShopException('Abra a página e publique pela primeira vez.');
        }
        Db::update('shop_landings', (int)$landing->id, ['active' => (int)$on, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    public static function remove(object $landing): void
    {
        Db::transaction(static function () use ($landing): void {
            Db::run('DELETE FROM shop_home_versions WHERE landing_id=:id', ['id' => $landing->id]);
            Db::run('DELETE FROM shop_landings WHERE id=:id', ['id' => $landing->id]);
        });
    }

    /** O que é da página, e não de uma seção. @return array{title:string,slug:string,description:string,bare:bool} */
    public static function read(mixed $meta): array
    {
        $meta = is_array($meta) ? $meta : [];
        $title = Site::text($meta['title'] ?? '', 80);
        return ['title' => $title, 'slug' => self::slug(Site::text($meta['slug'] ?? '', 120)) ?: self::slug($title), 'description' => Site::text($meta['description'] ?? '', 160), 'bare' => !empty($meta['bare'])];
    }

    /** @return list<string> */
    public static function problems(array $meta, int $id): array
    {
        return array_values(array_filter([
            $meta['title'] === '' ? 'em Dados da página, escreva o título.' : '',
            $meta['slug'] === '' ? 'em Dados da página, escreva o endereço com letras ou números.' : '',
            $meta['slug'] !== '' && self::taken($meta['slug'], $id) ? 'em Dados da página, troque o endereço. Outra página já usa ' . self::PATH . "{$meta['slug']}." : '',
        ]));
    }

    /** Chamado por HomePage ao publicar. Quem tem o endereço antigo continua chegando na página. */
    public static function wentLive(int $id, array $meta): void
    {
        $before = self::find($id) ?? throw new ShopException('Esta página não existe mais.');
        Db::update('shop_landings', $id, ['name' => $meta['title'], 'slug' => $meta['slug'], 'active' => 1, 'updated_at' => date('Y-m-d H:i:s')]);
        Db::run("DELETE FROM shop_redirects WHERE kind='exact' AND source=:s", ['s' => self::PATH . $meta['slug']]);
        if ($before->slug !== null && $before->slug !== $meta['slug']) {
            Redirects::save(self::PATH . $before->slug, self::PATH . $meta['slug'], 'exact');
        }
    }

    private static function taken(string $slug, int $except): bool
    {
        return (bool)Db::value('SELECT 1 FROM shop_landings WHERE slug=:s AND id<>:id', ['s' => $slug, 'id' => $except]);
    }

    private static function slug(string $text): string
    {
        return trim(substr(str_slug($text), 0, 80), '-');
    }
}
