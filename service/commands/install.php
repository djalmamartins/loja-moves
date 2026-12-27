<?php

declare(strict_types=1);

/**
 * Prepara uma loja nova: banco, identidade do perfil, páginas legais e administrador.
 *
 *   php service/commands/install.php --email=voce@loja.com --cpf=00000000000 [--nome="Nome Sobrenome"] [--demo]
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
use Source\Services\Shop\Store;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$options = getopt('', ['email:', 'cpf:', 'nome:', 'demo']);

$brand = Store::profile('brand');
if (!Db::value('SELECT site_name FROM settings LIMIT 1')) {
    Db::run('UPDATE settings SET ' . implode(', ', array_map(static fn(string $c): string => "{$c}=:{$c}", array_keys($brand['site']))), $brand['site']);
    fwrite(STDOUT, "Identidade aplicada: {$brand['name']}\n");
}

foreach (Store::profile('pages', []) as $uri => [$title, $html]) {
    if (!Db::value('SELECT 1 FROM pages WHERE uri=:u', ['u' => $uri])) {
        Db::insert('pages', ['title' => $title, 'uri' => $uri, 'content' => $html, 'status' => 'post']);
    }
}
if (!Db::value('SELECT 1 FROM faq_channels LIMIT 1')) {
    $channel = Db::insert('faq_channels', ['channel' => 'Ajuda da loja', 'description' => 'Dúvidas frequentes']);
    foreach (Store::profile('faq', []) as $i => [$question, $answer]) {
        Db::insert('faq_questions', ['channel_id' => $channel, 'question' => $question, 'response' => $answer, 'order_by' => $i + 1]);
    }
}

if (isset($options['demo'])) {
    $folder = "{$root}/database/demo/" . Store::slug();
    if (!is_file("{$folder}/catalog.php")) {
        fwrite(STDERR, "Este perfil não tem catálogo de demonstração.\n");
        exit(1);
    }
    if (Db::value('SELECT 1 FROM shop_products LIMIT 1')) {
        fwrite(STDOUT, "A loja já tem produtos; o catálogo de demonstração não foi carregado.\n");
    } else {
        $count = loadDemo(require "{$folder}/catalog.php", $folder, $root);
        fwrite(STDOUT, "Catálogo de demonstração: {$count} produtos.\n");
    }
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

function loadDemo(array $demo, string $folder, string $root): int
{
    $target = "{$root}/" . CONF_UPLOAD_DIR . '/images/demo';
    if (!is_dir($target)) {
        mkdir($target, 0775, true);
    }
    $image = static function (string $file) use ($folder, $target): string {
        copy("{$folder}/images/{$file}", "{$target}/{$file}");
        return "images/demo/{$file}";
    };
    return Db::transaction(static function () use ($demo, $image): int {
        $categories = [];
        foreach ($demo['categories'] as $i => $category) {
            $categories[$category['name']] = Db::insert('shop_categories', [
                'name' => $category['name'], 'slug' => Catalog::uniqueSlug('shop_categories', $category['name']), 'position' => $i,
                'description' => $category['description'] ?? null, 'image' => isset($category['image']) ? $image($category['image']) : null,
            ]);
        }
        foreach (array_reverse($demo['products']) as $product) {
            $id = Db::insert('shop_products', [
                'name' => $product['name'], 'slug' => Catalog::uniqueSlug('shop_products', $product['name']), 'subtitle' => $product['subtitle'] ?? null,
                'description' => $product['description'], 'brand' => $product['brand'] ?? null, 'ncm' => $product['ncm'] ?? null, 'status' => 'active',
                'featured' => empty($product['featured']) ? 0 : 1, 'attributes_json' => json_encode($product['attributes'] ?? [], JSON_UNESCAPED_UNICODE),
                'size_chart_json' => json_encode($product['size_chart'] ?? [], JSON_UNESCAPED_UNICODE),
            ]);
            foreach ((array)$product['categories'] as $name) {
                Db::run('INSERT INTO shop_product_categories (product_id, category_id) VALUES (:p, :c)', ['p' => $id, 'c' => $categories[$name]]);
            }
            foreach (array_keys($product['images']) as $i => $key) {
                // Chave de texto liga a foto a um valor de variação, como a cor.
                Db::insert('shop_product_images', ['product_id' => $id, 'path' => $image($product['images'][$key]), 'alt' => $product['name'], 'position' => $i, 'option_value' => is_string($key) ? $key : null]);
            }
            foreach ($product['variants'] as $i => $variant) {
                Db::insert('shop_variants', [
                    'product_id' => $id, 'sku' => $variant['sku'], 'options_json' => json_encode($variant['options'] ?? new stdClass(), JSON_UNESCAPED_UNICODE),
                    'price' => $variant['price'], 'compare_at' => $variant['compare_at'] ?? null, 'stock' => $variant['stock'], 'position' => $i,
                ] + ($product['package'] ?? []));
            }
        }
        foreach ($demo['slides'] ?? [] as $slide) {
            Db::insert('slides', ['cover' => $image($slide['image']), 'status' => 'post'] + array_diff_key($slide, ['image' => 1]));
        }
        foreach ($demo['rates'] ?? [] as $i => $rate) {
            Db::insert('shop_shipping_rates', $rate + ['position' => $i]);
        }
        foreach ($demo['coupons'] ?? [] as $coupon) {
            Db::insert('shop_coupons', $coupon);
        }
        return count($demo['products']);
    });
}
