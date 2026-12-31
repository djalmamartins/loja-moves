<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Starter;
use Source\Services\Shop\Store;

/** Os modelos por ramo e o ponto de partida de cada um. */
final class ModelsTest extends ShopTestCase
{
    protected function tearDown(): void
    {
        Layouts::pretend(null);
        Layouts::forget();
        parent::tearDown();
    }

    /** @return array<string,array> */
    private static function models(): array
    {
        return array_filter(Layouts::all(), static fn(array $layout): bool => (bool)$layout['kit']);
    }

    public function testThereIsOneModelForEachSegmentAndTheBeachwearLayout(): void
    {
        $models = self::models();
        self::assertCount(44, $models);
        self::assertCount(44, array_unique(array_column($models, 'name')));
        self::assertCount(8, array_unique(array_column($models, 'structure')));
        foreach (['mercado', 'cardapio', 'casa', 'pecas', 'servicos', 'comum'] as $structure) {
            self::assertArrayNotHasKey($structure, Layouts::all(), 'Uma estrutura sozinha não é um layout.');
        }
    }

    public function testEveryModelIsCompleteAndReadable(): void
    {
        foreach (self::models() as $slug => $model) {
            self::assertContains($model['group'], Layouts::GROUPS, $slug);
            self::assertNotSame('', $model['segment'], $slug);
            self::assertNotNull(Layouts::cover($slug), "{$slug} está sem capa.");
            self::assertContains($model['sale'], ['cart', 'quote', 'price', 'buy'], $slug);
            $theme = $model['theme'];
            foreach ([['ink', 'paper'], ['ink', 'wash'], ['muted', 'paper'], ['on-primary', 'primary'], ['on-accent', 'accent']] as [$text, $back]) {
                self::assertGreaterThanOrEqual(4.5, Site::contrast($theme[$text], $theme[$back]), "{$slug}: {$text} sobre {$back}.");
            }
            self::assertGreaterThanOrEqual(4.5, Site::contrast('#ffffff', $theme['footer']), "{$slug}: rodapé.");

            Layouts::pretend($slug);
            foreach ($model['fonts'] as $font) {
                self::assertStringContainsString("/assets/fonts/{$font}", Layouts::asset("fonts/{$font}"));
                self::assertFileExists(dirname(__DIR__, 2) . '/container/web/loja/' . substr(strtok(Layouts::asset("fonts/{$font}"), '?'), strlen(url('/container/web/loja/'))), "{$slug}: {$font}");
            }
            self::assertNotSame([], Layouts::stylesheets(), $slug);
        }
    }

    public function testStarterCreatesOnlyWhatIsMissing(): void
    {
        $kit = Layouts::all()['infantil']['kit'];
        $first = (string)array_key_first($kit['categories']);
        $mine = Db::insert('shop_categories', ['name' => $first, 'slug' => Catalog::uniqueSlug('shop_categories', $first), 'description' => 'Texto da loja', 'position' => 0]);
        $total = count($kit['categories']) + array_sum(array_map('count', $kit['categories']));

        Layouts::publish('infantil');
        self::assertSame($total - 1, Starter::apply('infantil')['categories']);
        self::assertSame('Texto da loja', Db::value('SELECT description FROM shop_categories WHERE id=:i', ['i' => $mine]));
        self::assertSame($kit['texts']['featured'], Store::profile('texts.featured'));

        self::assertSame(0, Starter::apply('infantil')['categories'], 'Repetir não cria nada.');
    }

    public function testAModelCanStartWithItsOwnHomePage(): void
    {
        Layouts::publish('praia');
        self::assertTrue(Starter::apply('praia')['home']);
        $sections = HomePage::current()['sections'];
        self::assertSame(array_column(Layouts::all()['praia']['kit']['home'], 'type'), array_column($sections, 'type'));
        self::assertSame(['video', 'banners'], array_column(array_filter($sections, static fn(array $section): bool => !$section['show']), 'type'), 'O que depende de foto da loja vem desligado.');
        self::assertSame([], HomePage::problems(HomePage::current()));
        self::assertCount(1, HomePage::versions());

        self::assertFalse(Starter::apply('praia')['home'], 'Uma página que já existe não é trocada.');
        self::assertCount(1, HomePage::versions());
    }

    public function testHomeSectionsFollowTheLayoutAndTheSales(): void
    {
        $ids = [];
        for ($i = 1; $i <= 7; $i++) {
            $ids[] = Db::insert('shop_categories', ['name' => "Praia {$i}", 'slug' => "praia-{$i}", 'image' => 'images/x.webp', 'position' => $i]);
        }
        $page = static fn(array $section): array => HomePage::read(['sections' => ['s1' => $section + ['show' => 1]]]);
        $tiles = ['type' => 'tiles', 'title' => 'Categorias', 'categories' => $ids];
        self::assertCount(4, $page($tiles)['sections'][0]['categories']);
        Layouts::pretend('praia');
        self::assertCount(7, HomePage::ready($page($tiles))[0]['items']);

        self::assertSame(4, $page(['type' => 'news', 'count' => 4])['sections'][0]['count']);
        self::assertSame(3, $page(['type' => 'news', 'count' => 5])['sections'][0]['count']);
        self::assertSame(0, $page(['type' => 'testimonials', 'items' => [['name' => 'Ana', 'text' => 'Boa', 'rating' => 9]]])['sections'][0]['items'][0]['rating']);
        self::assertSame('https://loja.test/v.mp4', Site::video('https://loja.test/v.mp4'));
        self::assertStringEndsWith('/videos/v.mp4', (string)Site::video('/videos/v.mp4'));
        self::assertNull(Site::video('javascript:alert(1)//.mp4'));
        self::assertNull(Site::video('//outro.test/v.mp4'));
        self::assertNull(Site::video('https://loja.test/v.mp4?x="><b'));
    }

    public function testStarterKeepsTextsAlreadySaved(): void
    {
        Store::set('site.texts', json_encode(['featured' => 'Minha vitrine']));
        Store::forget();
        Starter::apply('calcados');
        self::assertSame('Minha vitrine', Store::profile('texts.featured'));
    }

    public function testPublishingAModelDoesNotTouchTheCatalog(): void
    {
        $before = Db::value('SELECT COUNT(*) FROM shop_categories');
        Layouts::publish('esportes');
        self::assertSame($before, Db::value('SELECT COUNT(*) FROM shop_categories'));
        self::assertSame('cart', Layouts::sale());
    }

    public function testQuoteModelsDoNotSellThroughTheCart(): void
    {
        foreach (['servicos-financeiros' => true, 'turismo' => true, 'educacao' => false, 'supermercados' => false] as $slug => $quotes) {
            Layouts::pretend($slug);
            self::assertSame($quotes, Layouts::quotes(), $slug);
        }
        self::assertStringEndsWith('/ajuda', Site::contact('Oi'), 'Sem WhatsApp, o pedido vai para a ajuda.');
    }

    public function testStandardHasNoStartingPoint(): void
    {
        self::assertNull(Starter::summary(Layouts::STANDARD));
        $this->expectException(ShopException::class);
        Starter::apply(Layouts::STANDARD);
    }
}
