<?php

/** Catálogo de exemplo do layout Moda e acessórios. Produtos e preços fictícios; as fotos são modelos 3D feitos para a Moveshop. */
$sizes = ['P', 'M', 'G', 'GG'];
$grade = static function (string $prefix, array $colors, array $sizes, string $price, ?string $compare = null, int $stock = 6): array {
    $variants = [];
    foreach ($colors as $code => $color) {
        foreach ($sizes as $size) {
            $variants[] = ['sku' => "{$prefix}-{$code}-" . ($size === 'Único' ? 'U' : $size), 'options' => ['Cor' => $color, 'Tamanho' => $size], 'price' => $price, 'compare_at' => $compare, 'stock' => $stock];
        }
    }
    return $variants;
};
$one = static fn(string $sku, string $price, ?string $compare = null, int $stock = 10): array => [['sku' => $sku, 'options' => [], 'price' => $price, 'compare_at' => $compare, 'stock' => $stock]];
$clothes = ['weight_g' => 450, 'length_cm' => 32, 'width_cm' => 26, 'height_cm' => 5];
$bag = ['weight_g' => 900, 'length_cm' => 32, 'width_cm' => 24, 'height_cm' => 14];
$small = ['weight_g' => 160, 'length_cm' => 18, 'width_cm' => 13, 'height_cm' => 6];
$chart = [['Tamanho', 'Busto', 'Cintura', 'Comprimento'], ['P', '86 cm', '68 cm', '118 cm'], ['M', '92 cm', '74 cm', '120 cm'], ['G', '98 cm', '80 cm', '122 cm'], ['GG', '106 cm', '88 cm', '124 cm']];

return [
    'categories' => [
        ['name' => 'Vestidos', 'image' => 'cat-vestido-poa.webp', 'description' => 'Longos e midi, em tecidos que respiram.'],
        ['name' => 'Saias e blusas', 'image' => 'cat-saia-areia.webp'],
        ['name' => 'Bolsas', 'image' => 'cat-bolsa-vinho.webp'],
        ['name' => 'Acessórios', 'image' => 'cat-chapeu.webp'],
    ],
    'products' => [
        ['name' => 'Vestido Serena', 'subtitle' => 'Midi de alças, com laço na cintura', 'brand' => 'Alinhavo', 'categories' => ['Vestidos'], 'featured' => true, 'ncm' => '62044400', 'attributes' => ['material' => '70% viscose, 30% linho', 'caimento' => 'Ajustado em cima, solto na saia', 'cuidados' => 'Lavar à mão e secar na sombra'], 'size_chart' => $chart, 'size_guide' => 'body', 'package' => $clothes,
            'description' => '<p>Decote em V, alças que regulam e uma saia que abre ao andar. O laço marca a cintura sem apertar.</p>', 'images' => ['Vinho' => 'vestido-vinho.webp', 'Marinho' => 'vestido-poa.webp'], 'variants' => $grade('VES-SER', ['VIN' => 'Vinho', 'MAR' => 'Marinho'], $sizes, '389.90')],
        ['name' => 'Bolsa Marcela', 'subtitle' => 'Couro com fecho dourado', 'brand' => 'Alinhavo', 'categories' => ['Bolsas'], 'featured' => true, 'ncm' => '42022100', 'attributes' => ['material' => 'Couro bovino e forro de algodão', 'medidas' => '26 x 18 x 9 cm'], 'package' => $bag,
            'description' => '<p>Firme, com aba e fecho de girar. Cabe o celular, a carteira, os óculos e um livro fino.</p>', 'images' => ['Caramelo' => 'bolsa-caramelo.webp', 'Vinho' => 'bolsa-vinho.webp'], 'variants' => $grade('BOL-MAR', ['CAR' => 'Caramelo', 'VIN' => 'Vinho'], ['Único'], '459.90', '549.90', 8)],
        ['name' => 'Saia plissada Vento', 'subtitle' => 'Cós alto e prega fina', 'brand' => 'Alinhavo', 'categories' => ['Saias e blusas'], 'featured' => true, 'ncm' => '62045300', 'attributes' => ['material' => '100% poliéster', 'caimento' => 'Solto', 'cuidados' => 'Não torcer, para manter as pregas'], 'package' => $clothes,
            'description' => '<p>As pregas não saem na lavagem. Vai com tênis de dia e com sandália à noite.</p>', 'images' => ['Verde' => 'saia-verde.webp', 'Areia' => 'saia-areia.webp'], 'variants' => $grade('SAI-VEN', ['VER' => 'Verde', 'ARE' => 'Areia'], $sizes, '249.90')],
        ['name' => 'Chapéu Praia Grande', 'subtitle' => 'Palha com fita', 'brand' => 'Alinhavo', 'categories' => ['Acessórios'], 'featured' => true, 'ncm' => '65040090', 'attributes' => ['material' => 'Palha natural e fita de gorgorão'], 'package' => $bag,
            'description' => '<p>Aba de oito centímetros, que faz sombra no rosto inteiro.</p>', 'images' => ['chapeu.webp'], 'variants' => $one('CHA-PRA', '159.90')],
        ['name' => 'Blusa canelada Nina', 'subtitle' => 'Tricô leve, decote V', 'brand' => 'Alinhavo', 'categories' => ['Saias e blusas'], 'featured' => true, 'ncm' => '61102000', 'attributes' => ['material' => '95% algodão, 5% elastano', 'caimento' => 'Reto'], 'package' => $clothes,
            'description' => '<p>Malha canelada que acompanha o corpo e não marca.</p>', 'images' => ['Cru' => 'blusa-crua.webp', 'Preto' => 'blusa-preta.webp', 'Azul' => 'blusa-azul.webp'], 'variants' => $grade('BLU-NIN', ['CRU' => 'Cru', 'PRE' => 'Preto', 'AZU' => 'Azul'], $sizes, '139.90')],
        ['name' => 'Óculos Tarde', 'subtitle' => 'Armação de acetato', 'brand' => 'Alinhavo', 'categories' => ['Acessórios'], 'ncm' => '90041000', 'attributes' => ['material' => 'Acetato e lente com proteção UV400'], 'package' => $small,
            'description' => '<p>Armação larga e lente marrom. Vem com estojo.</p>', 'images' => ['oculos.webp'], 'variants' => $one('OCU-TAR', '229.90')],
        ['name' => 'Lenço Quintal', 'subtitle' => 'Estampa floral, 90 x 90 cm', 'brand' => 'Alinhavo', 'categories' => ['Acessórios'], 'ncm' => '62149010', 'attributes' => ['material' => '100% viscose', 'medidas' => '90 x 90 cm'], 'package' => $small,
            'description' => '<p>No pescoço, no cabelo ou na alça da bolsa.</p>', 'images' => ['lenco.webp'], 'variants' => $one('LEN-QUI', '89.90', '119.90')],
        ['name' => 'Argola Sol', 'subtitle' => 'Banho de ouro, 4 cm', 'brand' => 'Alinhavo', 'categories' => ['Acessórios'], 'ncm' => '71171900', 'attributes' => ['material' => 'Latão com banho de ouro', 'medidas' => '4 cm de diâmetro'], 'package' => $small,
            'description' => '<p>Leve, oca por dentro. O par pesa oito gramas.</p>', 'images' => ['argola.webp'], 'variants' => $one('ARG-SOL', '79.90')],
        ['name' => 'Colar Medalha', 'subtitle' => 'Corrente de 45 cm com pedra', 'brand' => 'Alinhavo', 'categories' => ['Acessórios'], 'ncm' => '71171900', 'attributes' => ['material' => 'Latão com banho de ouro e zircônia', 'medidas' => 'Corrente de 45 cm'], 'package' => $small,
            'description' => '<p>Medalha lisa com uma pedra vinho no centro.</p>', 'images' => ['colar.webp'], 'variants' => $one('COL-MED', '119.90')],
        ['name' => 'Vestido Serena poá', 'subtitle' => 'Midi de alças em poá', 'brand' => 'Alinhavo', 'categories' => ['Vestidos'], 'ncm' => '62044400', 'attributes' => ['material' => '100% viscose', 'caimento' => 'Ajustado em cima, solto na saia'], 'size_chart' => $chart, 'size_guide' => 'body', 'package' => $clothes,
            'description' => '<p>O mesmo corte do Serena, em viscose estampada.</p>', 'images' => ['vestido-poa.webp'], 'variants' => $grade('VES-POA', ['MAR' => 'Marinho'], $sizes, '389.90', null, 0)],
    ],
    'slides' => [
        ['title' => 'Verão / sem pressa', 'subtitle' => 'Chapéu, bolsa e óculos para os dias longos.', 'button' => 'Ver acessórios', 'link' => '/categoria/acessorios', 'uri' => 'verao-sem-pressa', 'content' => '', 'position' => 'left', 'image' => 'slide-1.webp', 'image_mobile' => 'slide-1-celular.webp'],
        ['title' => 'Peças que / se combinam', 'subtitle' => 'Três cores, muitas combinações.', 'button' => 'Ver a coleção', 'link' => '/loja', 'uri' => 'pecas-que-se-combinam', 'content' => '', 'position' => 'left', 'image' => 'slide-2.webp', 'image_mobile' => 'slide-2-celular.webp'],
    ],
    'rates' => [['name' => 'Entrega econômica', 'states' => null, 'price' => '18.90', 'price_per_kg' => '3.50', 'days' => 7], ['name' => 'Entrega rápida', 'states' => null, 'price' => '36.90', 'price_per_kg' => '9.00', 'days' => 3]],
];
