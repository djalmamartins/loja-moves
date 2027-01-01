<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

/** Editor da página inicial: a loja só muda ao publicar, e nada se perde no caminho. */
final class HomePageTest extends ShopTestCase
{
    private static function setting(string $key, mixed $value): void
    {
        Store::set("site.{$key}", json_encode($value));
    }

    /** @return list<string> */
    private static function ids(array $page): array
    {
        return array_column($page['sections'], 'id');
    }

    private static function text(array $change = []): array
    {
        return $change + ['type' => 'text', 'show' => '1', 'title' => 'Oi', 'text' => 'Texto', 'button' => '', 'link' => ''];
    }

    public function testPageAssembledBeforeTheEditorKeepsOrderVisibilityTextsAndImages(): void
    {
        self::setting('home', ['manifesto' => false, 'hero' => true, 'latest' => true]);
        self::setting('texts', ['latest' => 'Recém-chegados', 'manifesto' => 'Quem somos', 'topbar' => 'Frete hoje']);
        self::setting('benefits', [['truck', 'Só esta', '']]);

        $page = HomePage::current();
        self::assertSame(['manifesto', 'hero', 'latest'], array_slice(self::ids($page), 0, 3));
        self::assertCount(count(Site::BLOCKS), $page['sections']);
        self::assertSame([false, true, true], array_slice(array_column($page['sections'], 'show'), 0, 3));
        self::assertSame('Quem somos', $page['sections'][0]['text']);
        self::assertSame(['Conheça a loja', '/p/sobre'], [$page['sections'][0]['button'], $page['sections'][0]['link']]);
        self::assertSame(['latest', 5, 'Recém-chegados'], [$page['sections'][2]['source'], $page['sections'][2]['count'], $page['sections'][2]['title']]);
        $byId = array_column($page['sections'], null, 'id');
        self::assertSame([['truck', 'Só esta', '']], $byId['benefits']['items'], 'Vantagens removidas não voltam do perfil.');
        self::assertSame(array_column(Store::profile('banners'), 'image'), array_column($byId['banners']['items'], 'image'));
        self::assertCount(6, $byId['community']['items']);
        self::assertSame('Frete hoje', $page['texts']['topbar']);
        self::assertSame([], HomePage::problems($page), 'A página que já existe pode ser publicada como está.');
    }

    public function testDraftDoesNotChangeTheStoreUntilPublished(): void
    {
        $before = HomePage::current();
        $page = HomePage::read(['sections' => ['a1' => self::text(), 'a2' => self::text(['title' => 'De novo'])], 'texts' => ['topbar' => '<b>Frete</b> grátis', 'x' => 'y'], 'picture' => '']);
        $revision = HomePage::saveDraft($page, 0, 1);
        self::assertSame(1, $revision);
        self::assertSame($before, HomePage::current());
        self::assertSame($page, HomePage::draft()->page);

        HomePage::publish($revision, 1);
        self::assertSame(['a1', 'a2'], self::ids(HomePage::current()));
        self::assertSame('Frete grátis', Store::profile('texts.topbar'));
        self::assertNull(Store::profile('texts.x'));
        self::assertNull(Store::profile('newsletter_image'));
        self::assertNull(HomePage::draft());
        self::assertNotEmpty(Store::profile('texts.featured'), 'Os textos que não são do editor continuam.');
    }

    public function testFirstPublicationKeepsThePageFromBeforeTheEditor(): void
    {
        $before = HomePage::current();
        HomePage::publish(HomePage::saveDraft(HomePage::read(['sections' => ['a1' => self::text()], 'texts' => ['topbar' => 'Outra']]), 0, 1), 1);
        $versions = HomePage::versions();
        self::assertCount(2, $versions);
        self::assertSame('Como estava antes do editor', $versions[1]->note);

        HomePage::restore((int)$versions[1]->id, 0, 1);
        self::assertSame(['a1'], self::ids(HomePage::current()), 'Trazer uma versão não muda a loja.');
        HomePage::publish((int)HomePage::draft()->revision, 1);
        self::assertSame($before, HomePage::current());
    }

    public function testOnlyTheLastTenVersionsStay(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            HomePage::publish(HomePage::saveDraft(HomePage::read(['sections' => ["n{$i}" => self::text()]]), 0, 1), 1);
        }
        self::assertCount(10, HomePage::versions());
        self::assertSame(['n12'], self::ids(HomePage::current()));
    }

    public function testOldTabCannotOverwriteOrPublishANewerDraft(): void
    {
        $page = HomePage::read(['sections' => ['a1' => self::text()]]);
        HomePage::saveDraft($page, 0, 1);
        foreach ([static fn() => HomePage::saveDraft($page, 0, 2), static fn() => HomePage::publish(0, 2), static fn() => HomePage::startOver(5, 2)] as $attempt) {
            try {
                $attempt();
                self::fail('A aba antiga passou por cima do rascunho.');
            } catch (ShopException $e) {
                self::assertStringContainsString('mudou em outra aba', $e->getMessage());
            }
        }
        self::assertSame(1, (int)Db::value("SELECT COUNT(*) FROM shop_home_versions WHERE status='draft'"));
        HomePage::discard();
        self::assertNull(HomePage::draft());
        $this->expectException(ShopException::class);
        HomePage::publish(0, 1);
    }

    public function testIncompleteBannerStaysInTheDraftButBlocksPublishing(): void
    {
        $image = Store::profile('banners.0.image');
        $banner = static fn(array $change): array => $change + ['title' => 'Nova', 'link' => '/ofertas', 'image' => $image];
        $read = static fn(array ...$items): array => HomePage::read(['sections' => ['b' => ['type' => 'banners', 'show' => '1', 'items' => $items]]]);
        self::assertSame([], HomePage::problems($read($banner([]), [])), 'A linha vazia é ignorada.');
        foreach (['imagem' => ['image' => '../../.env'], 'para onde leva' => ['link' => 'javascript:alert(1)'], 'título' => ['title' => '']] as $word => $change) {
            $page = $read($banner($change));
            self::assertCount(1, $page['sections'][0]['items']);
            self::assertStringContainsString($word, implode(' ', HomePage::problems($page)));
        }
        $revision = HomePage::saveDraft($page, 0, 1);
        try {
            HomePage::publish($revision, 1);
            self::fail('Publicou uma chamada sem título.');
        } catch (ShopException) {
            self::assertSame([], HomePage::versions(), 'Nada pode ser publicado pela metade.');
        }
        self::assertNull(Site::href('javascript:alert(1)'));
    }

    public function testImagesOutsideTheLibraryAndTheThemeAreIgnored(): void
    {
        $photo = Store::profile('gallery.2.image');
        $page = HomePage::read(['sections' => ['g' => ['type' => 'gallery', 'show' => '1', 'title' => '#x', 'items' => [['image' => $photo, 'link' => '/ofertas'], ['image' => '../../.env'], ['image' => 'brand/../../../../.env'], ['image' => ['x']], ...array_fill(0, 6, ['image' => $photo])]]], 'picture' => '/etc/passwd']);
        self::assertSame(['image' => $photo, 'link' => '/ofertas'], $page['sections'][0]['items'][0]);
        self::assertCount(3, $page['sections'][0]['items'], 'Seis linhas lidas, menos as três que não são imagens da loja.');
        self::assertSame('', $page['picture']);
    }

    public function testReadIgnoresUnknownTypesBadIdsAndExtraCarousels(): void
    {
        $page = HomePage::read(['sections' => [
            'h1' => ['type' => 'hero', 'show' => '1'], 'h2' => ['type' => 'hero', 'show' => '1'], 'x1' => ['type' => 'script'], '"><b>' => self::text(), 't1' => 'texto', 'p1' => ['type' => 'products', 'source' => "category:1' OR 1", 'count' => '999'],
        ]]);
        self::assertSame(['h1', 'p1'], self::ids($page));
        self::assertSame(['latest', 5], [$page['sections'][1]['source'], $page['sections'][1]['count']]);
        self::assertCount(HomePage::LIMIT, HomePage::read(['sections' => array_fill(1, 30, self::text())])['sections']);
        self::assertContains('deixe pelo menos uma seção visível.', HomePage::problems(HomePage::read(['sections' => ['a' => self::text(['show' => ''])]])));
    }

    public function testRepeatedShelvesShowTheirOwnProducts(): void
    {
        $category = Db::insert('shop_categories', ['name' => 'Skate', 'slug' => 'skate']);
        $products = [];
        foreach (['destaque', 'categoria', 'comum'] as $name) {
            $products[$name] = Db::insert('shop_products', ['name' => $name, 'slug' => $name, 'status' => 'active', 'featured' => (int)($name === 'destaque')]);
            $this->variant(5, '100.00', ['Tamanho' => 'M'], $products[$name]);
        }
        Db::insert('shop_product_categories', ['product_id' => $products['categoria'], 'category_id' => $category]);
        $shelf = static fn(string $source): array => ['type' => 'products', 'show' => '1', 'source' => $source];
        $ready = HomePage::ready(HomePage::read(['sections' => ['a' => $shelf('featured'), 'b' => $shelf('latest'), 'c' => $shelf("category:{$category}"), 'd' => $shelf('category:999'), 'e' => ['show' => ''] + $shelf('latest')]]));
        self::assertCount(4, $ready, 'A seção escondida não aparece.');
        $names = array_map(static fn(array $s): array => array_column($s['items'], 'name'), $ready);
        self::assertSame(['destaque'], $names[0]);
        self::assertEqualsCanonicalizing(['categoria', 'comum'], $names[1]);
        self::assertSame(['categoria'], $names[2]);
        self::assertSame([], $names[3], 'Categoria que não existe não mostra outros produtos.');
        self::assertSame(['Skate', '/categoria/skate'], [$ready[2]['title'], $ready[2]['more']]);
    }

    public function testDefaultPageComesToTheDraftWithoutThePanelEdits(): void
    {
        $default = Store::profile('texts.topbar');
        self::setting('texts', ['topbar' => 'Mudei']);
        HomePage::startOver(0, 1);
        self::assertSame($default, HomePage::draft()->page['texts']['topbar']);
        self::assertSame('Mudei', Store::profile('texts.topbar'));
    }

    public function testPreviewTextsAreNotSaved(): void
    {
        Store::pretend(['topbar' => 'Só na prévia'], null);
        self::assertSame('Só na prévia', Store::profile('texts.topbar'));
        Store::forget();
        self::assertNotSame('Só na prévia', Store::profile('texts.topbar'));
    }

    public function testVideoAddresses(): void
    {
        foreach (['https://www.youtube.com/watch?v=abcDEF12345&t=3', 'https://youtu.be/abcDEF12345?si=x', 'youtube.com/shorts/abcDEF12345', 'https://m.youtube.com/watch?app=desktop&v=abcDEF12345'] as $link) {
            self::assertStringStartsWith('https://www.youtube-nocookie.com/embed/abcDEF12345?', (string)Site::video($link), $link);
        }
        self::assertSame('https://player.vimeo.com/video/123456789?autoplay=1&muted=1&dnt=1', Site::video('https://vimeo.com/123456789'));
        foreach (['', 'https://youtube.com.outro.com/watch?v=abcDEF12345', 'javascript:alert(1)', 'https://youtu.be/curto', 'https://vimeo.com/canal', 'https://outro.com/?u=https://youtu.be/abcDEF12345'] as $link) {
            self::assertNull(Site::video($link), $link);
        }
    }

    public function testVideoShowsItsProductAndBlocksWhatIsMissing(): void
    {
        $product = Db::insert('shop_products', ['name' => 'Do vídeo', 'slug' => 'do-video', 'status' => 'active']);
        Db::insert('shop_variants', ['product_id' => $product, 'sku' => 'V1', 'price' => 10, 'options_json' => '{}']);
        $read = static fn(array $item): array => HomePage::read(['sections' => ['v' => ['type' => 'video', 'show' => '1', 'items' => [$item, []]]]]);
        $good = ['video' => 'https://youtu.be/abcDEF12345', 'product' => '/produto/do-video', 'image' => Store::profile('gallery.0.image')];
        $page = $read($good);
        self::assertSame([], HomePage::problems($page));
        self::assertSame('Do vídeo', HomePage::ready($page)[0]['items'][0]['product']->name);
        foreach (['endereço' => ['video' => 'x'], 'capa' => ['image' => ''], 'não está à venda' => ['product' => '/produto/sumiu']] as $word => $change) {
            self::assertStringContainsString($word, implode(' ', HomePage::problems($read($change + $good))));
        }
    }

    public function testTestimonialsAreOnlyWhatTheStoreWroteOrCustomersReviewed(): void
    {
        $read = static fn(array ...$items): array => HomePage::read(['sections' => ['t' => ['type' => 'testimonials', 'show' => '1', 'items' => $items]]]);
        self::assertSame([], HomePage::ready($read())[0]['items'], 'Sem avaliações, a seção fica vazia: nada é inventado.');

        $product = Db::insert('shop_products', ['name' => 'Boné', 'slug' => 'bone-t', 'status' => 'active']);
        foreach ([['approved', 5, 'Ótimo'], ['pending', 5, 'Espera'], ['approved', 2, 'Ruim'], ['approved', 5, null]] as $n => [$status, $rating, $body]) {
            $order = Db::insert('shop_orders', ['public_token' => str_repeat((string)$n, 40), 'customer_name' => 'Ana', 'subtotal' => 10, 'total' => 10]);
            Db::insert('shop_reviews', ['product_id' => $product, 'order_id' => $order, 'author' => 'Ana', 'rating' => $rating, 'body' => $body, 'status' => $status]);
        }
        self::assertSame(['Ótimo'], array_column(HomePage::ready($read())[0]['items'], 'text'));

        $page = $read(['text' => 'Escrito', 'name' => 'Bia'], ['text' => 'Sem nome']);
        self::assertStringContainsString('nome de quem falou', implode(' ', HomePage::problems($page)));
        self::assertSame(['Escrito'], array_column(HomePage::ready($page)[0]['items'], 'text'));
    }

    public function testCarouselAndNews(): void
    {
        $page = HomePage::read(['sections' => ['p' => ['type' => 'products', 'show' => '1', 'source' => 'latest', 'count' => '15', 'carousel' => '1'], 'n' => ['type' => 'news', 'show' => '1', 'count' => '99']]]);
        self::assertSame([15, true, 3], [$page['sections'][0]['count'], $page['sections'][0]['carousel'], $page['sections'][1]['count']]);
        Db::run('DELETE FROM posts');
        foreach (['no-ar' => ['post', '2020-01-01'], 'rascunho' => ['draft', '2020-01-01'], 'futuro' => ['post', '2090-01-01']] as $uri => [$status, $date]) {
            Db::insert('posts', ['title' => $uri, 'subtitle' => '', 'uri' => $uri, 'content' => 'x', 'status' => $status, 'post_at' => $date]);
        }
        self::assertSame(['no-ar'], array_column(HomePage::ready($page)[1]['items'], 'uri'));
    }

    public function testAShelfLeavesForLastWhatTheOneAboveShowedOnlyWhereTheLayoutAsks(): void
    {
        foreach (range(1, 6) as $n) {
            $id = Db::insert('shop_products', ['name' => "Variado {$n}", 'slug' => "variado-{$n}", 'status' => 'active', 'created_at' => date('Y-m-d H:i:s', time() + 60 * $n)]);
            $this->variant(5, '100.00', ['Tamanho' => 'M'], $id);
        }
        $shelf = ['type' => 'products', 'show' => '1', 'source' => 'latest', 'count' => '5'];
        $first = static fn(): array => array_map(static fn(array $s): array => array_slice(array_column($s['items'], 'slug'), 0, 2), HomePage::ready(HomePage::read(['sections' => ['a' => $shelf, 'b' => $shelf]])));
        try {
            Layouts::pretend('praia');
            self::assertSame([['variado-6', 'variado-5'], ['variado-2', 'variado-1']], $first());
            Layouts::pretend(null);
            self::assertSame([['variado-6', 'variado-5'], ['variado-6', 'variado-5']], $first());
        } finally {
            Layouts::pretend(null);
        }
    }

    public function testTheNewsletterPictureSurvivesTheEditorAndShowsInThePreview(): void
    {
        $photo = 'images/teste-cadastro-' . uniqid() . '.png';
        $file = dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . "/{$photo}";
        imagepng(imagecreatetruecolor(60, 30), $file);
        $address = $_SERVER['REQUEST_URI'] ?? null;
        $level = ob_get_level();
        try {
            Store::set('site.newsletter_image', json_encode($photo, JSON_UNESCAPED_SLASHES));
            Store::forget();
            // O formulário devolve o caminho que recebeu; aqui só um texto muda.
            foreach (['Primeira', 'Segunda'] as $topbar) {
                $now = HomePage::current();
                self::assertSame($photo, $now['picture']);
                $form = ['texts' => ['topbar' => $topbar] + $now['texts'], 'picture' => $now['picture'], 'sections' => ['a1' => self::text()]];
                $revision = HomePage::saveDraft(HomePage::read($form), 0, 1);
                self::assertSame($photo, HomePage::draft()->page['picture']);
                HomePage::publish($revision, 1);
                Store::forget();
                self::assertSame($photo, Store::profile('newsletter_image'));
            }
            Layouts::pretend('praia');
            $_SERVER['REQUEST_URI'] = '/painel/site/inicio/previa';
            ob_start();
            (new \Source\Controllers\Web\Store())->previewHome(HomePage::current());
            self::assertStringContainsString('praia-end__picture', (string)ob_get_clean());
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            Layouts::pretend(null);
            unset($_SERVER['REQUEST_URI']);
            if ($address !== null) {
                $_SERVER['REQUEST_URI'] = $address;
            }
            unlink($file);
        }
    }
}
