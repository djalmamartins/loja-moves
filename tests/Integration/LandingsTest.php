<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Landings;
use Source\Services\Shop\Redirects;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

/** Landing pages: endereço próprio, rascunho separado e a página inicial sempre intacta. */
final class LandingsTest extends ShopTestCase
{
    private static function page(array $meta = []): array
    {
        return HomePage::read(['meta' => $meta + ['title' => 'Volta às aulas'], 'sections' => ['t' => ['type' => 'text', 'show' => '1', 'title' => 'Oi', 'text' => 'Texto']]], true);
    }

    private static function publish(int $id, array $meta = []): void
    {
        $revision = HomePage::saveDraft(self::page($meta), (int)(HomePage::draft($id)->revision ?? 0), 1, $id);
        HomePage::publish($revision, 1, $id);
    }

    public function testNewPageIsADraftWithItsOwnAddress(): void
    {
        $home = HomePage::current();
        $id = Landings::create('Volta às aulas', 1);
        $draft = HomePage::draft($id)->page;
        self::assertSame('volta-as-aulas', $draft['meta']['slug']);
        self::assertSame(['cover', 'products'], array_column($draft['sections'], 'type'));
        self::assertSame('draft', Landings::find($id)->state);
        self::assertNull(Landings::live('volta-as-aulas'));
        self::assertNull(HomePage::draft(), 'O rascunho da landing page não é o da página inicial.');
        self::assertStringContainsString('escolha a imagem', implode(' ', HomePage::problems($draft, $id)));
        $this->expectException(ShopException::class);
        Landings::create('!!!', 1);
    }

    public function testPublishingChangesOnlyThisPage(): void
    {
        $home = HomePage::current();
        $texts = Store::profile('texts');
        $id = Landings::create('Volta às aulas', 1);
        self::publish($id);
        self::assertSame($id, (int)Landings::live('volta-as-aulas')->id);
        self::assertSame(['text'], array_column(HomePage::current($id)['sections'], 'type'));
        self::assertSame([$home, $texts, []], [HomePage::current(), Store::profile('texts'), HomePage::versions()]);
        self::assertSame('Landing page: Volta às aulas', Site::destinations()['/especial/volta-as-aulas']);

        HomePage::publish(HomePage::saveDraft(HomePage::read(['sections' => ['x' => ['type' => 'text', 'show' => '1', 'text' => 'Inicial']]]), 0, 1), 1);
        self::assertSame('Texto', HomePage::current($id)['sections'][0]['text']);
        $other = Landings::create('Outra', 1);
        $this->expectException(ShopException::class);
        HomePage::restore((int)HomePage::versions($id)[0]->id, (int)HomePage::draft($other)->revision, 1, $other);
    }

    public function testOldAddressFollowsThePageAndAddressesDoNotRepeat(): void
    {
        $id = Landings::create('Volta às aulas', 1);
        self::publish($id);
        self::publish($id, ['slug' => 'Mochilas 2027']);
        self::assertSame(url('/especial/mochilas-2027'), Redirects::find('/especial/volta-as-aulas', false));
        self::publish($id, ['slug' => 'volta-as-aulas']);
        self::assertNull(Redirects::find('/especial/volta-as-aulas', false), 'Voltar ao endereço antigo não pode prender o cliente num círculo.');
        self::assertSame(url('/especial/volta-as-aulas'), Redirects::find('/especial/mochilas-2027', false));

        self::assertStringContainsString('Outra página já usa', implode(' ', HomePage::problems(self::page(), $id + 1)));
        self::assertSame('volta-as-aulas-2', HomePage::draft(Landings::create('Volta às aulas', 1))->page['meta']['slug']);
    }

    public function testCopyHideAndRemove(): void
    {
        $id = Landings::create('Volta às aulas', 1);
        self::publish($id, ['bare' => '1']);
        $copy = Landings::copy(Landings::find($id), 1);
        self::assertSame(['Cópia de Volta às aulas', 'copia-de-volta-as-aulas', true], array_values(array_intersect_key(HomePage::draft($copy)->page['meta'], ['title' => 1, 'slug' => 1, 'bare' => 1])));

        Landings::show(Landings::find($id), false);
        self::assertSame([null, 'off'], [Landings::live('volta-as-aulas'), Landings::find($id)->state]);
        Landings::show(Landings::find($id), true);
        self::assertNotNull(Landings::live('volta-as-aulas'));
        Landings::remove(Landings::find($id));
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_home_versions WHERE landing_id=:l', ['l' => $id]));
        self::assertNotNull(HomePage::draft($copy));
        $this->expectException(ShopException::class);
        Landings::show(Landings::find($copy), true);
    }

    public function testEachPageHasItsOwnOpening(): void
    {
        self::assertArrayNotHasKey('cover', HomePage::types());
        self::assertArrayNotHasKey('hero', HomePage::types(true));
        $sections = ['a' => ['type' => 'hero', 'show' => '1'], 'b' => ['type' => 'cover', 'show' => '1', 'title' => 'Oi', 'link' => 'javascript:alert(1)', 'button' => 'Ir', 'image' => Store::profile('gallery.0.image')]];
        self::assertSame(['hero'], array_column(HomePage::read(['sections' => $sections])['sections'], 'type'));
        $page = HomePage::read(['meta' => ['title' => 'X'], 'sections' => $sections], true);
        self::assertSame(['cover'], array_column($page['sections'], 'type'));
        self::assertStringContainsString('para onde ela leva', implode(' ', HomePage::problems($page)));
        self::assertSame('', HomePage::ready($page)[0]['slide']->link);
    }
}
