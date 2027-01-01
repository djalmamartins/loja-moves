<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use PHPUnit\Framework\TestCase;
use Source\Support\Photos;
use Source\Support\Thumb;

/** Fotos da loja: cada tela recebe o tamanho que mostra, em WebP, e o endereço de um tamanho novo só vale assinado. */
final class PhotosTest extends TestCase
{
    private string $path = '';
    private string $file = '';

    protected function setUp(): void
    {
        $this->path = 'images/teste-' . bin2hex(random_bytes(5)) . '.jpg';
        $this->file = dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . "/{$this->path}";
        is_dir(dirname($this->file)) || mkdir(dirname($this->file), 0755, true);
        $picture = imagecreatetruecolor(1000, 1500);
        imagefill($picture, 0, 0, (int)imagecolorallocate($picture, 90, 120, 60));
        imagejpeg($picture, $this->file);
    }

    protected function tearDown(): void
    {
        (new Thumb())->flush($this->path);
        unlink($this->file);
    }

    private function page(string $before = '', string $after = ' alt="" loading="lazy"', int $width = 900, ?int $height = 1350): string
    {
        return Photos::dressed(fn(): string => "<img{$before} src=\"" . image($this->path, $width, $height) . "\"{$after}>");
    }

    public function testEachPhotoGetsSizesPlaceAndLoadingMark(): void
    {
        $html = $this->page();
        foreach (['160w', '320w', '480w', '640w', '900w'] as $size) {
            self::assertStringContainsString(" {$size}", $html);
        }
        self::assertStringContainsString('width="900" height="1350"', $html);
        self::assertStringContainsString('sizes="auto, ', $html);
        self::assertStringContainsString(' data-photo>', $html);
        self::assertStringNotContainsString('.jpg', $html);
    }

    public function testFirstBannerLoadsAtOnceAndPlainTagsStayAsTheyAre(): void
    {
        $first = $this->page('', ' alt="" width="900" height="1350" fetchpriority="high"');
        self::assertStringNotContainsString('loading="lazy"', $first);
        self::assertStringNotContainsString('auto, ', $first);
        self::assertSame(1, substr_count($first, 'width='));
        self::assertStringNotContainsString('srcset', $this->page(' data-plain'));
    }

    public function testSmallOriginalIsNeverEnlarged(): void
    {
        $html = $this->page('', ' alt=""', 1920, 2880);
        self::assertStringContainsString(' 1000w', $html);
        self::assertStringNotContainsString('1920x', $html);
        self::assertStringNotContainsString(' 1440w', $html);
    }

    public function testAddressOutsideAPageIsStillTheOldThumbnail(): void
    {
        self::assertStringEndsWith('-200x300.jpg', (string)image($this->path, 200, 300));
    }

    public function testSignedAddressDrawsThePhotoOnceAndChangedOnesAreRefused(): void
    {
        preg_match('~src="([^"]+)"~', $this->page(), $found);
        $address = (string)parse_url($found[1], PHP_URL_PATH);
        foreach ([str_replace('900x1350', '901x1350', $address), preg_replace('~/[a-f0-9]{24}/~', '/' . str_repeat('0', 24) . '/', $address)] as $changed) {
            self::assertSame('', $this->ask($changed));
            self::assertSame(404, http_response_code());
        }
        http_response_code(200);
        $size = getimagesizefromstring($this->ask($address));
        self::assertSame([900, 1350, 'image/webp'], [$size[0], $size[1], $size['mime']]);
        // Já desenhada, a foto sai direto do servidor web, sem passar pela loja.
        self::assertMatchesRegularExpression('~src="[^"]+/cache/[a-f0-9]{64}-\w+-900x1350\.webp"~', $this->page());
        self::assertFalse(Photos::serve('/produto/camiseta'));
        (new Thumb())->flush($this->path);
        self::assertStringContainsString('/foto/900x1350/', $this->page());
    }

    private function ask(string $address): string
    {
        // serve() limpa o que estava para sair e escreve direto; num processo à parte, a resposta chega inteira.
        $code = 'require $argv[1]; exit(Source\Support\Photos::serve($argv[2]) && http_response_code() !== 404 ? 0 : 4);';
        $process = proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 2) . '/vendor/autoload.php', $address], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        $body = (string)stream_get_contents($pipes[1]);
        http_response_code(proc_close($process) === 0 ? 200 : 404);
        return $body;
    }
}
