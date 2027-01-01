<?php

declare(strict_types=1);

namespace LojaTests\Browser;

use LojaTests\Integration\ShopTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Import\Imports;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\MailCampaigns;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Returns;
use Source\Services\Shop\SaleLinks;
use Source\Services\Shop\Store;
use Source\Services\Shop\Vouchers;

/**
 * Nenhuma página pode passar da largura da tela, porque aí aparece barra de rolagem embaixo.
 * O teste do navegador precisa do Chrome (ou CHROME_BIN com o caminho); sem ele, é pulado. O das folhas de estilo roda sempre.
 */
final class WidthTest extends ShopTestCase
{
    private const WIDTHS = [320, 390, 768, 901, 1024, 1366, 1920];
    private const LONG = 'Superextraordinariamentecompridissimo';

    /** @var list<resource> */
    private array $running = [];
    private string $folder = '';

    protected function tearDown(): void
    {
        foreach ($this->running as $process) {
            // O navegador e o servidor abrem processos filhos: o grupo todo precisa sair.
            $pid = proc_get_status($process)['pid'];
            exec("pkill -TERM -P {$pid} 2>/dev/null");
            proc_terminate($process);
            proc_close($process);
        }
        $this->running = [];
        if ($this->folder !== '') {
            exec('rm -rf ' . escapeshellarg($this->folder));
        }
        Db::run("DELETE FROM posts WHERE uri='noticia-longa'");
        Db::run("DELETE FROM access_user_roles WHERE user_id IN (SELECT id FROM users WHERE email='largura@example.com')");
        Db::run("DELETE FROM users WHERE email='largura@example.com'");
        parent::tearDown();
    }

    public function testStylesNeverUseTheWholeWindowAsWidth(): void
    {
        // 100vw inclui a barra vertical do navegador. Só vale dentro de min(), com desconto, ou como medida interna.
        // O site de vendas, em container/central, fica de fora: lá o fundo que sobra é cortado pela própria seção.
        $root = dirname(__DIR__, 2) . '/container';
        $bad = [];
        $files = new \AppendIterator();
        foreach (['web', 'cms'] as $area) {
            $files->append(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$area}", \FilesystemIterator::SKIP_DOTS)));
        }
        foreach ($files as $file) {
            if ($file->getExtension() !== 'css' || str_contains($file->getPathname(), '/vendor/') || str_ends_with($file->getFilename(), '.min.css')) {
                continue;
            }
            preg_match_all('/(?<![-\w])((?:min-)?width|(?:margin|inset|left|right)[\w-]*)\s*:\s*([^;}]*\b(?:100|50)vw[^;}]*)/', (string)file_get_contents($file->getPathname()), $found, PREG_SET_ORDER);
            foreach ($found as [$rule, , $value]) {
                if (!str_starts_with($value, 'min(') && !str_contains($rule, 'max(24px')) {
                    $bad[] = substr($file->getPathname(), strlen($root)) . ": {$rule}";
                }
            }
        }
        self::assertSame([], $bad);
    }

    /** @return array<string, array{string}> Uma estrutura de layout por vez, e o painel. */
    public static function areas(): array
    {
        $areas = ['painel' => ['painel']];
        foreach (glob(dirname(__DIR__, 2) . '/container/web/loja/layouts/*/layout.php') ?: [] as $file) {
            $areas[basename(dirname($file))] = [basename(dirname($file))];
        }
        return $areas + ['padrao' => ['v1']];
    }

    #[DataProvider('areas')]
    public function testNoPageIsWiderThanTheScreen(string $area): void
    {
        $chrome = self::chrome();
        if ($chrome === null) {
            self::markTestSkipped('Precisa do Chrome instalado ou de CHROME_BIN com o caminho dele.');
        }
        // Outros testes apagam as páginas de políticas, e /p/cookies é uma das medidas.
        Policies::install();
        $product = $this->longStore();
        $sale = $this->longSale();
        $voucher = $this->longVoucher();
        [$token, $return, $other] = $this->longReturn($product);
        if ($area === 'painel') {
            $campaign = MailCampaigns::create(str_repeat('campanha', 9));
            $sheet = tempnam(sys_get_temp_dir(), 'largura');
            file_put_contents($sheet, 'Nome;Preço;' . self::LONG . ';Valor ' . self::LONG . "\n" . self::LONG . self::LONG . ';10;x;y');
            $import = Imports::read($sheet, self::LONG . self::LONG . '.csv', 'products', null);
            $before = [['/painel/login', 'input[type=password]', ['email' => 'largura@example.com', 'password' => 'Senha-de-teste-123']]];
            $pages = array_map(static fn(string $page): string => "/painel/{$page}", ['dash', 'atendimento', 'blog/home', 'blog/post', 'pages', 'media', 'faqs', 'slides', 'users', 'user', 'settings', 'reports', 'notifications', 'seguranca', 'loja',
                'loja/pedidos', 'loja/vendas', 'loja/venda', "loja/venda/{$sale->id}", 'loja/produtos', 'loja/produto', "loja/produto/{$product}", 'loja/categorias', 'loja/marcas', 'loja/tamanhos', 'loja/clientes', 'loja/avaliacoes', 'loja/promocoes', 'loja/cupons', 'loja/ofertas', 'loja/metas', 'loja/indicacoes', 'loja/carrinhos', 'loja/regras', 'loja/entregas',
                'loja/pagamentos', 'loja/canais', 'loja/canais/bling', 'loja/relatorios', 'loja/saidas', 'loja/trocas', 'loja/trocas/regras', 'loja/vales', 'loja/vales/regras', "loja/vale/{$voucher->id}", "loja/pedido/{$voucher->order_id}", "loja/troca/{$return->id}", "loja/pedido/{$return->order_id}", 'loja/produtos/etiquetas', 'loja/estoque/saida', 'loja/novidades', 'loja/roletas', 'loja/campanhas', "loja/campanha/{$campaign}", 'loja/redes', 'loja/whatsapp', 'loja/importar', "loja/importar/{$import}", 'loja/politicas', 'loja/dados-pessoais', 'site/inicio', 'site/menus', 'site/aparencia', 'site/checkout', 'site/layouts', 'site/landing-pages']);
        } else {
            $layout = array_key_first(array_filter(Layouts::all(), static fn(array $item): bool => $item['structure'] === $area && !in_array($item['sale'], ['quote', 'price'], true)));
            self::assertNotNull($layout, "Nenhum layout com carrinho usa a estrutura {$area}.");
            $before = [['/produto/longo', '[data-buy]', []]];
            $pages = array_map(static fn(string $page): string => "{$page}?_layout={$layout}", ['/', '/loja', '/categoria/longa', '/produto/longo', '/kits', '/kit/longo', '/kit/monte', '/marcas', '/carrinho', '/finalizar', "/comprar/{$sale->token}", '/favoritos', '/diario', '/diario/noticia-longa', '/conta/entrar', '/ajuda', '/rastrear', "/pedido/{$token}", "/pedido/{$other}/troca", '/meus-dados', '/indique', '/indique/ana-teste', '/p/cookies', '/vale-presente', '/vale/' . basename(Vouchers::link($voucher)), "/pedido/{$voucher->public_token}", "/pedido/{$voucher->public_token}/troca"]);
        }
        $result = $this->browse($chrome, ['widths' => self::WIDTHS, 'before' => $before, 'pages' => $pages]);
        self::assertSame([], $result['lost'], 'Alguma tela não abriu, então não foi medida.');
        self::assertSame(count($pages) * count(self::WIDTHS), $result['screens']);
        self::assertSame(15, $result['bar'], 'A barra vertical não apareceu, então a medida não vale.');
        self::assertSame([], $result['wide'], 'Alguma tela passa da largura e mostra barra de rolagem embaixo.');
        self::assertSame([], $result['broken'], 'O menu do topo precisa ficar em uma linha no computador, ou atrás do botão de menu.');
    }

    /** Uma loja com palavras compridas em todo lugar onde alguém pode escrever. Devolve o número do produto. */
    private function longStore(): int
    {
        $long = self::LONG;
        $image = 'images/2026/teste.jpg';
        $category = Db::insert('shop_categories', ['name' => $long, 'slug' => 'longa', 'active' => 1]);
        $product = Db::insert('shop_products', ['name' => "Conjunto {$long} de nome longo", 'slug' => 'longo', 'subtitle' => "{$long}{$long}", 'brand' => $long, 'status' => 'active',
            'description' => "<p>{$long}{$long}</p><table><tr><td>{$long}</td><td>{$long}</td><td>{$long}</td></tr></table>", 'size_chart_json' => '[["Tamanho","Busto","Quadril"],["P","84","92"],["M","90","98"]]']);
        Store::set('sizes.enabled', '1');
        // Um menu que não cabe em uma linha nas telas menores.
        $labels = ['Biquínis', 'Maiôs', 'Saídas de praia', 'Acessórios', 'Coleções', 'Conjuntos', 'Novidades', 'Promoções', 'Vale-presente'];
        Store::set('site.menus', json_encode(['items' => [...array_map(static fn(string $label): array => [$label, '/loja', [['Ver tudo', '/loja']]], $labels), [$long, '/categoria/longa', []]]], JSON_THROW_ON_ERROR));
        Store::set('sizes.label', 'Descubra o tamanho certo para você aqui');
        foreach (['P', 'M', 'G', 'Extra grande especial'] as $size) {
            $this->variant(9, '12345.67', ['Cor' => 'Azul-marinho profundo', 'Tamanho' => $size], $product);
        }
        $products = [$product];
        foreach (range(1, 9) as $n) {
            $products[] = $id = Db::insert('shop_products', ['name' => "Peça número {$n}", 'slug' => "curta-{$n}", 'subtitle' => 'Uma frase curta', 'status' => 'active']);
            $this->variant(5, '89.90', ['Tamanho' => 'M'], $id);
        }
        foreach ($products as $id) {
            Db::insert('shop_product_images', ['product_id' => $id, 'path' => $image, 'position' => 0]);
            Db::insert('shop_product_categories', ['product_id' => $id, 'category_id' => $category]);
        }
        Db::run('SET FOREIGN_KEY_CHECKS=0');
        Db::insert('shop_reviews', ['product_id' => $product, 'order_id' => 1, 'author' => $long, 'rating' => 5, 'body' => "{$long}{$long}", 'status' => 'approved']);
        Db::run('SET FOREIGN_KEY_CHECKS=1');
        $kit = Db::insert('shop_bundles', ['name' => "Kit {$long}", 'slug' => 'longo', 'percent' => 10]);
        foreach (array_slice($products, 0, 4) as $position => $id) {
            Db::insert('shop_bundle_items', ['bundle_id' => $kit, 'product_id' => $id, 'position' => $position]);
        }
        $set = Db::insert('shop_bundles', ['name' => "Monte {$long}", 'slug' => 'monte', 'percent' => 10]);
        foreach ([0, 1] as $position) {
            Db::insert('shop_bundle_slots', ['bundle_id' => $set, 'label' => "Parte {$long}", 'category_id' => $category, 'position' => $position]);
        }
        Db::insert('posts', ['title' => "Notícia {$long}", 'subtitle' => $long . $long, 'uri' => 'noticia-longa', 'content' => "<p>{$long}{$long}{$long}</p><pre>{$long}{$long}{$long}</pre>", 'cover' => $image, 'status' => 'post', 'post_at' => date('Y-m-d H:i:s', time() - 60)]);
        $user = Db::insert('users', ['first_name' => $long, 'last_name' => 'Teste', 'email' => 'largura@example.com', 'password' => password_hash('Senha-de-teste-123', PASSWORD_DEFAULT), 'document' => '52998224725', 'level' => 10, 'status' => 'confirmed']);
        Db::run("INSERT INTO access_user_roles (user_id, role_id) SELECT :u, id FROM access_roles WHERE slug='super_admin'", ['u' => $user]);
        $banner = ['label' => $long, 'title' => "{$long} / chegou", 'text' => 'Texto', 'button' => 'Ver a coleção inteira agora', 'link' => '/loja', 'image' => $image];
        $custom = ['benefits' => ['items' => array_fill(0, 4, ['icon' => 'truck', 'title' => 'Frete grátis para o Brasil todo', 'text' => 'nas compras acima de R$ 499'])], 'banners' => ['items' => [$banner, $banner, $banner]],
            'products' => ['source' => 'latest', 'count' => 10, 'carousel' => 1], 'video' => ['shape' => 'tall', 'items' => array_fill(0, 5, ['video' => 'https://exemplo.test/a.mp4', 'image' => $image, 'title' => $long])],
            'looks' => ['text' => $long, 'items' => array_fill(0, 5, ['image' => $image, 'alt' => $long, 'product' => '/produto/' . Db::value("SELECT slug FROM shop_products WHERE status='active' ORDER BY id LIMIT 1")])],
            'finder' => ['text' => $long . $long, 'option' => 'Cor', 'button' => 'Ver tudo o que serve nele'], 'text' => ['text' => $long . $long, 'button' => 'Saiba mais', 'link' => '/loja'], 'news' => ['count' => 4], 'gallery' => ['text' => 'Ideias', 'items' => array_fill(0, 6, ['image' => $image, 'link' => '/loja'])]];
        foreach (['enabled' => '1', 'friend_type' => 'fixed', 'friend_value' => '1000.00', 'reward_type' => 'fixed', 'reward_value' => '1000.00', 'min_total' => '5000.00'] as $name => $value) {
            Store::set("referral.{$name}", $value);
        }
        Db::insert('shop_coupons', ['code' => 'ANA-TESTE', 'type' => 'percent', 'referrer_id' => $user]);
        $sections = [];
        foreach (array_keys(HomePage::TYPES) as $type) {
            $sections[] = ['type' => $type, 'title' => $long, ...$custom[$type] ?? []];
        }
        HomePage::begin($sections, 'teste-largura');
        return $product;
    }

    private function longSale(): object
    {
        $piece = (int)Db::value('SELECT MIN(id) FROM shop_variants');
        return SaleLinks::create(['form_key' => bin2hex(random_bytes(16)), 'items' => [$piece => 2], 'mode' => 'link', 'origin' => 'whatsapp', 'delivery' => 'agreed', 'agreed_label' => 'Entrega ' . self::LONG, 'agreed_price' => '1234,56',
            'hours' => '24', 'hold' => '1', 'discount' => '1234,56', 'discount_kind' => 'fixed', 'name' => 'Ana ' . self::LONG, 'email' => strtolower(self::LONG) . '@example.com', 'message' => self::LONG . self::LONG, 'internal' => self::LONG . self::LONG], 1, 'Bia', true);
    }

    /** Um pedido com troca aprovada e outro ainda sem pedido de troca. @return array{string,object,string} */
    private function longReturn(int $product): array
    {
        $variant = (int)Db::value('SELECT id FROM shop_variants WHERE product_id=:p ORDER BY id LIMIT 1', ['p' => $product]);
        $orders = [];
        foreach ([1, 2] as $n) {
            $orders[] = $order = $this->order($variant, 2);
            foreach (['paid', 'processing', 'shipped', 'delivered'] as $status) {
                Orders::transition((int)$order->id, $status);
            }
        }
        $item = (int)Orders::items((int)$orders[0]->id)[0]->id;
        $other = (int)Db::value('SELECT id FROM shop_variants WHERE product_id=:p ORDER BY id DESC LIMIT 1', ['p' => $product]);
        $return = Returns::request(Orders::find((int)$orders[0]->id), ['reason' => 'size', 'resolution' => 'exchange', 'pieces' => [$item => 1], 'swap' => [$item => $other], 'note' => self::LONG . self::LONG]);
        Returns::approve((int)$return->id, ['send_code' => self::LONG, 'instructions' => self::LONG . self::LONG], 1);
        $_COOKIE = [];
        return [$orders[0]->public_token, $return, $orders[1]->public_token];
    }

    private function longVoucher(): object
    {
        Store::set('voucher.enabled', '1');
        Store::set('voucher.max', '9999.99');
        [$row] = Vouchers::check(['value' => 'outro', 'other' => '9999,99', 'to_name' => self::LONG, 'from_name' => self::LONG, 'send' => 'email', 'to_email' => strtolower(self::LONG) . '@example.com', 'message' => self::LONG . self::LONG]);
        $who = ['customer_name' => 'Ana ' . self::LONG, 'customer_email' => strtolower(self::LONG) . '@example.com', 'customer_document' => '52998224725', 'customer_phone' => '31987654321'];
        $order = Vouchers::order($row, $who, 'largura', null);
        Orders::transition((int)$order->id, 'paid');
        return Vouchers::ofOrder((int)$order->id);
    }

    private function browse(string $chrome, array $plan): array
    {
        $this->folder = sys_get_temp_dir() . '/largura-' . bin2hex(random_bytes(6));
        mkdir($this->folder, 0700);
        $report = "{$this->folder}/resultado.json";
        file_put_contents("{$report}.plan", json_encode($plan, JSON_THROW_ON_ERROR | JSON_HEX_TAG));
        $free = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($free, false);
        fclose($free);
        $this->start([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__, 2), __DIR__ . '/router.php'], ['APP_URL' => "http://{$address}", 'WIDTH_REPORT' => $report, 'PHP_CLI_SERVER_WORKERS' => '4'] + getenv());
        for ($try = 0; $try < 50 && !($open = @stream_socket_client("tcp://{$address}", timeout: 1)); $try++) {
            usleep(100_000);
        }
        self::assertNotFalse($open ?? false, 'O servidor de teste não abriu.');
        fclose($open);
        $this->start([$chrome, '--headless=new', '--no-sandbox', '--disable-gpu', '--no-first-run', '--disable-extensions', '--disable-background-networking', '--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE 127.0.0.1', '--window-size=1960,900', "--user-data-dir={$this->folder}/perfil", '--remote-debugging-port=0', "http://{$address}/largura"], getenv());
        for ($end = time() + 90; !is_file($report) && time() < $end;) {
            usleep(200_000);
        }
        self::assertFileExists($report, "O navegador não respondeu a tempo.\n" . substr((string)@file_get_contents("{$this->folder}/saida.log"), -1500));
        return json_decode((string)file_get_contents($report), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param list<string> $command */
    private function start(array $command, array $environment): void
    {
        $log = ['file', "{$this->folder}/saida.log", 'a'];
        $this->running[] = proc_open($command, [['file', '/dev/null', 'r'], $log, $log], $pipes, null, $environment);
    }

    private static function chrome(): ?string
    {
        foreach ([getenv('CHROME_BIN') ?: '', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/usr/bin/google-chrome', '/usr/bin/chromium', '/opt/pw-browsers/chromium'] as $path) {
            if ($path !== '' && is_file($path) && is_executable($path)) {
                return $path;
            }
        }
        return null;
    }
}
