<?php

/** Catálogo de demonstração. Preços, estoques e estampas são ilustrativos. */
$grade = static function (string $prefix, array $colors, array $sizes, string $price, ?string $compare = null, int $stock = 12): array {
    $variants = [];
    foreach ($colors as $code => $color) {
        foreach ($sizes as $i => $size) {
            $variants[] = [
                'sku' => "{$prefix}-{$code}-{$size}", 'options' => ['Cor' => $color, 'Tamanho' => $size], 'price' => $price, 'compare_at' => $compare,
                // Estoques variados para a demonstração mostrar últimas unidades e esgotado.
                'stock' => max(0, $stock - $i * 3),
            ];
        }
    }
    return $variants;
};
$teeChart = [['Tamanho', 'Largura', 'Comprimento', 'Manga'], ['P', '52 cm', '70 cm', '21 cm'], ['M', '55 cm', '73 cm', '22 cm'], ['G', '58 cm', '76 cm', '23 cm'], ['GG', '61 cm', '79 cm', '24 cm']];
$teeInfo = ['material' => '100% algodão, 180 g/m²', 'modelagem' => 'Regular', 'genero' => 'Unissex', 'cuidados' => 'Lavar do avesso em água fria. Não usar secadora.'];
$teePackage = ['weight_g' => 260, 'length_cm' => 28, 'width_cm' => 22, 'height_cm' => 3];
$capPackage = ['weight_g' => 180, 'length_cm' => 26, 'width_cm' => 20, 'height_cm' => 13];
$sizes = ['P', 'M', 'G', 'GG'];

return [
    'categories' => [
        ['name' => 'Sneakers', 'image' => 'cat-sneakers.webp', 'description' => 'Cano alto, sola reta e cadarço de sobra.'],
        ['name' => 'Roupas', 'image' => 'cat-roupas.webp', 'description' => 'Camisetas e moletons para a rua e para a pista.'],
        ['name' => 'Acessórios', 'image' => 'cat-acessorios.webp'],
        ['name' => 'Skate', 'image' => 'cat-skate.webp'],
    ],
    'products' => [
        ['name' => 'Tênis Cano Alto LOJ', 'subtitle' => 'Lona e camurça, sola vulcanizada', 'brand' => 'LOJ', 'categories' => ['Sneakers'], 'featured' => true, 'ncm' => '64041900', 'attributes' => ['material' => 'Lona, camurça sintética e borracha', 'genero' => 'Unissex'], 'package' => ['weight_g' => 1100, 'length_cm' => 34, 'width_cm' => 22, 'height_cm' => 13],
            'description' => '<p>Biqueira reforçada, tornozelo firme e sola reta para sentir o shape.</p>', 'images' => ['Preto' => 'tenis-preto.webp', 'Roxo' => 'tenis-roxo.webp'], 'variants' => $grade('TEN-LOJ', ['PRE' => 'Preto', 'ROX' => 'Roxo'], ['38', '39', '40', '41', '42'], '289.90', '349.90', 14)],
        ['name' => 'Camiseta LOJ', 'subtitle' => 'O símbolo da tribo, grande no peito', 'brand' => 'LOJ', 'categories' => ['Roupas'], 'featured' => true, 'ncm' => '61091000', 'attributes' => $teeInfo, 'size_chart' => $teeChart, 'package' => $teePackage,
            'description' => '<p>A camiseta que carrega o símbolo. Gola reforçada, costura dupla e estampa em serigrafia que acompanha o tecido.</p>',
            'images' => ['Branco' => 'camiseta-loj-branca.webp', 'Preto' => 'camiseta-loj-preta.webp', 'Roxo' => 'camiseta-loj-roxa.webp'], 'variants' => $grade('CAM-LOJ', ['BRA' => 'Branco', 'PRE' => 'Preto', 'ROX' => 'Roxo'], $sizes, '89.90')],
        ['name' => 'Boné Aba Reta LOJ', 'subtitle' => 'Bordado em relevo, ajuste snapback', 'brand' => 'LOJ', 'categories' => ['Acessórios'], 'featured' => true, 'ncm' => '65050090', 'attributes' => ['material' => '100% poliéster', 'genero' => 'Unissex'], 'package' => $capPackage,
            'description' => '<p>Copa estruturada em sarja crua com o símbolo bordado em roxo.</p>', 'images' => ['bone-aba-reta.webp'], 'variants' => [['sku' => 'BON-RETA-CRU', 'options' => ['Cor' => 'Cru', 'Tamanho' => 'Único'], 'price' => '99.90', 'stock' => 15]]],
        ['name' => 'Shape LOJ 8.0', 'subtitle' => 'Marfim, 7 lâminas', 'brand' => 'LOJ', 'categories' => ['Skate'], 'featured' => true, 'ncm' => '95067000', 'attributes' => ['material' => 'Marfim, 7 lâminas'], 'package' => ['weight_g' => 1300, 'length_cm' => 83, 'width_cm' => 22, 'height_cm' => 6],
            'description' => '<p>Shape de 8 polegadas com concave médio. Lixa não acompanha.</p>', 'images' => ['shape.webp'], 'variants' => [['sku' => 'SHA-LOJ-80', 'options' => [], 'price' => '159.90', 'compare_at' => '189.90', 'stock' => 7]]],
        ['name' => 'Moletom Canguru LOJ', 'subtitle' => 'Capuz forrado e bolso canguru', 'brand' => 'LOJ', 'categories' => ['Roupas'], 'featured' => true, 'ncm' => '61102000', 'attributes' => ['material' => '80% algodão, 20% poliéster', 'modelagem' => 'Regular', 'genero' => 'Unissex', 'cuidados' => 'Lavar do avesso em água fria.'], 'size_chart' => [['Tamanho', 'Largura', 'Comprimento'], ['P', '56 cm', '68 cm'], ['M', '59 cm', '71 cm'], ['G', '62 cm', '74 cm'], ['GG', '65 cm', '77 cm']], 'package' => ['weight_g' => 750, 'length_cm' => 35, 'width_cm' => 28, 'height_cm' => 9],
            'description' => '<p>Flanelado por dentro, com cordão amarelo e punhos firmes.</p>', 'images' => ['Preto' => 'moletom-preto.webp', 'Roxo' => 'moletom-roxo.webp'], 'variants' => $grade('MOL-LOJ', ['PRE' => 'Preto', 'ROX' => 'Roxo'], $sizes, '199.90', '229.90', 8)],
        ['name' => 'Tênis Baixo LOJ', 'subtitle' => 'Couro branco, sola reta', 'brand' => 'LOJ', 'categories' => ['Sneakers'], 'ncm' => '64039990', 'attributes' => ['material' => 'Couro e borracha', 'genero' => 'Unissex'], 'package' => ['weight_g' => 950, 'length_cm' => 34, 'width_cm' => 22, 'height_cm' => 12],
            'description' => '<p>Todo branco, com o símbolo na lateral e biqueira furada para respirar.</p>', 'images' => ['tenis-baixo.webp'], 'variants' => $grade('TEN-BAI', ['BRA' => 'Branco'], ['37', '38', '39', '40', '41', '42'], '259.90', null, 16)],
        ['name' => 'Skate Completo LOJ 8.0', 'subtitle' => 'Montado, pronto para a pista', 'brand' => 'LOJ', 'categories' => ['Skate'], 'ncm' => '95067000', 'attributes' => ['material' => 'Shape de marfim, truck de alumínio, rodas de 53 mm'], 'package' => ['weight_g' => 3100, 'length_cm' => 83, 'width_cm' => 24, 'height_cm' => 16],
            'description' => '<p>Shape Tribo de 8 polegadas com lixa, trucks, rodas e rolamentos já montados.</p>', 'images' => ['skate-completo.webp'], 'variants' => [['sku' => 'SKA-LOJ-80', 'options' => [], 'price' => '449.90', 'stock' => 6]]],
        ['name' => 'Mochila Urbana LOJ', 'subtitle' => 'Camuflada, com dois bolsos frontais', 'brand' => 'LOJ', 'categories' => ['Acessórios'], 'ncm' => '42029200', 'attributes' => ['material' => 'Poliéster 600D'], 'package' => ['weight_g' => 620, 'length_cm' => 42, 'width_cm' => 30, 'height_cm' => 10],
            'description' => '<p>Cabe a troca de roupa, o caderno e a lixa.</p>', 'images' => ['mochila.webp'], 'variants' => [['sku' => 'MOC-LOJ', 'options' => [], 'price' => '229.90', 'stock' => 12]]],
        ['name' => 'Camiseta Tribo', 'subtitle' => 'A assinatura da loja no peito', 'brand' => 'LOJ', 'categories' => ['Roupas'], 'ncm' => '61091000', 'attributes' => $teeInfo, 'size_chart' => $teeChart, 'package' => $teePackage,
            'description' => '<p>A assinatura em roxo e amarelo sobre algodão de 180 gramas.</p>', 'images' => ['Preto' => 'camiseta-tribo-preta.webp', 'Branco' => 'camiseta-tribo-branca.webp'], 'variants' => $grade('CAM-TRI', ['PRE' => 'Preto', 'BRA' => 'Branco'], $sizes, '79.90', '99.90', 9)],
        ['name' => 'Truck LOJ 139', 'subtitle' => 'Par, para shape de 8 polegadas', 'brand' => 'LOJ', 'categories' => ['Skate'], 'ncm' => '95067000', 'attributes' => ['material' => 'Alumínio fundido e aço'], 'package' => ['weight_g' => 760, 'length_cm' => 24, 'width_cm' => 16, 'height_cm' => 8],
            'description' => '<p>Base prateada, travessão preto e amortecedor amarelo. Vendido em par, com parafusos.</p>', 'images' => ['truck.webp'], 'variants' => [['sku' => 'TRU-LOJ-139', 'options' => [], 'price' => '299.90', 'stock' => 9]]],
        ['name' => 'Camiseta Raio', 'subtitle' => 'Estampa frontal em amarelo', 'brand' => 'LOJ', 'categories' => ['Roupas'], 'ncm' => '61091000', 'attributes' => $teeInfo, 'size_chart' => $teeChart, 'package' => $teePackage,
            'description' => '<p>Um raio só, do peito à barra.</p>', 'images' => ['camiseta-raio.webp'], 'variants' => $grade('CAM-RAI', ['ROX' => 'Roxo'], $sizes, '89.90', null, 6)],
        ['name' => 'Camiseta Oversized Asfalto', 'subtitle' => 'Caimento largo, malha de 240 g/m²', 'brand' => 'Asfalto', 'categories' => ['Roupas'], 'ncm' => '61091000', 'attributes' => ['material' => '100% algodão, 240 g/m²', 'modelagem' => 'Oversized'] + $teeInfo, 'size_chart' => [['Tamanho', 'Largura', 'Comprimento'], ['P', '60 cm', '72 cm'], ['M', '63 cm', '75 cm'], ['G', '66 cm', '78 cm'], ['GG', '69 cm', '81 cm']], 'package' => ['weight_g' => 340] + $teePackage,
            'description' => '<p>Ombro caído, manga larga e malha encorpada. Se você gosta de caimento reto, peça um tamanho abaixo.</p>', 'images' => ['oversized-asfalto.webp'], 'variants' => $grade('OVS-ASF', ['CIN' => 'Cinza'], $sizes, '119.90')],
        ['name' => 'Boné Aba Curva LOJ', 'subtitle' => 'Copa baixa e fivela de metal', 'brand' => 'LOJ', 'categories' => ['Acessórios'], 'ncm' => '65050090', 'attributes' => ['material' => '100% algodão', 'genero' => 'Unissex'], 'package' => $capPackage,
            'description' => '<p>Lavado, leve e já no jeito de usar.</p>', 'images' => ['bone-aba-curva.webp'], 'variants' => [['sku' => 'BON-CURVA-PRE', 'options' => ['Cor' => 'Preto', 'Tamanho' => 'Único'], 'price' => '79.90', 'stock' => 2]]],
        ['name' => 'Gorro Dobrado', 'subtitle' => 'Tricô canelado', 'brand' => 'LOJ', 'categories' => ['Acessórios'], 'ncm' => '65050090', 'attributes' => ['material' => '100% acrílico', 'genero' => 'Unissex'], 'package' => ['weight_g' => 110, 'length_cm' => 22, 'width_cm' => 18, 'height_cm' => 4],
            'description' => '<p>Barra dobrada com o símbolo bordado.</p>', 'images' => ['gorro.webp'], 'variants' => [['sku' => 'GOR-AMA', 'options' => ['Cor' => 'Amarelo', 'Tamanho' => 'Único'], 'price' => '59.90', 'stock' => 0]]],
        ['name' => 'Meia Cano Alto Listrada', 'subtitle' => 'Par, solado reforçado', 'brand' => 'LOJ', 'categories' => ['Acessórios'], 'ncm' => '61159500', 'attributes' => ['material' => 'Algodão, poliamida e elastano'], 'package' => ['weight_g' => 90, 'length_cm' => 22, 'width_cm' => 12, 'height_cm' => 3],
            'description' => '<p>Duas listras roxas e calcanhar atoalhado.</p>', 'images' => ['meia.webp'], 'variants' => [['sku' => 'MEI-LIS-BRA', 'options' => ['Cor' => 'Branco', 'Tamanho' => 'Único'], 'price' => '34.90', 'stock' => 40]]],
    ],
    'slides' => [
        ['title' => 'Tribo / que vive / o real', 'subtitle' => 'Mais que uma loja, um estilo de vida. Skate, sneakers, roupas e acessórios para quem faz parte da tribo.', 'button' => 'Ver produtos', 'link' => '/loja', 'uri' => 'tribo-que-vive-o-real', 'content' => '', 'position' => 'left', 'image' => 'slide-1.webp', 'image_mobile' => 'slide-1-celular.webp'],
        ['title' => 'Do asfalto / para a / pista', 'subtitle' => 'Moletom, tênis e tudo o que aguenta a sessão da noite.', 'button' => 'Ver roupas', 'link' => '/categoria/roupas', 'uri' => 'do-asfalto-para-a-pista', 'content' => '', 'position' => 'left', 'image' => 'slide-2.webp', 'image_mobile' => 'slide-2-celular.webp'],
    ],
    'rates' => [
        ['name' => 'Entrega econômica', 'states' => 'SP,RJ,MG,ES,PR,SC,RS', 'price' => '18.90', 'price_per_kg' => '3.50', 'days' => 6],
        ['name' => 'Entrega econômica', 'states' => 'DF,GO,MT,MS,BA,SE,AL,PE,PB,RN,CE,PI,MA,TO,PA,AP,AM,RR,RO,AC', 'price' => '29.90', 'price_per_kg' => '6.00', 'days' => 10],
        ['name' => 'Entrega rápida', 'states' => null, 'price' => '39.90', 'price_per_kg' => '9.00', 'days' => 3],
    ],
    'coupons' => [['code' => 'TRIBO10', 'type' => 'percent', 'value' => '10.00', 'min_subtotal' => '100.00', 'max_per_customer' => 1]],
];
