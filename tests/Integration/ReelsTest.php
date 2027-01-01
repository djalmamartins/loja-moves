<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Orders;
use Source\Services\Shop\ReelNumbers;
use Source\Services\Shop\Reels;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

final class ReelsTest extends ShopTestCase
{
    private const USER = 7;

    protected function tearDown(): void
    {
        foreach (Db::all('SELECT video FROM shop_reels') as $reel) {
            @unlink(self::disk($reel->video));
        }
        array_map('unlink', glob(self::disk('temp/reels/' . self::USER . '-*')) ?: []);
        parent::tearDown();
    }

    public function testAnInterruptedUploadContinuesWhereItStopped(): void
    {
        $video = self::video();
        $size = strlen($video);
        $begin = static fn(int $user = self::USER): array => Reels::start($user, 'praia.mp4', $size, 123);
        $token = $begin()['token'];
        $half = intdiv($size, 2);
        self::assertSame($half, Reels::piece(self::USER, $token, 0, substr($video, 0, $half))['received']);

        self::assertSame($half, $begin()['received'], 'Escolher o mesmo arquivo retoma o envio.');
        self::assertSame($half, Reels::piece(self::USER, $token, 0, 'repetido')['received'], 'Um pedaço repetido não entra duas vezes.');
        self::assertSame($half, Reels::piece(self::USER, $token, $half, '')['received'], 'Um pedaço que chegou vazio não conta.');
        self::assertSame($half, Reels::piece(self::USER, $token, $half, str_repeat('x', $size))['received'], 'Não passa do tamanho combinado.');
        self::refuses('não terminou', static fn() => Reels::save(null, ['upload' => $token], 'images/a.jpg', self::USER));
        self::refuses('expirou', static fn() => Reels::piece(self::USER + 1, $token, $half, 'x'));

        self::assertSame(['received' => $size, 'ready' => true, 'seconds' => 20], Reels::piece(self::USER, $token, $half, substr($video, $half)));
        $reel = Reels::find(Reels::save(null, ['upload' => $token, 'title' => 'Praia'], 'images/a.jpg', self::USER));
        self::assertSame($video, file_get_contents(self::disk($reel->video)));
        self::assertSame([20, 'draft'], [(int)$reel->seconds, $reel->status]);
        self::refuses('não terminou', static fn() => Reels::save(null, ['upload' => $token], 'images/a.jpg', self::USER));
    }

    public function testOnlyVideosEveryBrowserPlaysGetIn(): void
    {
        self::refuses('não serve', static fn() => Reels::start(self::USER, 'foto.jpg', 10, 1));
        self::refuses('101 MB', static fn() => Reels::start(self::USER, 'a.mp4', 101 * 1048576, 1));
        foreach (['../../x-10', str_repeat('a', 40), str_repeat('a', 40) . '-0'] as $token) {
            self::refuses('expirou', static fn() => Reels::piece(self::USER, $token, 0, 'x'));
        }
        $cases = [
            'incompleto' => substr(self::video(), 0, -5), 'não é um vídeo' => "<?php echo 'oi';", 'HEVC' => self::video(['codec' => 'hvc1']),
            'H.264' => self::video(['codec' => 'vp09']), 'todos os navegadores' => self::video(['profile' => 110]), 'deitado' => self::video(['width' => 1920, 'height' => 1080]), '3 minutos' => self::video(['seconds' => 200]),
        ];
        foreach ($cases as $word => $bytes) {
            $token = Reels::start(self::USER, "{$word}.mp4", strlen($bytes), 1)['token'];
            self::refuses($word, static fn() => Reels::piece(self::USER, $token, 0, $bytes));
            self::assertFileDoesNotExist(self::disk('temp/reels/' . self::USER . "-{$token}.part"));
        }
        // O celular grava deitado e pede para girar: na tela ele está em pé.
        self::assertGreaterThan(0, $this->reel(['status' => 'draft'], self::video(['width' => 1920, 'height' => 1080, 'turned' => true])));
    }

    public function testTheSectionShowsPublishedReelsInOrderAndHidesWhenEmpty(): void
    {
        $page = HomePage::read(['sections' => ['r' => ['type' => 'video', 'show' => '1', 'source' => 'reels']]]);
        self::assertSame([], HomePage::problems($page));
        self::assertSame([], HomePage::ready($page)[0]['items']);

        $product = (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:i', ['i' => $this->variant()]);
        $slug = Db::value('SELECT slug FROM shop_products WHERE id=:i', ['i' => $product]);
        Db::insert('shop_product_images', ['product_id' => $product, 'path' => 'images/produto.jpg']);
        self::refuses('capa', fn() => $this->reel(['status' => 'post'], null, null));
        self::refuses('à venda', fn() => $this->reel(['product' => '/produto/sumiu']));
        $first = $this->reel(['title' => 'Primeiro']);
        $second = $this->reel(['product' => "/produto/{$slug}"], null, null);
        $this->reel(['title' => 'Rascunho', 'status' => 'draft']);

        $names = static fn(): array => array_column(HomePage::ready($page)[0]['items'], 'title');
        $name = Reels::find($second)->product_name;
        self::assertSame(['Primeiro', $name], $names(), 'Sem título, vale o nome do produto; sem capa, a foto dele.');
        Reels::move($second, true);
        self::assertSame([$name, 'Primeiro'], $names());
        Reels::publish(Reels::find($first), false);
        self::assertSame([$name], $names());
        // Produto fora de venda: sem foto para mostrar, o vídeo espera uma capa.
        Db::update('shop_products', $product, ['status' => 'archived']);
        self::assertSame([], $names());
    }

    public function testTheProductPageShowsItsOwnReelsOnlyWhenTurnedOn(): void
    {
        [$mine, $other] = array_map(fn(): object => Db::one('SELECT p.id, p.slug FROM shop_products p JOIN shop_variants v ON v.product_id=p.id WHERE v.id=:i', ['i' => $this->variant()]), [1, 2]);
        $this->reel(['title' => 'Meu', 'product' => "/produto/{$mine->slug}"]);
        $this->reel(['title' => 'Rascunho', 'status' => 'draft', 'product' => "/produto/{$mine->slug}"]);
        $this->reel(['title' => 'Outro', 'product' => "/produto/{$other->slug}"]);
        self::assertSame([], Reels::ofProduct((int)$mine->id));
        Store::set('reels.product', '1');
        self::assertSame(['Meu'], array_column(Reels::ofProduct((int)$mine->id), 'title'));
        self::assertNull(Reels::ofProduct((int)$mine->id)[0]['product'], 'O cliente já está na página do produto.');
    }

    public function testAVideoCarriesSeveralProducts(): void
    {
        [$one, $two, $three] = array_map(function (int $n): object {
            $id = (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:i', ['i' => $this->variant()]);
            return Db::one('SELECT id, name, slug FROM shop_products WHERE id=:i', ['i' => $id]);
        }, [1, 2, 3]);
        $link = static fn(object $p): string => "/produto/{$p->slug}";
        $id = $this->reel(['product' => $link($one), 'more' => ['', $link($two), $link($one), $link($three)]]);
        $slugs = static fn(): array => array_column(Reels::shown(10)[0]['products'], 'slug');
        self::assertSame([$one->slug, $two->slug, $three->slug], $slugs(), 'Vazio e repetido não contam.');
        self::assertSame([$two->slug, $three->slug], array_column(Reels::others($id), 'slug'));

        Store::set('reels.product', '1');
        self::assertCount(1, Reels::ofProduct((int)$three->id), 'Vale para todos os produtos do vídeo.');
        Db::update('shop_products', (int)$one->id, ['status' => 'archived']);
        self::assertSame($two->slug, Reels::shown(10)[0]['product']->slug, 'Sem o principal, o próximo assume.');

        Reels::save(Reels::find($id), ['status' => 'post', 'product' => '', 'more' => [$link($three)]], null, self::USER);
        self::assertSame([$three->slug], $slugs(), 'O primeiro preenchido é o principal.');
        self::assertSame([], Reels::others($id));
    }

    public function testThemesGroupPublishedVideosOnlyWhenOn(): void
    {
        $this->reel(['title' => 'A', 'theme' => 'Praia']);
        $this->reel(['title' => 'B']);
        $this->reel(['title' => 'C', 'theme' => 'Como usar']);
        $this->reel(['title' => 'D', 'theme' => 'praia']);
        $this->reel(['title' => 'E', 'theme' => 'Oculto', 'status' => 'draft']);
        self::assertSame([], Reels::themes());
        Store::set('reels.themes', '1');
        self::assertSame(['Praia' => ['A', 'D'], 'Como usar' => ['C']], array_map(static fn(array $items): array => array_column($items, 'title'), array_column(Reels::themes(), 'items', 'name')));
    }

    public function testThePageExistsOnlyWhenOnAndWithVideos(): void
    {
        Store::set('reels.page', '1');
        self::assertFalse(Reels::hasPage());
        $this->reel(['title' => 'A']);
        self::assertTrue(Reels::hasPage());
        self::assertSame('Vídeos', Site::destinations()['/reels']);
        Store::set('reels.page', '0');
        self::assertArrayNotHasKey('/reels', Site::destinations());
    }

    public function testTheShopKnowsWhichVideosHaveSound(): void
    {
        $address = static fn(int $id): string => Reels::address(Reels::find($id)->video);
        self::assertFalse(Reels::sound($address($this->reel())));
        $loud = $this->reel([], self::video(['sound' => true]));
        self::assertTrue(Reels::sound($address($loud)));
        self::assertTrue(Reels::sound('/' . CONF_UPLOAD_DIR . '/' . Reels::find($loud)->video), 'Vale também para o endereço curto.');
        foreach (['https://exemplo.com/a.mp4', '/' . CONF_UPLOAD_DIR . '/../.env', '/outra/a.mp4'] as $other) {
            self::assertNull(Reels::sound($other));
        }
    }

    public function testTheCarouselOnlyMovesAloneWhenOn(): void
    {
        self::assertSame(0, Reels::pace());
        Store::set('reels.auto', '1');
        self::assertSame(8, Reels::pace());
        Store::set('reels.auto_seconds', '900');
        self::assertSame(60, Reels::pace());
    }

    public function testNumbersCountViewsClicksAndPaidOrders(): void
    {
        $variant = $this->variant(5, '100.00');
        $product = Db::one('SELECT p.id, p.slug FROM shop_products p JOIN shop_variants v ON v.product_id=p.id WHERE v.id=:i', ['i' => $variant]);
        $id = $this->reel(['product' => "/produto/{$product->slug}"]);
        $draft = $this->reel(['status' => 'draft']);
        ReelNumbers::view($id);
        ReelNumbers::view($id);
        ReelNumbers::view($draft);
        ReelNumbers::view(999999);
        self::assertSame([], ReelNumbers::click($id, 999999, []), 'Produto que não está no vídeo não conta.');
        $path = ReelNumbers::click($id, (int)$product->id, []);
        self::assertSame([(int)$product->id => $id], $path);

        $order = $this->order($variant, 2);
        ReelNumbers::sold((int)$order->id, $path);
        ReelNumbers::sold((int)$order->id, $path);
        self::assertEquals([$id => (object)['views' => 2, 'clicks' => 1, 'orders' => 0, 'total' => 0]], ReelNumbers::read(), 'Pedido sem pagamento não é venda.');
        Orders::transition((int)$order->id, 'paid');
        self::assertEquals((object)['views' => 2, 'clicks' => 1, 'orders' => 1, 'total' => 20000], ReelNumbers::read()[$id]);
        Reels::remove(Reels::find($id));
        self::assertSame([], ReelNumbers::read());
    }

    public function testBuyingInsideTheVideoNeedsTheSwitchAndACart(): void
    {
        self::assertFalse(Reels::sells());
        Store::set('reels.buy', '1');
        self::assertTrue(Reels::sells());
        Store::set('wholesale.mode', 'only');
        self::assertFalse(Reels::sells(), 'Preço só para revendedor não aparece no vídeo.');
    }

    public function testReplacingAndDeletingLeaveNoFileBehind(): void
    {
        $id = $this->reel(['title' => 'Um']);
        $old = Reels::find($id)->video;
        $token = $this->sent(self::video(['seconds' => 30]));
        Reels::save(Reels::find($id), ['title' => 'Dois', 'upload' => $token], null, self::USER);
        $reel = Reels::find($id);
        self::assertFileDoesNotExist(self::disk($old));
        self::assertSame([30, 'images/a.jpg'], [(int)$reel->seconds, $reel->cover], 'Trocar o vídeo mantém a capa.');
        Reels::save($reel, ['title' => 'Três'], null, self::USER);
        self::assertSame($reel->video, Reels::find($id)->video);
        Reels::remove($reel);
        self::assertFileDoesNotExist(self::disk($reel->video));
    }

    public function testPuttingReelsAtHomeRespectsADraft(): void
    {
        $this->reel(['title' => 'Um']);
        self::assertFalse(Reels::atHome());
        self::assertTrue(Reels::putAtHome(1));
        self::assertTrue(Reels::atHome());
        $types = array_column(HomePage::current()['sections'], 'type');
        self::assertSame('video', $types[array_search('products', $types, true) + 1]);

        // Uma seção em pé com endereços passa a usar a tela Reels, sem perder os endereços.
        $link = ['video' => 'https://youtu.be/abcDEF12345', 'image' => Store::profile('gallery.0.image')];
        $page = HomePage::read(['sections' => ['v' => ['type' => 'video', 'shape' => 'tall', 'items' => [$link]]]]);
        self::assertSame('links', $page['sections'][0]['source']);
        HomePage::saveDraft($page, 0, 1);
        self::assertFalse(Reels::putAtHome(1), 'Com um rascunho aberto, quem publica é a pessoa.');
        $section = HomePage::draft()->page['sections'][0];
        self::assertSame(['reels', true, 1], [$section['source'], $section['show'], count($section['items'])]);
    }

    private function reel(array $data = [], ?string $bytes = null, ?string $cover = 'images/a.jpg'): int
    {
        return Reels::save(null, $data + ['status' => 'post', 'upload' => $this->sent($bytes ?? self::video())], $cover, self::USER);
    }

    private function sent(string $bytes): string
    {
        static $n = 0;
        $token = Reels::start(self::USER, 'v.mp4', strlen($bytes), ++$n)['token'];
        self::assertTrue(Reels::piece(self::USER, $token, 0, $bytes)['ready']);
        return $token;
    }

    private static function refuses(string $word, callable $work): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            self::assertStringContainsString($word, $exception->getMessage());
            return;
        }
        self::fail("Devia recusar: {$word}");
    }

    private static function disk(string $path): string
    {
        return dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . "/{$path}";
    }

    /** Um MP4 com o índice certo e sem imagem: basta para a conferência do servidor. */
    private static function video(array $change = []): string
    {
        $v = $change + ['codec' => 'avc1', 'profile' => 100, 'width' => 1080, 'height' => 1920, 'seconds' => 20, 'turned' => false, 'sound' => false];
        $box = static fn(string $name, string ...$parts): string => pack('N', 8 + strlen(implode('', $parts))) . $name . implode('', $parts);
        $one = pack('N', 0x10000);
        $matrix = $v['turned'] ? pack('N9', 0, 0x10000, 0, 0xFFFF0000, 0, 0, 0, 0, 0x40000000) : $one . str_repeat("\0", 12) . $one . str_repeat("\0", 12) . pack('N', 0x40000000);
        $entry = $box($v['codec'], str_repeat("\0", 78), $box('avcC', "\1" . chr($v['profile']) . "\0\x28"));
        $track = $box('trak', $box('tkhd', str_repeat("\0", 40), $matrix, pack('N2', $v['width'] << 16, $v['height'] << 16)),
            $box('mdia', $box('hdlr', str_repeat("\0", 8), 'vide', str_repeat("\0", 13)), $box('minf', $box('stbl', $box('stsd', pack('N2', 0, 1), $entry)))));
        return $box('ftyp', 'isom', pack('N', 512)) . $box('mdat', str_repeat('v', 400)) . $box('moov', $box('mvhd', str_repeat("\0", 12), pack('N2', 1000, $v['seconds'] * 1000), str_repeat("\0", 80)), $track, $v['sound'] ? $box('trak', $box('mdia', $box('hdlr', str_repeat("\0", 8), 'soun', str_repeat("\0", 13)))) : '');
    }
}
