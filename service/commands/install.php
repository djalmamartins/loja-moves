<?php

declare(strict_types=1);

/**
 * Prepara uma loja nova: banco, identidade do perfil, páginas legais e administrador.
 *
 *   php service/commands/install.php --email=voce@loja.com --cpf=00000000000 [--nome="Nome Sobrenome"] [--demo]
 *
 *   php service/commands/install.php --modelo=pet-shop --email=... --cpf=...
 *
 *   php service/commands/install.php --renovar-demo
 *
 * --demo carrega os produtos de exemplo do perfil. Numa loja da plataforma, diga qual: --demo=demo-praia.
 * --marca põe o nome da loja no lugar do nome do perfil, com um logo provisório. É como a plataforma cria lojas.
 * --modelo faz a loja nascer com o modelo de um ramo, já com as categorias e os textos dele. Os nomes estão em docs/LAYOUTS.md.
 * --renovar-demo troca as imagens da demonstração já instalada e cria os produtos e banners de exemplo novos.
 * Numa loja da plataforma, diga qual: --renovar-demo=demo-praia.
 * Preços, textos, pedidos e fotos enviadas pelo painel não mudam.
 *
 * A senha vem de ADMIN_PASSWORD. Sem ela, uma senha aleatória é criada e aparece uma única vez no terminal.
 * Pode ser repetido: não sobrescreve o que já existe.
 */

$root = dirname(__DIR__, 2);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$root}/service/commands/database-migrate.php") . ' apply', $code);
if ($code !== 0) {
    exit($code);
}
require $root . '/vendor/autoload.php';

use Source\Models\User;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Nameplate;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Starter;
use Source\Services\Shop\Store;
use Source\Services\Sites\Contents;
use Source\Services\Sites\Sites;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$options = getopt('', ['email:', 'cpf:', 'nome:', 'modelo:', 'marca:', 'demo::', 'renovar-demo::']);

$brand = Store::profile('brand');
$name = trim((string)($options['marca'] ?? ''));
if ($name !== '') {
    $brand['name'] = $name;
    $brand['site'] = ['site_name' => $name, 'site_title' => $name, 'mail_name' => $name] + $brand['site'];
}
if (!Db::value('SELECT site_name FROM settings LIMIT 1')) {
    Db::run('UPDATE settings SET ' . implode(', ', array_map(static fn(string $c): string => "{$c}=:{$c}", array_keys($brand['site']))), $brand['site']);
    Db::run('UPDATE sites SET name=:n, color=:c WHERE is_main=1', ['n' => $brand['name'], 'c' => $brand['theme']['primary']]);
    fwrite(STDOUT, "Identidade aplicada: {$brand['name']}\n");
}

// Layout com que a loja nasce. Depois disso quem escolhe é o painel.
$model = $options['modelo'] ?? null;
if ($model !== null && !isset(Layouts::all()[$model])) {
    fwrite(STDERR, 'Modelo desconhecido. Use um destes: ' . implode(', ', array_keys(array_filter(Layouts::all(), static fn(array $layout): bool => (bool)$layout['kit']))) . ".\n");
    exit(1);
}
$layout = $model ?? Store::profile('layout');
if ($layout && !Store::stored('layout.active') && isset(Layouts::all()[$layout])) {
    Store::set('layout.active', $layout);
    if ($model !== null && Layouts::all()[$model]['kit']) {
        $created = Starter::apply($model)['categories'];
        fwrite(STDOUT, 'Modelo ' . Layouts::all()[$model]['name'] . ": {$created} categorias criadas.\n");
    }
}

// Depois do modelo, para o logo nascer na cor dele.
if ($name !== '') {
    Nameplate::hang($name);
}

foreach (Store::profile('pages', []) as $uri => [$title, $html]) {
    if (!Db::value('SELECT 1 FROM pages WHERE uri=:u', ['u' => $uri])) {
        $id = Db::insert('pages', ['title' => $title, 'uri' => $uri, 'content' => $html, 'status' => 'post']);
        Contents::save('page', $id, [Sites::main()->id]);
    }
}
// Privacidade, cookies, trocas e termos nascem do modelo e acompanham os dados da loja.
Policies::install();
if (!Db::value('SELECT 1 FROM faq_channels LIMIT 1')) {
    $channel = Db::insert('faq_channels', ['channel' => 'Ajuda da loja', 'description' => 'Dúvidas frequentes']);
    foreach (Store::profile('faq', []) as $i => [$question, $answer]) {
        $id = Db::insert('faq_questions', ['channel_id' => $channel, 'question' => $question, 'response' => $answer, 'order_by' => $i + 1]);
        Contents::save('faq', $id, [Sites::main()->id]);
    }
}

if (isset($options['demo'])) {
    $folder = "{$root}/database/demo/" . (is_string($options['demo']) ? basename($options['demo']) : Store::slug());
    if (!is_file("{$folder}/catalog.php")) {
        fwrite(STDERR, "Não há catálogo de demonstração com esse nome.\n");
        exit(1);
    }
    if (Db::value('SELECT 1 FROM shop_products LIMIT 1')) {
        fwrite(STDOUT, "A loja já tem produtos; o catálogo de demonstração não foi carregado.\n");
    } else {
        $count = loadDemo(require "{$folder}/catalog.php", $folder, $root);
        fwrite(STDOUT, "Catálogo de demonstração: {$count} produtos.\n");
    }
}

if (isset($options['renovar-demo'])) {
    $folder = "{$root}/database/demo/" . (is_string($options['renovar-demo']) ? basename($options['renovar-demo']) : Store::slug());
    if (!is_file("{$folder}/catalog.php")) {
        fwrite(STDERR, "Este perfil não tem catálogo de demonstração.\n");
        exit(1);
    }
    [$updated, $created] = renewDemo(require "{$folder}/catalog.php", $folder, $root);
    fwrite(STDOUT, "Demonstração renovada: imagens de {$updated} produtos e {$created} produtos novos.\n");
    exit(0);
}

if (Db::value('SELECT 1 FROM users WHERE level>=5 LIMIT 1')) {
    fwrite(STDOUT, "Administrador já existe.\n");
    exit(0);
}
if (empty($options['email']) || empty($options['cpf'])) {
    fwrite(STDOUT, "Loja instalada. Para criar o administrador, rode de novo com --email e --cpf.\n");
    exit(0);
}
$password = getenv('ADMIN_PASSWORD') ?: bin2hex(random_bytes(8));
[$first, $last] = array_pad(explode(' ', (string)($options['nome'] ?? 'Administrador da Loja'), 2), 2, 'da Loja');
$user = (new User())->bootstrap($first, $last, (string)$options['email'], preg_replace('/\D/', '', (string)$options['cpf']), $password);
$user->level = 10;
$user->status = 'confirmed';
if (!$user->save()) {
    fwrite(STDERR, strip_tags((string)$user->message()->render()) . PHP_EOL);
    exit(1);
}
Db::run("INSERT INTO access_user_roles (user_id, role_id) SELECT :u, id FROM access_roles WHERE slug='super_admin' ON DUPLICATE KEY UPDATE role_id=VALUES(role_id)", ['u' => $user->id]);
fwrite(STDOUT, "Administrador criado. Entre em " . url('/painel/login') . PHP_EOL);
if (!getenv('ADMIN_PASSWORD')) {
    fwrite(STDOUT, "Senha inicial (anote agora, ela não aparece de novo): {$password}\n");
}

/** Copia uma imagem da demonstração para a pasta de envios e devolve o caminho gravado no banco. */
function demoImage(string $folder, string $root): callable
{
    $target = "{$root}/" . CONF_UPLOAD_DIR . '/images/demo';
    if (!is_dir($target)) {
        mkdir($target, 0775, true);
    }
    return static function (string $file) use ($folder, $target): string {
        copy("{$folder}/images/{$file}", "{$target}/{$file}");
        return "images/demo/{$file}";
    };
}

/** @param array<string,int> $categories nome => id */
function demoProduct(array $product, array $categories, callable $image): void
{
    $id = Db::insert('shop_products', [
        'name' => $product['name'], 'slug' => Catalog::uniqueSlug('shop_products', $product['name']), 'subtitle' => $product['subtitle'] ?? null,
        'description' => $product['description'], 'brand' => $product['brand'] ?? null, 'ncm' => $product['ncm'] ?? null, 'status' => 'active',
        'featured' => empty($product['featured']) ? 0 : 1, 'attributes_json' => json_encode($product['attributes'] ?? [], JSON_UNESCAPED_UNICODE),
        'size_chart_json' => json_encode($product['size_chart'] ?? [], JSON_UNESCAPED_UNICODE), 'size_guide' => $product['size_guide'] ?? 'auto',
    ]);
    foreach ((array)$product['categories'] as $name) {
        Db::run('INSERT INTO shop_product_categories (product_id, category_id) VALUES (:p, :c)', ['p' => $id, 'c' => $categories[$name]]);
    }
    demoPhotos($id, $product, $image);
    foreach ($product['variants'] as $i => $variant) {
        Db::insert('shop_variants', [
            'product_id' => $id, 'sku' => $variant['sku'], 'options_json' => json_encode($variant['options'] ?? new stdClass(), JSON_UNESCAPED_UNICODE),
            'price' => $variant['price'], 'compare_at' => $variant['compare_at'] ?? null, 'stock' => $variant['stock'], 'position' => $i,
        ] + ($product['package'] ?? []));
    }
}

function demoPhotos(int $id, array $product, callable $image): void
{
    foreach (array_keys($product['images']) as $i => $key) {
        // Chave de texto liga a foto a um valor de variação, como a cor.
        Db::insert('shop_product_images', ['product_id' => $id, 'path' => $image($product['images'][$key]), 'alt' => $product['name'], 'position' => $i, 'option_value' => is_string($key) ? $key : null]);
    }
}

function loadDemo(array $demo, string $folder, string $root): int
{
    $image = demoImage($folder, $root);
    return Db::transaction(static function () use ($demo, $image): int {
        $categories = [];
        foreach ($demo['categories'] as $i => $category) {
            // Uma loja que nasceu com um modelo já pode ter a categoria, ainda sem foto.
            if ($here = (int)Db::value('SELECT id FROM shop_categories WHERE name=:n AND parent_id IS NULL', ['n' => $category['name']])) {
                $categories[$category['name']] = $here;
                if (isset($category['image'])) {
                    Db::run('UPDATE shop_categories SET image=:i WHERE id=:id AND image IS NULL', ['i' => $image($category['image']), 'id' => $here]);
                }
                continue;
            }
            $categories[$category['name']] = Db::insert('shop_categories', [
                'name' => $category['name'], 'slug' => Catalog::uniqueSlug('shop_categories', $category['name']), 'position' => $i,
                'description' => $category['description'] ?? null, 'image' => isset($category['image']) ? $image($category['image']) : null,
                'parent_id' => isset($category['parent']) ? $categories[$category['parent']] : null,
            ]);
        }
        foreach (array_reverse($demo['products']) as $product) {
            demoProduct($product, $categories, $image);
        }
        foreach ($demo['slides'] ?? [] as $i => $slide) {
            demoSlide($slide, $i, $image);
        }
        foreach ($demo['rates'] ?? [] as $i => $rate) {
            Db::insert('shop_shipping_rates', $rate + ['position' => $i]);
        }
        foreach ($demo['coupons'] ?? [] as $coupon) {
            Db::insert('shop_coupons', $coupon);
        }
        foreach ($demo['posts'] ?? [] as $i => $post) {
            $uri = str_slug($post['title']);
            if (!Db::value('SELECT 1 FROM posts WHERE uri=:u', ['u' => $uri])) {
                $id = Db::insert('posts', ['title' => $post['title'], 'subtitle' => $post['subtitle'], 'uri' => $uri, 'content' => $post['content'], 'cover' => $image($post['image']), 'status' => 'post', 'post_at' => date('Y-m-d H:i:s', time() - 60 - $i * 86400)]);
                Contents::save('post', $id, [Sites::main()->id]);
            }
        }
        // A página de exemplo só entra enquanto ninguém editou a da loja.
        if (isset($demo['home']) && !HomePage::draft() && !array_filter(HomePage::versions(), static fn(object $version): bool => $version->author !== null)) {
            HomePage::begin(array_map(static function (array $section) use ($categories): array {
                if (str_starts_with((string)($section['source'] ?? ''), 'category:')) {
                    $section['source'] = 'category:' . $categories[substr($section['source'], 9)];
                }
                return $section;
            }, $demo['home']), 'Página da demonstração');
        }
        return count($demo['products']);
    });
}

/** Põe na loja um banner da demonstração. */
function demoSlide(array $slide, int $i, callable $image): void
{
    $id = Db::insert('slides', ['cover' => $image($slide['image']), 'cover_mobile' => isset($slide['image_mobile']) ? $image($slide['image_mobile']) : null, 'status' => 'post', 'sort_order' => $i + 1] + array_diff_key($slide, ['image' => 1, 'image_mobile' => 1]));
    Contents::save('slide', $id, [Sites::main()->id]);
}

/** @return array{0:int,1:int} produtos com imagem trocada e produtos criados */
function renewDemo(array $demo, string $folder, string $root): array
{
    $image = demoImage($folder, $root);
    $result = Db::transaction(static function () use ($demo, $image): array {
        $categories = [];
        foreach ($demo['categories'] as $category) {
            $row = Db::one('SELECT id, image FROM shop_categories WHERE name=:n', ['n' => $category['name']]);
            if (!$row) {
                continue;
            }
            $categories[$category['name']] = (int)$row->id;
            if (isset($category['image']) && str_starts_with((string)$row->image, 'images/demo/')) {
                Db::run('UPDATE shop_categories SET image=:i WHERE id=:id', ['i' => $image($category['image']), 'id' => $row->id]);
            }
        }
        $updated = $created = 0;
        foreach (array_reverse($demo['products']) as $product) {
            $id = (int)Db::value('SELECT product_id FROM shop_variants WHERE sku=:s', ['s' => $product['variants'][0]['sku']]);
            if (!$id) {
                // Quem apagou ou renomeou uma categoria da demonstração não recebe os produtos novos dela.
                if (!array_diff((array)$product['categories'], array_keys($categories))) {
                    demoProduct($product, $categories, $image);
                    $created++;
                }
                continue;
            }
            // Só troca quando todas as fotos ainda são as da demonstração.
            if (Db::value("SELECT 1 FROM shop_product_images WHERE product_id=:p AND path NOT LIKE 'images/demo/%'", ['p' => $id])) {
                continue;
            }
            Db::run('DELETE FROM shop_product_images WHERE product_id=:p', ['p' => $id]);
            demoPhotos($id, $product, $image);
            $updated++;
        }
        // Banner novo só entra em loja que ainda mostra algum da demonstração.
        $showing = (bool)Db::value("SELECT 1 FROM slides WHERE cover LIKE 'images/demo/%' LIMIT 1");
        foreach ($demo['slides'] ?? [] as $i => $slide) {
            if ($showing && !Db::value('SELECT 1 FROM slides WHERE uri=:u', ['u' => $slide['uri']])) {
                demoSlide($slide, $i, $image);
                continue;
            }
            Db::run("UPDATE slides SET cover=:c, cover_mobile=COALESCE(cover_mobile, :m) WHERE uri=:u AND cover LIKE 'images/demo/%'", ['c' => $image($slide['image']), 'm' => isset($slide['image_mobile']) ? $image($slide['image_mobile']) : null, 'u' => $slide['uri']]);
        }
        // Chamadas salvas no painel com as imagens antigas do tema passam para o formato novo.
        Db::run("UPDATE site_settings SET value=REGEXP_REPLACE(value, '(brand/[a-z0-9-]+/[a-z0-9-]+)[.]jpg', '\\\\1.webp') WHERE name IN ('site.banners', 'site.newsletter_image')");
        return [$updated, $created];
    });
    (new \Source\Support\Thumb())->flush();
    return $result;
}
