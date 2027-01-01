<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Platform\Disk;
use Source\Services\Shop\Import\Photos;
use Source\Services\Shop\PlanLimits;
use Source\Services\Shop\Reels;
use Source\Services\Shop\ShopException;
use Source\Support\Upload;

/** Encher o espaço do plano impede só arquivos novos: nada é apagado, e liberar espaço volta a deixar enviar. */
final class SpaceTest extends ShopTestCase
{
    /** @var list<string> */
    private array $made = [];

    protected function tearDown(): void
    {
        PlanLimits::use(null, null);
        Photos::fake(null);
        foreach ($this->made as $path) {
            (new Upload())->remove(self::file($path));
        }
        array_map('unlink', glob(self::file('temp/reels/7-*')) ?: []);
        parent::tearDown();
    }

    public function testWithoutALimitEverythingFits(): void
    {
        PlanLimits::use(null, null);
        self::assertNull(PlanLimits::full(PHP_INT_MAX >> 1));
        self::assertNull(PlanLimits::warning());
    }

    public function testAFullStoreRefusesNewFilesAndKeepsTheOldOnes(): void
    {
        $old = (string)$this->send(new Upload());
        $size = (int)filesize(self::file($old));
        $used = PlanLimits::disk()['used'];

        // Falta um byte: o arquivo que chegou não fica para trás.
        PlanLimits::use(null, null, $used + $size - 1);
        $upload = new Upload();
        self::assertNull($this->send($upload));
        self::assertStringContainsString('só tem', (string)$upload->full);
        self::assertSame($used, PlanLimits::disk()['used']);

        PlanLimits::use(null, null, $used + $size);
        self::assertNotNull($this->send(new Upload()));
        $upload = new Upload();
        self::assertNull($this->send($upload));
        self::assertStringContainsString('acabou', (string)$upload->full);
        self::assertFileExists(self::file($old));

        (new Upload())->remove(self::file($old));
        self::assertNotNull($this->send(new Upload()), 'Apagar libera na hora.');
    }

    public function testVideosAndImportedPhotosFollowTheSameLimit(): void
    {
        $used = PlanLimits::disk()['used'];
        PlanLimits::use(null, null, $used + 50 * Disk::MB);
        self::assertSame(0, Reels::start(7, 'a.mp4', 40 * Disk::MB, 1)['received']);
        try {
            Reels::start(7, 'b.mp4', 60 * Disk::MB, 1);
            self::fail('Devia recusar antes do envio.');
        } catch (ShopException $exception) {
            self::assertStringContainsString('60 MB', $exception->getMessage());
        }
        PlanLimits::use(null, null, 0);
        Photos::fake(static fn(): array => self::fail('Loja cheia não baixa foto.'));
        $this->expectExceptionMessage('acabou');
        Photos::bring('https://example.com/a.jpg');
    }

    public function testSizesAndPrices(): void
    {
        self::assertSame(['0 MB', 'menos de 1 MB', '350 MB', '1 GB', '1,5 GB', '30 GB'], array_map([Disk::class, 'size'], [0, 9, 350 * Disk::MB, 1024 * Disk::MB, 1536 * Disk::MB, 30720 * Disk::MB]));
        $settings = (object)['pack_space' => 5120, 'pack_price' => '12.00'];
        $options = Disk::extras($settings, (object)['extra_space' => 10240, 'extra_price' => '19.90']);
        self::assertSame(['0.00', '9.95', '19.90', '31.90'], array_slice(array_values($options), 0, 4));
        self::assertSame([0, 5120, 10240, 15360], array_slice(array_keys($options), 0, 4));
        self::assertNull(Disk::limit(null, 10240, 0));
    }

    private function send(Upload $upload): ?string
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'foto');
        imagepng(imagecreatetruecolor(300, 300), $file);
        $path = $upload->image(['name' => 'a.png', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK], 'espaco');
        is_file($file) && unlink($file);
        if ($path !== null) {
            $this->made[] = $path;
        }
        return $path;
    }

    private static function file(string $path): string
    {
        return dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . "/{$path}";
    }
}
