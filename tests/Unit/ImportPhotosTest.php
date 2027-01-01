<?php

declare(strict_types=1);

namespace LojaTests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Services\Shop\Import\Photos;

/** A planilha escolhe os endereços, então a busca das fotos nunca pode alcançar a rede interna. */
final class ImportPhotosTest extends TestCase
{
    protected function tearDown(): void
    {
        Photos::fake(null);
    }

    public static function inside(): array
    {
        $cases = [];
        foreach (['http://127.0.0.1/a.png', 'http://10.0.0.5/a.png', 'http://192.168.1.1/a.png', 'http://172.16.0.1/a', 'http://169.254.169.254/latest/meta-data/', 'http://0.0.0.0/', 'http://100.64.0.1/', 'http://224.0.0.1/', 'http://2130706433/a.png', 'http://0177.0.0.1/a.png', 'http://[::1]/a.png',
            'http://localhost/a.png', 'ftp://example.com/a.png', 'file:///etc/passwd', 'gopher://example.com/', 'http://a:b@example.com/a.png', 'http://example.com:8080/a.png', 'https://example.com:80/a', "http://example.com\\@127.0.0.1/", 'sem endereço'] as $url) {
            $cases[$url] = [$url];
        }
        return $cases;
    }

    #[DataProvider('inside')]
    public function testRefusesWhatIsNotAPublicSite(string $url): void
    {
        $this->expectException(\RuntimeException::class);
        Photos::publicAddress($url);
    }

    public function testANameWithOneInternalAddressIsRefused(): void
    {
        Photos::fake(null, static fn(): array => ['93.184.215.14', '10.0.0.1']);
        $this->expectException(\RuntimeException::class);
        Photos::publicAddress('https://fotos.exemplo/a.png');
    }

    public function testRedirectIsCheckedAgain(): void
    {
        $seen = [];
        Photos::fake(static function (string $url, string $ip) use (&$seen): array {
            $seen[] = [$url, $ip];
            return [302, '', 'http://interno.exemplo/a.png'];
        }, static fn(string $host): array => [$host === 'interno.exemplo' ? '127.0.0.1' : '93.184.215.14']);
        try {
            Photos::bring('https://fotos.exemplo/a.png');
            self::fail('Deveria parar.');
        } catch (\RuntimeException) {
            self::assertSame([['https://fotos.exemplo/a.png', '93.184.215.14']], $seen);
        }
    }

    public function testOnlyPicturesAreKept(): void
    {
        Photos::fake(static fn(): array => [200, '<html>entre na sua conta</html>', ''], static fn(): array => ['93.184.215.14']);
        $this->expectExceptionMessage('não abre uma foto');
        Photos::bring('https://fotos.exemplo/a.png');
    }
}
