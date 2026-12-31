<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Looks;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
use Source\Support\SupportContacts;

/** Troca, prévia e instalação de layouts. */
final class LayoutsTest extends ShopTestCase
{
    private const SLUG = 'layout-de-teste';
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/' . uniqid('layouts-', true);
        mkdir($this->folder . '/origem/' . self::SLUG . '/assets', 0775, true);
        mkdir($this->folder . '/destino');
        $this->write('layout.php', "<?php return ['contract' => 1, 'name' => 'Teste', 'price' => 590, 'theme' => ['primary' => '#112233', 'radius' => '9px'], 'fonts' => ['nova.woff2']];");
        $this->write('assets/layout.css', '.card{}');
    }

    protected function tearDown(): void
    {
        Layouts::pretend(null);
        Layouts::forget();
        exec('rm -rf ' . escapeshellarg($this->folder));
        parent::tearDown();
    }

    private function write(string $path, string $content): void
    {
        file_put_contents("{$this->folder}/origem/" . self::SLUG . "/{$path}", $content);
    }

    private function install(): string
    {
        $slug = Layouts::install("{$this->folder}/origem/" . self::SLUG, "{$this->folder}/destino");
        Layouts::forget("{$this->folder}/destino");
        return $slug;
    }

    public function testStoreWithoutChoiceUsesTheStandard(): void
    {
        self::assertSame(Layouts::STANDARD, Layouts::active());
        self::assertNull(Layouts::previous());
        self::assertSame([], Layouts::stylesheets());
        self::assertSame(Store::load(Store::slug())['brand'], Store::profile('brand'));
    }

    public function testPublishKeepsContentAndEachLook(): void
    {
        $this->install();
        Site::saveMenus(['header_mode' => 'custom', 'header' => [['label' => 'Ofertas', 'link' => '/ofertas']]]);
        Store::set('site.brand', json_encode(['theme' => ['primary' => '#aa0000'], 'tagline' => 'Minha frase']));

        Layouts::publish(self::SLUG);
        self::assertSame('#112233', Store::profile('brand.theme.primary'), 'Entram as cores do layout.');
        self::assertSame(['nova.woff2'], Store::profile('brand.fonts'));
        self::assertSame('Minha frase', Store::profile('brand.tagline'), 'A frase é da loja.');
        self::assertSame([['Ofertas', '/ofertas']], Site::menus()['items']);
        self::assertSame(Layouts::STANDARD, Layouts::previous());

        Layouts::publish((string)Layouts::previous());
        self::assertSame('#aa0000', Store::profile('brand.theme.primary'), 'A volta traz as cores de antes.');
        self::assertSame(self::SLUG, Layouts::previous());
        self::assertSame('#aa0000', Looks::current('store')->data['theme']['primary']);
    }

    public function testPreviewChangesNothing(): void
    {
        $this->install();
        Store::set('site.brand', json_encode(['theme' => ['primary' => '#aa0000'], 'logo' => 'images/meu.png']));
        Layouts::pretend(self::SLUG);
        self::assertTrue(Layouts::previewing());
        self::assertSame('#112233', Store::profile('brand.theme.primary'));
        self::assertSame('images/meu.png', Store::profile('brand.logo'));
        self::assertCount(2, Layouts::directories());

        Layouts::pretend(null);
        self::assertSame(Layouts::STANDARD, Layouts::active());
        self::assertSame('#aa0000', Store::profile('brand.theme.primary'));
    }

    public function testMissingLayoutFallsBackToTheStandard(): void
    {
        Store::set('layout.active', 'sumiu');
        self::assertSame(Layouts::STANDARD, Layouts::active());
        foreach (['sumiu', Layouts::STANDARD] as $slug) {
            try {
                Layouts::publish($slug);
                self::fail("Publicou {$slug}");
            } catch (ShopException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testInstallAcceptsZipAndUpdates(): void
    {
        $zip = new \ZipArchive();
        $zip->open("{$this->folder}/layout.zip", \ZipArchive::CREATE);
        foreach (['layout.php', 'assets/layout.css'] as $file) {
            $zip->addFile("{$this->folder}/origem/" . self::SLUG . "/{$file}", self::SLUG . "/{$file}");
        }
        $zip->close();
        self::assertSame(self::SLUG, Layouts::install("{$this->folder}/layout.zip", "{$this->folder}/destino"));

        $this->write('assets/novo.css', 'a{}');
        unlink("{$this->folder}/origem/" . self::SLUG . '/assets/layout.css');
        $this->install();
        self::assertFileExists("{$this->folder}/destino/" . self::SLUG . '/assets/novo.css');
        self::assertFileDoesNotExist("{$this->folder}/destino/" . self::SLUG . '/assets/layout.css', 'Atualizar tira o que saiu do layout.');
        self::assertFalse(Layouts::all()[self::SLUG]['free']);
    }

    public function testInstallRefusesWhatIsNotALayout(): void
    {
        $refuse = function (string $why): void {
            try {
                Layouts::install("{$this->folder}/origem/" . self::SLUG, "{$this->folder}/destino");
                self::fail("Instalou: {$why}");
            } catch (ShopException) {
                self::assertDirectoryDoesNotExist("{$this->folder}/destino/" . self::SLUG);
            }
        };
        $this->write('assets/programa.sh', 'x');
        $refuse('tipo de arquivo');
        unlink("{$this->folder}/origem/" . self::SLUG . '/assets/programa.sh');
        $this->write('layout.php', "<?php return ['contract' => 99, 'name' => 'Outra versão'];");
        $refuse('outra versão');
        $this->write('layout.php', "<?php return ['contract' => 1, 'name' => 'X', 'slug' => '../fora'];");
        $refuse('nome que sai da pasta');

        $zip = new \ZipArchive();
        $zip->open("{$this->folder}/ruim.zip", \ZipArchive::CREATE);
        $zip->addFromString('../fora.php', 'x');
        $zip->close();
        $this->expectException(ShopException::class);
        Layouts::install("{$this->folder}/ruim.zip", "{$this->folder}/destino");
    }

    public function testOffersShowOnlyWhatCanBeSold(): void
    {
        $this->install();
        $offers = Layouts::offers([
            'pronto' => ['name' => 'Pronto', 'price' => 590, 'image' => 'javascript:1', 'demo' => 'https://demo.test/x'],
            'sem-preco' => ['name' => 'Ainda não'],
            self::SLUG => ['name' => 'Já instalado', 'price' => 500],
        ]);
        self::assertSame(['pronto'], array_keys($offers));
        self::assertSame(['', 'https://demo.test/x'], [$offers['pronto']['image'], $offers['pronto']['demo']]);

        $ask = static fn(array $values): string => SupportContacts::ask(static fn(string $key): string => $values[$key] ?? '', 'Quero o Pronto');
        self::assertStringEndsWith('/painel/atendimento', $ask([]));
        self::assertSame('https://wa.me/5531999990000?text=Quero%20o%20Pronto', $ask(['support_whatsapp' => '(31) 99999-0000']));
    }

    public function testFreeLayoutsAreComplete(): void
    {
        foreach (['praia', 'tecnologia', 'moda'] as $slug) {
            self::assertArrayHasKey($slug, Layouts::all());
            $folder = dirname(__DIR__, 2) . "/container/web/loja/layouts/{$slug}";
            self::assertFileExists("{$folder}/assets/capa.webp");
            foreach (Layouts::all()[$slug]['fonts'] as $font) {
                self::assertFileExists("{$folder}/assets/fonts/{$font}");
            }
            Layouts::publish($slug);
            self::assertSame($slug, Layouts::active());
        }
        self::assertSame('tecnologia', Layouts::previous());
        self::assertFalse(Layouts::upright('images/nao-existe.webp'));
    }

    public function testPhotoKeepsItsShapeOnlyWhereTheLayoutAsks(): void
    {
        $files = [];
        foreach (['tall' => [20, 30], 'square' => [30, 30]] as $name => [$width, $height]) {
            $files[$name] = "images/teste-{$name}-" . uniqid() . '.png';
            imagepng(imagecreatetruecolor($width, $height), dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . "/{$files[$name]}");
        }
        try {
            self::assertSame(400, Layouts::height($files['tall'], 400));
            Layouts::pretend('praia');
            self::assertSame([600, 400], [Layouts::height($files['tall'], 400), Layouts::height($files['square'], 400)]);
        } finally {
            Layouts::pretend(null);
            foreach ($files as $file) {
                unlink(dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . "/{$file}");
            }
        }
    }

    public function testOnlyASymbolOfOneColorBecomesTheWatermark(): void
    {
        $folder = dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/images';
        $before = Store::setting('site.brand');
        $files = ['uma' => '<svg fill="#3E4633"><path d="M0 0"/></svg>', 'duas' => '<svg><rect fill="#111"/><path fill="#fff" d="M0 0"/></svg>'];
        try {
            foreach ($files as $name => $svg) {
                file_put_contents("{$folder}/teste-{$name}.svg", $svg);
                Store::set('site.brand', json_encode(['symbol' => "images/teste-{$name}.svg"]));
                Store::forget();
                self::assertSame($name === 'uma', Site::mark() !== '', $name);
            }
        } finally {
            Store::set('site.brand', (string)$before);
            Store::forget();
            foreach (array_keys($files) as $name) {
                @unlink("{$folder}/teste-{$name}.svg");
            }
        }
    }
}
