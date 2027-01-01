<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Contacts;
use Source\Services\Shop\Csv;
use Source\Services\Shop\Db;
use Source\Services\Shop\Import\Formats;
use Source\Services\Shop\Import\Imports;
use Source\Services\Shop\Import\Photos;
use Source\Services\Shop\Import\Sheet;
use Source\Services\Shop\PlanLimits;
use Source\Services\Shop\Redirects;
use Source\Services\Shop\SaleLinks;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Stock;
use Source\Services\Shop\Store;

/** Planilhas inventadas, no formato que a ajuda pública de cada plataforma descreve. */
final class ImportTest extends ShopTestCase
{
    private const NUVEMSHOP = "Identificador URL;Nome;Categorias;Nome da variação 1;Valor da variação 1;Nome da variação 2;Valor da variação 2;Preço;Preço promocional;Peso (kg);Altura (cm);Largura (cm);Comprimento (cm);Estoque;SKU;Código de barras;Exibir na loja;Descrição;Marca;Custo\n"
        . "vestido-sol;Vestido Sol;Roupas > Vestidos,Verão;Tamanho;P;Cor;Azul;1299.90;999.90;0.30;5;20;30;3;VS-P;7891234567895;SIM;<p>Leve</p><script>alert(1)</script>;Solar;400.00\n"
        . "vestido-sol;;;Tamanho;M;Cor;Azul;1299.90;;0.30;5;20;30;-;VS-M;;;;;\n"
        . "boina;Boina;Acessórios;;;;;59.90;;0.10;5;20;20;7;BOINA;;NÃO;;;\n";
    private const SHOPIFY = "Title,URL handle,Description,Vendor,Type,Published on online store,Status,SKU,Option1 name,Option1 value,Price,Compare-at price,Inventory tracker,Inventory quantity,Weight value (grams),Product image URL,Image position,Variant image URL\n"
        . "Tee,tee,<p>Soft</p>,Acme,Shirts,TRUE,Active,TEE-1,Size,S,25.00,30.00,shopify,4,200,https://fotos.exemplo/a.png,1,\n"
        . ",tee,,,,,,TEE-2,,M,25.00,,shopify,1,200,https://fotos.exemplo/b.png,2,https://fotos.exemplo/b.png\n";
    private const WOO = "ID,Type,SKU,Name,Published,Short description,Description,In stock?,Stock,Weight (kg),Sale price,Regular price,Categories,Images,Parent,Attribute 1 name,Attribute 1 value(s)\n"
        . "10,variable,MEIA,Meia,1,,Algodão,1,,,,,\"Casa > Meias, Novidades\",https://fotos.exemplo/a.png,,Color,\"Preto, Branco\"\n"
        . "11,variation,MEIA-P,Meia - Preto,1,,,1,9,.1,15,19.5,,,MEIA,Color,Preto\n"
        . "12,variation,MEIA-B,Meia - Branco,1,,,1,2,.1,,19.5,,,id:10,Color,Branco\n"
        . "13,simple,LUVA,Luva,-1,,,1,,.1,,30,,,,,\n";
    private const LOJA_INTEGRADA = [
        ['tipo', 'sku-pai', 'sku', 'ativo', 'destaque', 'gtin', 'nome', 'descricao-completa', 'estoque-gerenciado', 'estoque-quantidade', 'preco-custo', 'preco-cheio', 'preco-promocional', 'marca', 'peso-em-kg', 'altura-em-cm', 'largura-em-cm', 'comprimento-em-cm', 'categoria-nome-nivel-1', 'categoria-nome-nivel-2', 'imagem-1', 'grade-tamanho', 'url-antiga'],
        ['com-variacao', '', 'CALCA', 'S', 'S', '', 'Calça Jeans', 'Azul', '', '', '', '', '', 'Norte', '', '', '', '', 'Roupas', 'Calças', 'https://fotos.exemplo/a.png', '', '/calca-jeans-antiga'],
        ['variacao', 'CALCA', 'CALCA-38', 'S', '', '', '', '', 'S', '6', '80,00', '1.199,90', '', '', '0,500', '5', '30', '40', '', '', '', '38', ''],
        ['variacao', 'CALCA', 'CALCA-40', 'S', '', '', '', '', 'S', '2', '80,00', '199,90', '149,90', '', '0,500', '5', '30', '40', '', '', '', '40', ''],
    ];
    private const TRAY = "Código produto;Nome produto;Descrição grande;Imagem principal;Preço venda;Preço promoção;Referência;EAN;Marca;Peso;Estoque atual;Tamanho;Cor;Exibir na loja;Nome categoria;Endereço do Produto (URL Tray)\n"
        . "501;Bolsa Lua;Couro;https://fotos.exemplo/a.png;259,00;;BOL-1;7.89123E+12;Lua;700;4;Único;Preto;Sim;Bolsas;https://www.antiga.exemplo/bolsas/bolsa-lua\n";

    /** @var list<string> */
    private array $fetched = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fetched = [];
        $picture = imagecreatetruecolor(60, 80);
        ob_start();
        imagepng($picture);
        $png = (string)ob_get_clean();
        Photos::fake(function (string $url) use ($png): array {
            $this->fetched[] = $url;
            return str_contains($url, 'sumiu') ? [404, '', ''] : (str_contains($url, 'fora') ? [503, '', ''] : [200, $png, '']);
        }, static fn(): array => ['93.184.215.14']);
    }

    protected function tearDown(): void
    {
        foreach (Db::all('SELECT path FROM shop_product_images') as $row) {
            @unlink(dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . "/{$row->path}");
        }
        foreach (glob(dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/temp/importar/*') ?: [] as $file) {
            @unlink($file);
        }
        Photos::fake(null);
        Db::run("DELETE FROM users WHERE email='importar@example.com'");
        parent::tearDown();
    }

    private function load(string $content, string $kind = 'products', string $name = 'planilha.csv'): int
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'teste');
        file_put_contents($file, $content);
        return Imports::read($file, $name, $kind, null);
    }

    private function bring(int $id, array $choices = []): void
    {
        Imports::run($id, $choices, 1);
        self::finish($id);
    }

    private static function finish(int $id): void
    {
        for ($turn = 0; $turn < 6 && in_array(Imports::find($id)->status, ['running', 'undoing'], true); $turn++) {
            Imports::step($id);
        }
        self::assertContains(Imports::find($id)->status, ['done', 'undone']);
    }

    /** @return array<string,string> situação de cada item */
    private static function states(int $id): array
    {
        return array_column(Db::all('SELECT name, state FROM shop_import_items WHERE import_id=:i ORDER BY id', ['i' => $id]), 'state', 'name');
    }

    private static function sku(string $sku): object
    {
        return Db::one('SELECT v.*, p.name, p.slug, p.status, p.description, p.brand FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.sku=:s', ['s' => $sku]) ?? self::fail("Faltou o SKU {$sku}.");
    }

    public function testNuvemshop(): void
    {
        $id = $this->load(self::NUVEMSHOP);
        $import = Imports::find($id);
        self::assertSame('nuvemshop', $import->platform);
        self::assertSame([], Imports::missing($import));
        $summary = Imports::summary($import);
        self::assertSame([2, 2, 0, 3, 0, 1, 1, 2], [$summary->items, $summary->ready, $summary->blocked, $summary->variants, $summary->photos, $summary->unlimited, $summary->draft, $summary->urls]);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_products'), 'Conferir não grava nada na loja.');
        $this->bring($id, ['visibility' => 'file', 'unlimited' => '50', 'old_path' => '/produtos/']);
        $p = self::sku('VS-P');
        self::assertSame(['999.90', '1299.90', '400.00', 3, 300, 'Vestido Sol', 'vestido-sol', 'active', 'Solar'], [$p->price, $p->compare_at, $p->cost, (int)$p->stock, (int)$p->weight_g, $p->name, $p->slug, $p->status, $p->brand]);
        self::assertSame(['Tamanho' => 'P', 'Cor' => 'Azul'], json_decode($p->options_json, true));
        self::assertStringNotContainsString('script', $p->description);
        self::assertSame(50, (int)self::sku('VS-M')->stock);
        self::assertSame('draft', self::sku('BOINA')->status);
        self::assertSame(['Verão', 'Vestidos'], array_column(Db::all('SELECT c.name FROM shop_product_categories pc JOIN shop_categories c ON c.id=pc.category_id WHERE pc.product_id=:p ORDER BY c.name', ['p' => $p->product_id]), 'name'));
        self::assertSame(['Acessórios' => 0, 'Roupas' => 1, 'Verão' => 1, 'Vestidos' => 1], array_map('intval', array_column(Db::all('SELECT name, active FROM shop_categories ORDER BY name'), 'active', 'name')), 'Categoria sem produto à venda não aparece no menu.');
        self::assertSame('/produto/vestido-sol', Db::value("SELECT target FROM shop_redirects WHERE source='/produtos/vestido-sol'"));
        self::assertNull(Imports::find($id)->file_path, 'A planilha é apagada no fim.');
    }

    public function testShopify(): void
    {
        $id = $this->load(self::SHOPIFY);
        $import = Imports::find($id);
        self::assertSame(['shopify', ['Tamanho']], [$import->platform, array_values($import->choices['options'])], 'Size já vira a variação da loja.');
        $this->bring($id);
        $one = self::sku('TEE-1');
        self::assertSame(['25.00', '30.00', 4, 200, 'draft'], [$one->price, $one->compare_at, (int)$one->stock, (int)$one->weight_g, $one->status]);
        self::assertSame(['https://fotos.exemplo/a.png', 'https://fotos.exemplo/b.png'], $this->fetched, 'A mesma foto só é baixada uma vez.');
        self::assertSame([null, 'M'], array_column(Db::all('SELECT option_value FROM shop_product_images ORDER BY position'), 'option_value'));
        self::assertSame(1, Imports::drafts($id));
        self::assertSame(1, Imports::publish($id));
        self::assertSame('active', self::sku('TEE-1')->status);
    }

    public function testWooCommerce(): void
    {
        $id = $this->load(self::WOO);
        self::assertSame('woocommerce', Imports::find($id)->platform);
        $this->bring($id, ['visibility' => 'file']);
        $black = self::sku('MEIA-P');
        $white = self::sku('MEIA-B');
        self::assertSame($black->product_id, $white->product_id, 'O pai pode vir pelo SKU ou por id:número.');
        self::assertSame(['15.00', '19.50', '19.50', 9, 100], [$black->price, $black->compare_at, $white->price, (int)$black->stock, (int)$black->weight_g]);
        self::assertSame('draft', self::sku('LUVA')->status);
        self::assertSame(['Casa', 'Meias', 'Novidades'], array_column(Db::all('SELECT name FROM shop_categories ORDER BY name'), 'name'));
    }

    public function testLojaIntegradaInExcel(): void
    {
        $id = $this->load(Sheet::xlsxFile(self::LOJA_INTEGRADA), 'products', 'produtos.xlsx');
        self::assertSame('lojaintegrada', Imports::find($id)->platform);
        $this->bring($id, ['visibility' => 'file']);
        $big = self::sku('CALCA-38');
        $sale = self::sku('CALCA-40');
        self::assertSame(['1199.90', null, '149.90', '199.90', 500, 6], [$big->price, $big->compare_at, $sale->price, $sale->compare_at, (int)$big->weight_g, (int)$big->stock]);
        self::assertSame('Calças', Db::value('SELECT c.name FROM shop_product_categories pc JOIN shop_categories c ON c.id=pc.category_id WHERE pc.product_id=:p', ['p' => $big->product_id]));
        self::assertSame('/produto/' . $big->slug, Db::value("SELECT target FROM shop_redirects WHERE source='/calca-jeans-antiga'"));
        self::assertCount(1, $this->fetched);
    }

    public function testTrayInWindowsEncoding(): void
    {
        $id = $this->load(mb_convert_encoding(self::TRAY, 'Windows-1252', 'UTF-8'));
        self::assertSame('tray', Imports::find($id)->platform);
        $this->bring($id, ['visibility' => 'file']);
        $bag = self::sku('BOL-1');
        self::assertSame(['259.00', 700, null], [$bag->price, (int)$bag->weight_g, $bag->gtin], 'Código de barras em notação científica perdeu números, então não entra.');
        self::assertSame('/produto/bolsa-lua', Db::value("SELECT target FROM shop_redirects WHERE source='/bolsas/bolsa-lua'"));
    }

    public function testOwnTemplateImportsInBothFormats(): void
    {
        $csv = fopen('php://memory', 'w+');
        Csv::write($csv, Formats::template());
        rewind($csv);
        foreach ([Sheet::xlsxFile(Formats::template()), (string)stream_get_contents($csv)] as $content) {
            $id = $this->load($content);
            $summary = Imports::summary(Imports::find($id));
            self::assertSame(['moveshop', 2, 0, 3, 2], [Imports::find($id)->platform, $summary->ready, $summary->blocked, $summary->variants, $summary->photos]);
        }
    }

    public function testErrorsStayOutAndSayTheLine(): void
    {
        $id = $this->load("Nome;Preço;SKU;Estoque;Fotos\nCerto;10,00;A1;2;\n;15,00;A2;1;\nSem preço;abc;A3;1;\nRepetido;12,00;A1;1;http://127.0.0.1/x.png\n");
        $rows = Db::all('SELECT * FROM shop_import_items WHERE import_id=:i ORDER BY id', ['i' => $id]);
        self::assertSame(['ready', 'blocked', 'blocked', 'ready'], array_column($rows, 'state'));
        self::assertSame([2, 3, 4, 5], array_map('intval', array_column($rows, 'line')));
        self::assertNotEmpty(Imports::problems($id));
        Photos::fake(null);
        $this->bring($id);
        self::assertSame(['Certo', 'Repetido'], array_column(Db::all('SELECT name FROM shop_products ORDER BY id'), 'name'));
        $report = iterator_to_array(Imports::report($id), false);
        self::assertSame(['Linha', 'Item', 'Tipo', 'O que aconteceu'], $report[0]);
        self::assertContains('Foto', array_column($report, 2), 'Endereço interno nunca é acessado.');
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_product_images'));
    }

    public function testFormulasAreTextAndNeverLeaveAsFormulas(): void
    {
        $id = $this->load("Nome;Preço;SKU\n\"=HYPERLINK(\"\"http://x\"\")\";x;F1\n");
        $out = fopen('php://memory', 'w+');
        Csv::write($out, Imports::report($id));
        rewind($out);
        self::assertStringContainsString("'=HYPERLINK", (string)stream_get_contents($out));
    }

    public function testAnExcelFileThatHidesItsSizeIsRefused(): void
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'bomba');
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::OVERWRITE);
        $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row>' . str_repeat('<c t="inlineStr"><is><t>' . str_repeat('A', 1000000) . '</t></is></c>', 20) . '</row></sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
        // O tamanho declarado vira 1000 bytes nos dois lugares em que aparece.
        file_put_contents($file, str_replace(pack('V', strlen($xml)), pack('V', 1000), (string)file_get_contents($file), $times));
        self::assertSame(2, $times);
        try {
            $this->expectExceptionMessage('grande demais');
            iterator_to_array(Sheet::rows($file));
        } finally {
            unlink($file);
        }
    }

    public function testUnknownColumnsAreChosenByHand(): void
    {
        $id = $this->load("Artigo;Quanto custa;Código\nCopo;9,90;COPO\n");
        self::assertNotSame([], Imports::missing(Imports::find($id)));
        try {
            Imports::remap($id, [0 => 'name', 1 => 'name'], 'outra', '');
            self::fail('Duas colunas não podem ser o nome.');
        } catch (ShopException) {
        }
        Imports::remap($id, [0 => 'name', 1 => 'price', 2 => 'sku', 9 => 'brand', 3 => 'inventado'], 'outra', '');
        $this->bring($id);
        self::assertSame('9.90', self::sku('COPO')->price);
    }

    public function testExistingProductsAreNeverOverwrittenWithoutAsking(): void
    {
        $variant = $this->variant(5, '100.00');
        $sku = Db::value('SELECT sku FROM shop_variants WHERE id=:v', ['v' => $variant]);
        $sheet = "Nome;Preço;SKU;Estoque\nOutro nome;80,00;{$sku};9\n";
        $id = $this->load($sheet);
        self::assertSame(1, Imports::summary(Imports::find($id))->known);
        $this->bring($id);
        self::assertSame(['100.00', 5], [self::sku($sku)->price, (int)self::sku($sku)->stock]);
        $id = $this->load($sheet);
        $this->bring($id, ['existing' => 'update']);
        self::assertSame(['80.00', 9], [self::sku($sku)->price, (int)self::sku($sku)->stock]);
        self::assertStringStartsWith('Peça', self::sku($sku)->name);
        Stock::adjust($variant, 7, null);
        Imports::undo($id);
        self::finish($id);
        self::assertSame(['100.00', 3], [self::sku($sku)->price, (int)self::sku($sku)->stock], 'As duas peças que saíram continuam descontadas.');
    }

    public function testSameSheetTwiceDoesNotRepeatProducts(): void
    {
        $this->bring($this->load(self::NUVEMSHOP));
        $id = $this->load(self::NUVEMSHOP);
        $this->bring($id);
        self::assertSame(2, (int)Db::value('SELECT COUNT(*) FROM shop_products'));
        self::assertSame(['skipped', 'skipped'], array_values(self::states($id)));
    }

    public function testUndoKeepsWhatWasSoldOrChanged(): void
    {
        $own = Db::insert('shop_categories', ['name' => 'Acessórios', 'slug' => 'acessorios', 'active' => 1]);
        $id = $this->load("Nome;Preço;SKU;Estoque;Categorias;Fotos\nVendido;10,00;U1;5;Novas;\nMudado;10,00;U2;5;Novas > Dentro;\nIntacto;10,00;U3;5;Acessórios;https://fotos.exemplo/a.png\nOutro;10,00;U4;5;Só dele;\n");
        $this->bring($id, ['visibility' => 'file']);
        $photo = Db::value('SELECT path FROM shop_product_images');
        $disk = dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . "/{$photo}";
        self::assertFileExists($disk);
        $this->order((int)self::sku('U1')->id);
        Db::update('shop_products', (int)self::sku('U2')->product_id, ['name' => 'Mudado à mão']);
        Imports::undo($id);
        self::finish($id);
        self::assertSame(['Vendido' => 'kept', 'Mudado' => 'kept', 'Intacto' => 'undone', 'Outro' => 'undone'], self::states($id));
        self::assertSame(['Mudado à mão', 'Vendido'], array_column(Db::all('SELECT name FROM shop_products ORDER BY name'), 'name'));
        self::assertFileDoesNotExist($disk);
        self::assertSame(['Acessórios', 'Dentro', 'Novas'], array_column(Db::all('SELECT name FROM shop_categories ORDER BY name'), 'name'));
        self::assertNotNull(Db::value('SELECT id FROM shop_categories WHERE id=:c', ['c' => $own]));
    }

    public function testUndoKeepsWhatIsInAnOpenSaleLinkOrIsACouponGift(): void
    {
        $id = $this->load("Nome;Preço;SKU;Estoque\nNo link;10,00;K1;5\nNo cupom;10,00;K2;5\nLivre;10,00;K3;5\n");
        $this->bring($id, ['visibility' => 'file']);
        $link = SaleLinks::create(['form_key' => bin2hex(random_bytes(16)), 'items' => [(int)self::sku('K1')->id => 2], 'mode' => 'link', 'origin' => 'whatsapp', 'delivery' => 'pickup', 'hours' => '24', 'hold' => '1'], 1, 'Bia', true);
        Db::insert('shop_coupons', ['code' => 'GANHEI', 'type' => 'gift', 'value' => 0, 'gift_variant_id' => self::sku('K2')->id]);
        Imports::undo($id);
        self::finish($id);
        self::assertSame(['No link' => 'kept', 'No cupom' => 'kept', 'Livre' => 'undone'], self::states($id));
        self::assertSame(2, SaleLinks::cart($link)->summary()->count);
    }

    public function testRedirectsAlreadyThereStay(): void
    {
        Redirects::save('/produtos/boina', '/loja', 'exact');
        $id = $this->load(self::NUVEMSHOP);
        $this->bring($id, ['old_path' => '/produtos/']);
        self::assertSame('/loja', Db::value("SELECT target FROM shop_redirects WHERE source='/produtos/boina'"));
        Imports::undo($id);
        self::finish($id);
        self::assertSame(['/produtos/boina'], array_column(Db::all('SELECT source FROM shop_redirects'), 'source'));
    }

    public function testPlanLimitStopsTheRestAndCanBeRetried(): void
    {
        $id = $this->load("Nome;Preço;SKU\nPrimeiro;1,00;L1\nSegundo;2,00;L2\n");
        try {
            PlanLimits::use(1, null);
            self::assertSame(1, Imports::summary(Imports::find($id))->room);
            $this->bring($id);
        } finally {
            PlanLimits::use(null, null);
        }
        self::assertSame(['Primeiro' => 'done', 'Segundo' => 'failed'], self::states($id));
        Imports::retry($id);
        self::finish($id);
        self::assertSame(['Primeiro' => 'done', 'Segundo' => 'done'], self::states($id));
    }

    public function testPhotoFailuresDoNotHoldTheProduct(): void
    {
        $id = $this->load("Nome;Preço;SKU;Fotos\nFoto;1,00;P1;\"https://fotos.exemplo/sumiu.png, https://fotos.exemplo/fora.png\"\n");
        $this->bring($id);
        self::assertSame(['failed', 'failed'], array_column(Db::all('SELECT state FROM shop_import_photos'), 'state'));
        self::assertSame([1, 3], array_map('intval', array_column(Db::all('SELECT attempts FROM shop_import_photos ORDER BY id'), 'attempts')), 'O que não existe não se repete; servidor fora do ar, sim.');
        self::assertSame('done', self::states($id)['Foto']);
    }

    public function testStopLeavesTheRestOut(): void
    {
        $id = $this->load("Nome;Preço;SKU\nPrimeiro;1,00;S1\n");
        Imports::run($id, [], 1);
        Imports::stop($id);
        Imports::step($id);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_products'));
        Imports::retry($id);
        self::finish($id);
        self::assertSame('1.00', self::sku('S1')->price);
    }

    public function testContactsOnlyWithConsent(): void
    {
        Db::insert('shop_subscribers', ['email' => 'saiu@example.com', 'name' => 'Saiu', 'marketing' => 0]);
        $id = $this->load("First Name,Last Name,Email,Accepts Email Marketing,Phone\nAna,Lima,ana@example.com,yes,1\nBia,Sá,bia@example.com,no,2\nSaiu,Daqui,saiu@example.com,yes,3\n", 'contacts');
        self::assertStringNotContainsString('Phone', (string)Db::value('SELECT GROUP_CONCAT(data) FROM shop_import_items'));
        try {
            Imports::run($id, [], 1);
            self::fail('Sem a declaração não pode.');
        } catch (ShopException) {
        }
        $this->bring($id, ['declared' => '1']);
        self::assertSame(['ana@example.com' => 1, 'saiu@example.com' => 0], array_map('intval', array_column(Db::all('SELECT email, marketing FROM shop_subscribers ORDER BY email'), 'marketing', 'email')));
        self::assertSame('Ana Lima', Db::value("SELECT name FROM shop_subscribers WHERE email='ana@example.com'"));
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM mail_queue'), 'Trazer a lista não manda e-mail.');
        self::assertNull(Db::value('SELECT GROUP_CONCAT(data) FROM shop_import_items'), 'O e-mail não fica guardado na importação.');
        self::assertSame(0, (int)Db::value("SELECT COUNT(*) FROM shop_import_items WHERE name LIKE '%@%'"));
        self::assertArrayHasKey('import', Contacts::ORIGINS);
        Imports::undo($id);
        self::finish($id);
        self::assertSame(['saiu@example.com'], array_column(Db::all('SELECT email FROM shop_subscribers'), 'email'));
    }

    public function testUploadInPiecesAndCleaning(): void
    {
        $user = Db::insert('users', ['first_name' => 'Rui', 'last_name' => 'Teste', 'email' => 'importar@example.com', 'password' => 'x', 'document' => '11144477735', 'level' => 1, 'status' => 'confirmed']);
        $token = Imports::start($user, 'a.csv', strlen(self::NUVEMSHOP));
        self::assertSame(100, Imports::piece($user, $token, 0, substr(self::NUVEMSHOP, 0, 100)));
        self::assertSame(100, Imports::piece($user, $token, 0, 'repetido'), 'Um pedaço repetido não entra duas vezes.');
        self::assertSame(strlen(self::NUVEMSHOP), Imports::piece($user, $token, 100, substr(self::NUVEMSHOP, 100)));
        foreach ([[$user + 1, $token], [$user, '../../x']] as [$person, $wrong]) {
            try {
                Imports::open($person, $wrong, 'a.csv', 'products');
                self::fail('O envio é de uma pessoa só.');
            } catch (ShopException) {
            }
        }
        $id = Imports::open($user, $token, 'a.csv', 'products');
        Db::run('UPDATE shop_imports SET created_at=DATE_SUB(NOW(), INTERVAL 8 DAY)');
        Imports::prune();
        self::assertNull(Imports::find($id));
        self::assertSame([], glob(dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/temp/importar/*') ?: []);
        $this->expectException(ShopException::class);
        Imports::start($user, 'programa.php', 10);
    }

    public function testNewOptionNamesJoinTheStore(): void
    {
        $before = Store::profile('options', []);
        $this->bring($this->load("Nome;Preço;SKU;Opção 1;Valor 1;Identificador\nVela;5,00;V1;Aroma;Lavanda;vela\n;5,00;V2;Aroma;Canela;vela\n"));
        Store::forget();
        $options = Store::profile('options', []);
        self::assertSame(['Lavanda', 'Canela'], $options['Aroma']['values']);
        self::assertSame($before, array_diff_key($options, ['Aroma' => 1]));
    }
}
