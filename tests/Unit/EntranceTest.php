<?php

declare(strict_types=1);

namespace LojaTests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Support\Entrance;

final class EntranceTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'HTTP_ACCEPT' => 'text/html,*/*'] + $_SERVER;
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        Entrance::forget();
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        Entrance::forget();
    }

    private static function base(): string
    {
        return rtrim((string)parse_url(url(), PHP_URL_PATH), '/');
    }

    public function testTheRequestedLinkComesBackOnce(): void
    {
        $_SERVER['REQUEST_URI'] = self::base() . '/painel/negocio?aba=contas&mes=2027-01';
        Entrance::remember();
        self::assertSame('/painel/negocio?aba=contas&mes=2027-01', Entrance::take());
        self::assertSame('/painel/dash', Entrance::take());
    }

    public function testBackgroundRequestsAndPostsDoNotReplaceTheLink(): void
    {
        $_SERVER['REQUEST_URI'] = self::base() . '/painel/pages';
        Entrance::remember();
        $_SERVER['REQUEST_URI'] = self::base() . '/painel/notifications/count';
        $_SERVER['HTTP_ACCEPT'] = '*/*';
        Entrance::remember();
        $_SERVER['HTTP_ACCEPT'] = 'text/html';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        Entrance::remember();
        self::assertSame('/painel/pages', Entrance::take());
    }

    #[DataProvider('refused')]
    public function testRefusesWhatIsNotAPanelPage(string $address): void
    {
        self::assertNull(Entrance::safe($address));
    }

    public static function refused(): array
    {
        return array_map(static fn(string $a): array => [$a], ['', '/', '/loja', '/painel', '/painel/', 'https://outro.site/painel/x', '//outro.site/painel/x', '/painel//outro.site', '/painel/../loja', "/painel/x\r\nLocation: y", '/painel\\x', '/painel/login', '/painel/login/codigo', '/painel/sair', '/painel/ops/404', '/painelx/y']);
    }
}
