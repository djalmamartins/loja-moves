<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Sites\Sites;

/**
 * Visuais da loja e do checkout, com edição separada do que está no ar.
 *
 * Cada linha guarda só o que muda em relação ao perfil do nicho. A loja lê a linha "site.*" de site_settings,
 * que só publish() e activate() alteram. Um visual no ar com edições ainda não publicadas tem data diferente dela.
 * Cada layout tem os seus visuais: trocar de layout não apaga nada.
 */
final class Looks
{
    /** área => linha de site_settings que a loja lê */
    private const AREAS = ['store' => 'brand', 'checkout' => 'checkout'];
    public const LIMIT = 20;
    /** São da loja, não do layout: acompanham a troca. */
    private const IDENTITY = ['logo', 'logo_dark', 'symbol', 'tagline'];

    /** @return list<object> o que está no ar primeiro, depois os guardados */
    public static function all(string $area): array
    {
        self::start($area);
        return array_map([self::class, 'open'], Db::all('SELECT l.*, u.first_name author FROM shop_looks l LEFT JOIN users u ON u.id=l.user_id WHERE l.site_id=:s AND l.area=:a AND l.layout=:y ORDER BY l.is_current DESC, l.updated_at DESC, l.id DESC', ['s' => Sites::context()->id, 'a' => $area, 'y' => self::layout()]));
    }

    public static function current(string $area): object
    {
        return self::all($area)[0];
    }

    public static function find(string $area, int $id): ?object
    {
        $row = Db::one('SELECT * FROM shop_looks WHERE id=:id AND site_id=:s AND area=:a AND layout=:y', ['id' => $id, 's' => Sites::context()->id, 'a' => $area, 'y' => self::layout()]);
        return $row ? self::open($row) : null;
    }

    /** A marca completa com este visual por cima do perfil. */
    public static function brand(object $look): array
    {
        return array_replace_recursive(Store::original()['brand'], $look->data);
    }

    /** Guarda a edição. A loja não muda. @return int nova revisão */
    public static function save(object $look, array $data, int $revision, int $userId): int
    {
        // A revisão impede que uma aba antiga apague o que outra pessoa fez.
        $done = Db::run('UPDATE shop_looks SET data=:d, revision=revision+1, user_id=:u, updated_at=NOW() WHERE id=:id AND revision=:r', ['d' => self::encode($data), 'u' => $userId, 'id' => $look->id, 'r' => $revision])->rowCount();
        if (!$done) {
            throw new ShopException('Este visual mudou em outra aba ou por outra pessoa. Atualize a página para continuar.');
        }
        return $revision + 1;
    }

    public static function publish(object $look, int $revision): void
    {
        Db::transaction(static function () use ($look, $revision): void {
            Db::all('SELECT id FROM shop_looks WHERE site_id=:s AND area=:a FOR UPDATE', ['s' => Sites::context()->id, 'a' => $look->area]);
            $row = Db::one('SELECT * FROM shop_looks WHERE id=:id', ['id' => $look->id]);
            if (!$row || (int)$row->revision !== $revision) {
                throw new ShopException('Este visual mudou em outra aba ou por outra pessoa. Atualize a página e confira antes de publicar.');
            }
            // O que estava no ar e tinha edição pendente volta ao que a loja mostrava, para ser guardado como era.
            Db::run('UPDATE shop_looks SET data=:d, is_current=0, revision=revision+1 WHERE site_id=:s AND area=:a AND layout=:y AND is_current=1 AND id<>:id', ['d' => self::live($look->area), 's' => Sites::context()->id, 'a' => $look->area, 'y' => $look->layout, 'id' => $look->id]);
            Db::run('UPDATE shop_looks SET is_current=1, live=data, published_at=NOW() WHERE id=:id', ['id' => $look->id]);
            self::write($look->area, $row->data);
        });
        Store::forget();
    }

    /** Põe na loja o visual publicado de um layout. Sem nenhum, ficam o logo e a frase da loja com as cores do layout. */
    public static function activate(string $layout): void
    {
        Db::transaction(static function () use ($layout): void {
            $identity = array_intersect_key(json_decode(self::live('store'), true), array_flip(self::IDENTITY));
            foreach (array_keys(self::AREAS) as $area) {
                $row = Db::one('SELECT * FROM shop_looks WHERE site_id=:s AND area=:a AND layout=:y AND is_current=1 FOR UPDATE', ['s' => Sites::context()->id, 'a' => $area, 'y' => $layout]);
                $keep = static fn(?string $json): string => self::encode($area === 'store' ? array_diff_key((array)json_decode((string)$json, true), array_flip(self::IDENTITY)) + $identity : (array)json_decode((string)$json, true));
                self::write($area, $keep($row->live ?? null));
                if ($row) {
                    Db::run('UPDATE shop_looks SET data=:d, live=:l, revision=revision+1 WHERE id=:id', ['d' => $keep($row->data), 'l' => $keep($row->live), 'id' => $row->id]);
                }
            }
        });
        Store::forget();
    }

    /** Desfaz as edições que ainda não foram publicadas no visual que está no ar. */
    public static function discard(object $look, int $revision, int $userId): void
    {
        if ($look->is_current) {
            self::save($look, json_decode(self::live($look->area), true), $revision, $userId);
        }
    }

    public static function copy(object $look, int $userId): int
    {
        if ((int)Db::value('SELECT COUNT(*) FROM shop_looks WHERE site_id=:s AND area=:a AND layout=:y', ['s' => Sites::context()->id, 'a' => $look->area, 'y' => $look->layout]) >= self::LIMIT) {
            throw new ShopException('Cabem ' . self::LIMIT . ' visuais. Apague um para criar outro.');
        }
        return (int)Db::insert('shop_looks', ['site_id' => Sites::context()->id, 'area' => $look->area, 'layout' => $look->layout, 'name' => mb_substr("Cópia de {$look->name}", 0, 60), 'data' => self::encode($look->data), 'user_id' => $userId, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    public static function rename(object $look, string $name): void
    {
        if ($name === '') {
            throw new ShopException('Escreva um nome para o visual.');
        }
        Db::run('UPDATE shop_looks SET name=:n WHERE id=:id', ['n' => mb_substr($name, 0, 60), 'id' => $look->id]);
    }

    public static function remove(object $look): void
    {
        if (!Db::run('DELETE FROM shop_looks WHERE id=:id AND is_current=0', ['id' => $look->id])->rowCount()) {
            throw new ShopException('O visual que está na loja não pode ser apagado. Publique outro antes.');
        }
    }

    /** Na primeira visita, o que a loja já mostra vira o visual publicado. */
    private static function start(string $area): void
    {
        $has = static fn(): bool => (bool)Db::value('SELECT 1 FROM shop_looks WHERE site_id=:s AND area=:a AND layout=:y AND is_current=1', ['s' => Sites::context()->id, 'a' => $area, 'y' => self::layout()]);
        if ($has()) {
            return;
        }
        Db::transaction(static function () use ($area, $has): void {
            Db::run("INSERT IGNORE INTO shop_settings (name, value) VALUES ('looks.lock', '')");
            Db::one("SELECT name FROM shop_settings WHERE name='looks.lock' FOR UPDATE");
            if (!$has()) {
                Db::insert('shop_looks', ['site_id' => Sites::context()->id, 'area' => $area, 'layout' => self::layout(), 'live' => self::live($area), 'name' => $area === 'store' ? \Source\Services\Sites\Modules::say('Visual da loja') : 'Checkout', 'data' => self::live($area), 'is_current' => 1, 'updated_at' => date('Y-m-d H:i:s')]);
            }
        });
    }

    /** Layout em uso na loja. */
    private static function layout(): string
    {
        return Layouts::published();
    }

    private static function write(string $area, string $data): void
    {
        $name = 'site.' . self::AREAS[$area];
        $data === '[]' ? Db::run('DELETE FROM site_settings WHERE site_id=:s AND name=:n', ['s' => Sites::context()->id, 'n' => $name]) : Store::set($name, $data);
    }

    private static function open(object $row): object
    {
        $row->pending = $row->is_current && json_decode($row->data, true) != json_decode(self::live($row->area), true);
        $row->data = (array)json_decode($row->data, true);
        $row->is_current = (bool)$row->is_current;
        $row->revision = (int)$row->revision;
        return $row;
    }

    private static function live(string $area): string
    {
        $saved = Db::value('SELECT value FROM site_settings WHERE site_id=:s AND name=:n', ['s' => Sites::context()->id, 'n' => 'site.' . self::AREAS[$area]]);
        return self::encode((array)json_decode((string)$saved, true));
    }

    private static function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
