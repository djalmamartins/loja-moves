<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Http;
use Source\Services\Shop\Instagram;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** As respostas da Meta são simuladas: nenhum destes testes prova a API real. */
final class InstagramTest extends ShopTestCase
{
    /** @var list<array{0:string,1:string,2:array}> */
    private array $calls = [];
    private array $media = [];
    private array $accounts = [['id' => '100', 'username' => 'loja.teste']];
    /** Resposta que substitui a de sucesso, por trecho do endereço. */
    private array $broken = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['ID' => '123', 'SECRET' => 'segredo-da-moves', 'CONFIG' => '456'] as $key => $value) {
            putenv('INSTAGRAM_' . ($key === 'CONFIG' ? 'CONFIG_ID' : "APP_{$key}") . "={$value}");
        }
        $this->calls = $this->broken = [];
        $this->media = array_map(self::photo(...), range(1, 8));
        Http::fake(function (string $method, string $url, array $headers): array {
            $this->calls[] = [$method, $url, $headers];
            foreach ($this->broken as $part => $answer) {
                if (str_contains($url, $part)) {
                    return [$answer[0], json_encode($answer[1])];
                }
            }
            return match (true) {
                str_contains($url, '/oauth/access_token') => [200, json_encode(['access_token' => 'acesso-secreto', 'token_type' => 'bearer'])],
                str_contains($url, 'assigned_instagram_accounts') => [200, json_encode(['data' => $this->accounts])],
                str_contains($url, 'client_business_id') => [200, json_encode(['client_business_id' => '900'])],
                str_contains($url, 'system_user_access_tokens') => [200, json_encode(['access_token' => 'acesso-novo'])],
                str_contains($url, 'cdninstagram.com') => [200, self::picture()],
                str_contains($url, 'graph.facebook.com') => [200, json_encode(['username' => 'loja.teste', 'media' => ['data' => $this->media]])],
                default => self::fail("Chamada externa inesperada: {$method} {$url}"),
            };
        });
    }

    protected function tearDown(): void
    {
        Instagram::disconnect();
        foreach (['APP_ID', 'APP_SECRET', 'CONFIG_ID'] as $key) {
            putenv("INSTAGRAM_{$key}");
        }
        parent::tearDown();
    }

    private static function photo(int $id): array
    {
        return ['id' => (string)$id, 'caption' => "Foto {$id}", 'media_type' => 'IMAGE', 'media_url' => "https://scontent-gru1-1.cdninstagram.com/{$id}.jpg?assinatura=x", 'permalink' => "https://www.instagram.com/p/{$id}/"];
    }

    private static function picture(): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(1000, 1250));
        return (string)ob_get_clean();
    }

    private static function files(): array
    {
        return array_map('basename', glob(dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/images/instagram/*') ?: []);
    }

    /** @param array<string,mixed> $fields */
    private static function section(array $fields = []): array
    {
        return HomePage::ready(HomePage::read(['sections' => ['g' => $fields + ['type' => 'gallery', 'show' => '1']]]))[0];
    }

    public function testReadsTheHandleInEveryUsualForm(): void
    {
        foreach (['@loja.teste', 'loja.teste', ' https://www.instagram.com/loja.teste/?igsh=abc ', 'instagram.com/loja.teste'] as $value) {
            self::assertSame('loja.teste', Instagram::handle($value));
        }
        foreach (['', '@', 'minha loja', 'javascript:alert(1)', 'https://outro.com/loja', str_repeat('a', 31)] as $value) {
            self::assertNull(Instagram::handle($value), $value);
        }
    }

    public function testWorksWithOnlyTheHandleAndChosenPhotos(): void
    {
        $photo = Store::profile('gallery.0.image');
        $section = self::section(['profile' => '@loja.teste', 'items' => [['image' => $photo], ['image' => $photo, 'link' => '/ofertas']]]);
        self::assertSame(['@loja.teste', 'https://www.instagram.com/loja.teste/'], [$section['title'], $section['profile_url']]);
        self::assertSame(['https://www.instagram.com/loja.teste/', '/ofertas'], array_column($section['items'], 'link'));
        self::assertSame([], $this->calls);
        $wrong = HomePage::read(['sections' => ['g' => ['type' => 'gallery', 'show' => '1', 'profile' => 'minha loja']]]);
        self::assertStringContainsString('arroba', implode(' ', HomePage::problems($wrong)));
    }

    public function testAPageSavedBeforeThisStillOpens(): void
    {
        $page = ['sections' => [['id' => 'g', 'type' => 'gallery', 'show' => true, 'title' => '#tag', 'text' => '', 'items' => []]]];
        self::assertSame('#tag', HomePage::ready($page)[0]['title']);
        $page['sections'][0]['title'] = '';
        self::assertSame('', HomePage::ready($page)[0]['title']);
    }

    public function testConnectingBringsTheLatestPosts(): void
    {
        Instagram::connect('codigo');
        $section = self::section(['items' => [['image' => Store::profile('gallery.0.image')]]]);
        self::assertCount(6, $section['items']);
        self::assertSame(['https://www.instagram.com/p/1/', 'Publicação no Instagram: Foto 1'], [$section['items'][0]['link'], $section['items'][0]['label']]);
        self::assertSame('@loja.teste', $section['title']);
        self::assertCount(6, self::files());
        self::assertSame(800, getimagesize(dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/' . $section['items'][0]['image'])[0]);
        self::assertCount(1, self::section(['source' => 'own', 'items' => [['image' => Store::profile('gallery.0.image')]]])['items']);
    }

    public function testTheAccessIsSealedAndNeverLeaves(): void
    {
        Instagram::connect('codigo');
        self::assertStringNotContainsString('acesso-secreto', (string)Db::value("SELECT payload FROM shop_credentials WHERE provider='instagram'"));
        self::assertStringNotContainsString('acesso-secreto', json_encode([Instagram::status(), Instagram::feed(), Db::all('SELECT * FROM shop_settings')]));
        foreach ($this->calls as [, $url, $headers]) {
            self::assertStringNotContainsString('acesso-secreto', $url);
            // As imagens vêm de outro servidor, que não recebe o acesso.
            self::assertSame(str_contains($url, 'cdninstagram.com') || str_contains($url, '/oauth/'), !isset($headers['Authorization']));
        }
    }

    public function testRefreshesOnlyWhenItIsTime(): void
    {
        Instagram::connect('codigo');
        $this->calls = [];
        Instagram::refresh();
        self::assertSame([], $this->calls);
        $this->media = array_map(self::photo(...), [9, 1, 2]);
        $this->rewind(['next_at' => 0]);
        Instagram::refresh();
        self::assertCount(2, $this->calls);
        self::assertSame(['1.jpg', '2.jpg', '9.jpg'], self::files());
    }

    public function testATemporaryFailureKeepsThePhotosForAWeek(): void
    {
        Instagram::connect('codigo');
        $this->broken = ['graph.facebook.com' => [503, []]];
        self::assertFalse(Instagram::sync());
        self::assertNotNull(Instagram::feed());
        self::assertNotSame('', Instagram::status()['error']);
        $this->rewind(['synced_at' => time() - 8 * 86400]);
        self::assertNull(Instagram::feed());
        self::assertCount(1, self::section(['profile' => '@loja.teste', 'items' => [['image' => Store::profile('gallery.0.image')]]])['items']);
    }

    public function testLosingTheAccessGoesBackToTheChosenPhotos(): void
    {
        Instagram::connect('codigo');
        $this->broken = ['graph.facebook.com' => [400, ['error' => ['code' => 190, 'message' => 'expirou']]]];
        self::assertFalse(Instagram::sync());
        self::assertFalse(Instagram::connected());
        self::assertStringContainsString('Conecte de novo', Instagram::status()['error']);
        self::assertSame([null, []], [Instagram::feed(), self::files()]);
        $this->calls = [];
        $this->rewind(['next_at' => 0]);
        Instagram::refresh();
        self::assertSame([], $this->calls);
    }

    public function testDisconnectingErasesEverything(): void
    {
        Instagram::connect('codigo');
        Instagram::disconnect();
        self::assertSame([[], null, []], [Secrets::get('instagram'), Instagram::feed(), self::files()]);
    }

    public function testDisconnectingDuringASearchDoesNotBringThePhotosBack(): void
    {
        Instagram::connect('codigo');
        $this->media = [self::photo(20)];
        $inner = null;
        Http::fake(function (string $method, string $url) use (&$inner): array {
            if (str_contains($url, 'cdninstagram.com')) {
                Instagram::disconnect();
                return [200, self::picture()];
            }
            return [200, json_encode(['username' => 'loja.teste', 'media' => ['data' => $this->media]])];
        });
        self::assertFalse(Instagram::sync());
        self::assertSame([null, []], [Instagram::feed(), self::files()]);
    }

    public function testRenewsAnAccessThatIsAboutToEnd(): void
    {
        Instagram::adopt('acesso-secreto', 10 * 86400);
        self::assertSame('acesso-novo', Secrets::get('instagram')['token']);
        self::assertGreaterThan(time() + 50 * 86400, Secrets::get('instagram')['expires_at']);
        self::assertNotNull(Instagram::feed());
    }

    public function testChoosesBetweenAccounts(): void
    {
        $this->accounts[] = ['id' => '200', 'username' => 'outra'];
        Instagram::connect('codigo');
        Instagram::choose('200');
        self::assertSame('200', Instagram::status()['account']);
        self::assertStringContainsString('/200?', $this->calls[array_key_last(array_filter($this->calls, static fn(array $call): bool => str_contains($call[1], 'graph.')))][1]);
        $this->expectException(ShopException::class);
        Instagram::choose('300');
    }

    public function testIgnoresStrangeAnswers(): void
    {
        $this->media = [
            ['media_url' => 'https://169.254.169.254/x.jpg'] + self::photo(1), ['media_url' => 'https://cdninstagram.com.malicioso.com/x.jpg'] + self::photo(2),
            ['permalink' => 'https://outro.com/p/3/'] + self::photo(3), ['id' => '../../x'] + self::photo(4),
            ['media_type' => 'VIDEO'] + self::photo(5), ['media_type' => 'VIDEO', 'thumbnail_url' => 'https://scontent.cdninstagram.com/capa.jpg'] + self::photo(6),
        ];
        Instagram::connect('codigo');
        self::assertSame(['6.jpg'], self::files());
    }

    public function testExplainsAPersonalAccount(): void
    {
        $this->accounts = [];
        $this->expectExceptionMessage('conta profissional');
        Instagram::connect('codigo');
    }

    public function testTheLoginAddressHasNoSecret(): void
    {
        $url = Instagram::authorizationUrl($state = Instagram::newState());
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame(['123', '456', 'code', $state], [$query['client_id'], $query['config_id'], $query['response_type'], $query['state']]);
        self::assertStringEndsWith('/painel/loja/instagram/retorno', $query['redirect_uri']);
        self::assertStringNotContainsString('segredo-da-moves', $url);
        putenv('INSTAGRAM_APP_SECRET=');
        self::assertFalse(Instagram::configured());
    }

    private function rewind(array $values): void
    {
        Store::set('instagram.feed', json_encode($values + json_decode((string)Store::stored('instagram.feed'), true)));
    }
}
