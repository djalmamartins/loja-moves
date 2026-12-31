<?php

/**
 * Catálogo de demonstração. As fotos são das peças da Tribo; preços, tamanhos, estoques, medidas e descrições são exemplos.
 * Composição, código fiscal e outras características ficam de fora até a loja informar.
 *
 * Quem já tem a loja com o catálogo anterior troca por este com service/commands/trocar-demo.php.
 */
$grade = static function (string $prefix, array $colors, array $sizes, string $price, ?string $compare = null, int $stock = 12): array {
    $variants = [];
    foreach ($colors as $code => $color) {
        foreach ($sizes as $i => $size) {
            $variants[] = [
                'sku' => "{$prefix}-{$code}-" . ($size === 'Único' ? 'U' : $size), 'options' => ['Cor' => $color, 'Tamanho' => $size], 'price' => $price, 'compare_at' => $compare,
                // Estoques variados para a demonstração mostrar últimas unidades e esgotado.
                'stock' => max(0, $stock - $i * 3),
            ];
        }
    }
    return $variants;
};
$single = static fn(string $sku, string $price, int $stock, ?string $compare = null): array => [['sku' => $sku, 'options' => [], 'price' => $price, 'compare_at' => $compare, 'stock' => $stock]];
$sizes = ['P', 'M', 'G', 'GG'];
$feet = ['37', '38', '39', '40', '41', '42', '43'];
$tee = ['categories' => ['Camisetas'], 'size_chart' => [['Tamanho', 'Largura', 'Comprimento', 'Manga'], ['P', '52 cm', '70 cm', '21 cm'], ['M', '55 cm', '73 cm', '22 cm'], ['G', '58 cm', '76 cm', '23 cm'], ['GG', '61 cm', '79 cm', '24 cm']], 'package' => ['weight_g' => 260, 'length_cm' => 28, 'width_cm' => 22, 'height_cm' => 3]];
$shorts = ['categories' => ['Regatas e shorts'], 'size_chart' => [['Tamanho', 'Cintura', 'Comprimento'], ['P', '36 cm', '48 cm'], ['M', '39 cm', '50 cm'], ['G', '42 cm', '52 cm'], ['GG', '45 cm', '54 cm']], 'package' => ['weight_g' => 240, 'length_cm' => 28, 'width_cm' => 22, 'height_cm' => 3]];
$cap = ['categories' => ['Bonés'], 'package' => ['weight_g' => 180, 'length_cm' => 26, 'width_cm' => 20, 'height_cm' => 13]];
$shoe = ['categories' => ['Tênis'], 'package' => ['weight_g' => 1000, 'length_cm' => 34, 'width_cm' => 22, 'height_cm' => 13]];
$board = ['categories' => ['Skate'], 'package' => ['weight_g' => 3100, 'length_cm' => 83, 'width_cm' => 24, 'height_cm' => 16]];

return [
    // As de dentro vêm depois da categoria que as contém.
    'categories' => [
        ['name' => 'Tênis', 'image' => 'tribo-cat-tenis.webp', 'description' => 'Cano alto e cano baixo nas cores da tribo.'],
        ['name' => 'Roupas', 'image' => 'tribo-cat-roupas.webp', 'description' => 'Camisetas, moletons, regatas e shorts para a rua e para a pista.'],
        ['name' => 'Acessórios', 'image' => 'tribo-cat-acessorios.webp', 'description' => 'Bonés, gorros e mochila para completar o rolê.'],
        ['name' => 'Skate', 'image' => 'tribo-cat-skate.webp', 'description' => 'Skates montados, com estampa no shape e na lixa.'],
        ['name' => 'Camisetas', 'parent' => 'Roupas'],
        ['name' => 'Moletons', 'parent' => 'Roupas'],
        ['name' => 'Regatas e shorts', 'parent' => 'Roupas'],
        ['name' => 'Bonés', 'parent' => 'Acessórios'],
        ['name' => 'Gorros', 'parent' => 'Acessórios'],
        ['name' => 'Mochilas', 'parent' => 'Acessórios'],
    ],
    'products' => [
        ['name' => 'Camiseta Grafite Tribo', 'subtitle' => 'O nome da tribo em letra de grafite', 'brand' => 'Tribo', 'featured' => true,
            'description' => '<p>O símbolo, a coroa e o nome da Tribo no peito, com respingos e tinta escorrendo.</p>', 'images' => ['Preto' => 'tribo-camiseta-grafite-preta.webp', 'Branco' => 'tribo-camiseta-grafite-branca.webp', 'Vermelho' => 'tribo-camiseta-grafite-vermelha.webp'], 'variants' => $grade('TR-CGR', ['PRE' => 'Preto', 'BRA' => 'Branco', 'VER' => 'Vermelho'], $sizes, '99.90', null, 12)] + $tee,
        ['name' => 'Moletom Canguru LOJ', 'subtitle' => 'Capuz, cordão e bolso canguru', 'brand' => 'Tribo', 'featured' => true, 'categories' => ['Moletons'], 'size_chart' => [['Tamanho', 'Largura', 'Comprimento'], ['P', '56 cm', '68 cm'], ['M', '59 cm', '71 cm'], ['G', '62 cm', '74 cm'], ['GG', '65 cm', '77 cm']], 'package' => ['weight_g' => 750, 'length_cm' => 35, 'width_cm' => 28, 'height_cm' => 9],
            'description' => '<p>O símbolo da Tribo grande no peito. No roxo, mangas e bolso têm partes em preto.</p>', 'images' => ['Roxo' => 'tribo-moletom-roxo.webp', 'Preto' => 'tribo-moletom-preto.webp', 'Branco' => 'tribo-moletom-branco.webp'], 'variants' => $grade('TR-MOL', ['ROX' => 'Roxo', 'PRE' => 'Preto', 'BRA' => 'Branco'], $sizes, '199.90', '229.90', 10)],
        ['name' => 'Tênis Cano Baixo', 'subtitle' => 'Duas cores, bico furado', 'brand' => 'Tribo', 'featured' => true,
            'description' => '<p>Cano baixo com recortes em duas cores e detalhe em cinza na lateral.</p>', 'images' => ['Roxo e branco' => 'tribo-tenis-baixo-roxo-branco.webp', 'Roxo e preto' => 'tribo-tenis-baixo-roxo-preto.webp', 'Preto e branco' => 'tribo-tenis-baixo-preto-branco.webp'], 'variants' => $grade('TR-TBX', ['RBR' => 'Roxo e branco', 'RPR' => 'Roxo e preto', 'PBR' => 'Preto e branco'], $feet, '259.90', null, 18)] + $shoe,
        ['name' => 'Skate Pincelada LOJ', 'subtitle' => 'Montado, com trucks e rodas', 'brand' => 'Tribo', 'featured' => true,
            'description' => '<p>Pinceladas em roxo e branco embaixo e o símbolo da Tribo também na lixa.</p>', 'images' => ['tribo-skate-pincelada.webp', 'tribo-skate-pincelada-estampa.webp', 'tribo-skate-pincelada-lixa.webp', 'tribo-skate-pincelada-perfil.webp'], 'variants' => $single('TR-SKP', '449.90', 6)] + $board,
        ['name' => 'Boné LOJ', 'subtitle' => 'O símbolo da Tribo na frente', 'brand' => 'Tribo', 'featured' => true,
            'description' => '<p>Aba curva e o símbolo da Tribo na frente, em três cores.</p>', 'images' => ['Roxo' => 'tribo-bone-roxo.webp', 'Preto' => 'tribo-bone-preto.webp', 'Branco' => 'tribo-bone-branco.webp'], 'variants' => $grade('TR-BON', ['ROX' => 'Roxo', 'PRE' => 'Preto', 'BRA' => 'Branco'], ['Único'], '89.90', null, 15)] + $cap,
        ['name' => 'Camiseta LOJ', 'subtitle' => 'O símbolo da Tribo no peito', 'brand' => 'Tribo',
            'description' => '<p>Só o símbolo, grande no peito. Direta, para usar com tudo.</p>', 'images' => ['Roxo' => 'tribo-camiseta-loj-roxa.webp', 'Preto' => 'tribo-camiseta-loj-preta.webp', 'Branco' => 'tribo-camiseta-loj-branca.webp'], 'variants' => $grade('TR-CLJ', ['ROX' => 'Roxo', 'PRE' => 'Preto', 'BRA' => 'Branco'], $sizes, '89.90', null, 12)] + $tee,
        ['name' => 'Camiseta Spray Tribo', 'subtitle' => 'Estampa na peça inteira', 'brand' => 'Tribo',
            'description' => '<p>Pinceladas, respingos e coroa por toda a camiseta, com o nome da Tribo no peito.</p>', 'images' => ['Amarelo' => 'tribo-camiseta-spray-amarela.webp', 'Roxo' => 'tribo-camiseta-spray-roxa.webp', 'Branco' => 'tribo-camiseta-spray-branca.webp'], 'variants' => $grade('TR-CSP', ['AMA' => 'Amarelo', 'ROX' => 'Roxo', 'BRA' => 'Branco'], $sizes, '119.90', '139.90', 12)] + $tee,
        ['name' => 'Tênis Cano Alto', 'subtitle' => 'Uma cor só, do cadarço à sola', 'brand' => 'Tribo',
            'description' => '<p>Cano alto de uma cor só, com recortes na lateral.</p>', 'images' => ['Roxo' => 'tribo-tenis-alto-roxo.webp', 'Preto' => 'tribo-tenis-alto-preto.webp'], 'variants' => $grade('TR-TAL', ['ROX' => 'Roxo', 'PRE' => 'Preto'], $feet, '289.90', null, 18)] + $shoe,
        ['name' => 'Boné Asfalto', 'subtitle' => 'Aba reta, detalhe na cor escolhida', 'brand' => 'Tribo',
            'description' => '<p>Preto, com a coroa e o nome Asfalto na frente. A cor escolhida aparece na borda da aba.</p>', 'images' => ['Laranja' => 'tribo-bone-asfalto-laranja.webp', 'Amarelo' => 'tribo-bone-asfalto-amarelo.webp', 'Roxo' => 'tribo-bone-asfalto-roxo.webp'], 'variants' => $grade('TR-BAS', ['LAR' => 'Laranja', 'AMA' => 'Amarelo', 'ROX' => 'Roxo'], ['Único'], '99.90', null, 12)] + $cap,
        ['name' => 'Skate Asfalto', 'subtitle' => 'Montado, com trucks e rodas', 'brand' => 'Tribo',
            'description' => '<p>A cidade, a coroa e o nome Asfalto embaixo. Pinceladas na cor escolhida, também na lixa.</p>', 'images' => ['Laranja' => 'tribo-skate-asfalto.webp', 'tribo-skate-asfalto-estampa.webp', 'tribo-skate-asfalto-lixa.webp', 'tribo-skate-asfalto-perfil.webp', 'Amarelo' => 'tribo-skate-asfalto-amarelo.webp', 'Roxo' => 'tribo-skate-asfalto-roxo.webp'], 'variants' => [['sku' => 'TR-SKA-LAR', 'options' => ['Cor' => 'Laranja'], 'price' => '469.90', 'stock' => 5], ['sku' => 'TR-SKA-AMA', 'options' => ['Cor' => 'Amarelo'], 'price' => '469.90', 'stock' => 4], ['sku' => 'TR-SKA-ROX', 'options' => ['Cor' => 'Roxo'], 'price' => '469.90', 'stock' => 4]]] + $board,
        ['name' => 'Shorts Skatista Tribo', 'subtitle' => 'Cordão na cintura', 'brand' => 'Tribo',
            'description' => '<p>O skatista em voo de um lado e o nome da Tribo do outro, sobre pinceladas em roxo.</p>', 'images' => ['tribo-shorts-skatista.webp'], 'variants' => $grade('TR-SSK', ['PRE' => 'Preto'], $sizes, '119.90', null, 9)] + $shorts,
        ['name' => 'Regata Skatista Tribo', 'subtitle' => 'Cava aberta, vivo roxo', 'brand' => 'Tribo', 'categories' => ['Regatas e shorts'], 'size_chart' => $tee['size_chart'], 'package' => $tee['package'],
            'description' => '<p>O nome da Tribo e o skatista em voo, em preto, branco e roxo. Faz par com o shorts.</p>', 'images' => ['tribo-regata.webp'], 'variants' => $grade('TR-REG', ['PRE' => 'Preto'], $sizes, '99.90', null, 9)],
        ['name' => 'Mochila Tribo', 'subtitle' => 'Bolso na frente e nas laterais', 'brand' => 'Tribo', 'categories' => ['Mochilas'], 'package' => ['weight_g' => 620, 'length_cm' => 42, 'width_cm' => 30, 'height_cm' => 10],
            'description' => '<p>Preta, com zíperes e pinceladas em roxo e o símbolo da Tribo no bolso da frente.</p>', 'images' => ['tribo-mochila.webp'], 'variants' => $single('TR-MOC', '229.90', 12)],
        ['name' => 'Camiseta Asfalto Coroa', 'subtitle' => 'Coroa e pincelada em amarelo', 'brand' => 'Tribo',
            'description' => '<p>Preta, com a coroa e o nome Asfalto riscados no peito.</p>', 'images' => ['tribo-camiseta-asfalto-coroa.webp'], 'variants' => $grade('TR-ACO', ['PRE' => 'Preto'], $sizes, '109.90', null, 12)] + $tee,
        ['name' => 'Tênis Cano Alto Bicolor', 'subtitle' => 'Roxo e branco', 'brand' => 'Tribo',
            'description' => '<p>Cano alto em duas cores, com cadarço branco e sola branca e roxa.</p>', 'images' => ['tribo-tenis-alto-bicolor.webp'], 'variants' => $grade('TR-TAB', ['RBR' => 'Roxo e branco'], $feet, '299.90', '349.90', 18)] + $shoe,
        ['name' => 'Camiseta Tribo', 'subtitle' => 'O símbolo e o nome juntos', 'brand' => 'Tribo',
            'description' => '<p>O símbolo e o nome da Tribo no peito. Na branca, o nome vem em letra de grafite.</p>', 'images' => ['Preto' => 'tribo-camiseta-assinatura-preta.webp', 'Roxo' => 'tribo-camiseta-assinatura-roxa.webp', 'Branco' => 'tribo-camiseta-assinatura-branca.webp'], 'variants' => $grade('TR-CTR', ['PRE' => 'Preto', 'ROX' => 'Roxo', 'BRA' => 'Branco'], $sizes, '89.90', null, 12)] + $tee,
        ['name' => 'Shorts Tribo', 'subtitle' => 'Faixas na lateral e na barra', 'brand' => 'Tribo',
            'description' => '<p>Cordão na cintura, faixas em contraste e etiqueta na barra.</p>', 'images' => ['Roxo' => 'tribo-shorts-roxo.webp', 'Preto' => 'tribo-shorts-preto.webp', 'Branco' => 'tribo-shorts-branco.webp', 'Vermelho' => 'tribo-shorts-vermelho.webp'], 'variants' => $grade('TR-SHO', ['ROX' => 'Roxo', 'PRE' => 'Preto', 'BRA' => 'Branco', 'VER' => 'Vermelho'], $sizes, '109.90', null, 12)] + $shorts,
        ['name' => 'Skate Coroa LOJ', 'subtitle' => 'Montado, com trucks e rodas', 'brand' => 'Tribo',
            'description' => '<p>Fundo branco com tinta preta escorrida, coroa e o símbolo da Tribo no centro.</p>', 'images' => ['tribo-skate-coroa.webp', 'tribo-skate-coroa-estampa.webp', 'tribo-skate-coroa-lixa.webp', 'tribo-skate-coroa-perfil.webp'], 'variants' => $single('TR-SKC', '449.90', 6)] + $board,
        ['name' => 'Gorro LOJ', 'subtitle' => 'Barra dobrada', 'brand' => 'Tribo', 'categories' => ['Gorros'], 'package' => ['weight_g' => 110, 'length_cm' => 22, 'width_cm' => 18, 'height_cm' => 4],
            'description' => '<p>Canelado, com o símbolo da Tribo na barra dobrada.</p>', 'images' => ['Roxo' => 'tribo-gorro-roxo.webp', 'Preto' => 'tribo-gorro-preto.webp', 'Branco' => 'tribo-gorro-branco.webp'], 'variants' => $grade('TR-GOR', ['ROX' => 'Roxo', 'PRE' => 'Preto', 'BRA' => 'Branco'], ['Único'], '59.90', null, 14)],
        ['name' => 'Camiseta Asfalto', 'subtitle' => 'O nome no peito', 'brand' => 'Tribo',
            'description' => '<p>Só o nome Asfalto no peito, em vinho, preto e cru.</p>', 'images' => ['tribo-camiseta-asfalto-trio.webp', 'Vinho' => 'tribo-camiseta-asfalto-vinho.webp', 'Preto' => 'tribo-camiseta-asfalto-preta.webp', 'Cru' => 'tribo-camiseta-asfalto-creme.webp'], 'variants' => $grade('TR-ASF', ['VIN' => 'Vinho', 'PRE' => 'Preto', 'CRU' => 'Cru'], $sizes, '89.90', null, 12)] + $tee,
        ['name' => 'Camiseta Asfalto Reta', 'subtitle' => 'O nome em letra reta e larga', 'brand' => 'Tribo',
            'description' => '<p>O nome Asfalto em letra reta e larga, em preto, branco e roxo.</p>', 'images' => ['Preto' => 'tribo-camiseta-asfalto-reta-preta.webp', 'Branco' => 'tribo-camiseta-asfalto-reta-branca.webp', 'Roxo' => 'tribo-camiseta-asfalto-reta-roxa.webp', 'tribo-camiseta-asfalto-reta-trio.webp'], 'variants' => $grade('TR-ASR', ['PRE' => 'Preto', 'BRA' => 'Branco', 'ROX' => 'Roxo'], $sizes, '89.90', null, 12)] + $tee,
        ['name' => 'Camiseta Asfalto Prédios', 'subtitle' => 'A cidade na barra', 'brand' => 'Tribo',
            'description' => '<p>Preta, com o nome Asfalto no peito e os prédios desenhados na barra.</p>', 'images' => ['tribo-camiseta-asfalto-predios.webp'], 'variants' => $grade('TR-APR', ['PRE' => 'Preto'], $sizes, '109.90', null, 12)] + $tee,
        ['name' => 'Camiseta Asfalto Avenida', 'subtitle' => 'A avenida à noite', 'brand' => 'Tribo',
            'description' => '<p>Preta, com o nome Asfalto no peito e a avenida com os postes embaixo.</p>', 'images' => ['tribo-camiseta-asfalto-avenida.webp'], 'variants' => $grade('TR-AAV', ['PRE' => 'Preto'], $sizes, '109.90', null, 12)] + $tee,
    ],
    // As artes já trazem o texto e o botão: a imagem aparece inteira e vira o link.
    'slides' => [
        ['title' => 'Tribo que vive o real', 'button' => 'Ver produtos', 'link' => '/loja', 'uri' => 'tribo-real', 'content' => '', 'show_text' => 0, 'image' => 'tribo-slide-real.webp', 'image_mobile' => 'tribo-slide-real-celular.webp'],
        ['title' => 'Tênis que contam histórias', 'button' => 'Ver coleção', 'link' => '/categoria/tenis', 'uri' => 'tribo-tenis', 'content' => '', 'show_text' => 0, 'image' => 'tribo-slide-tenis.webp', 'image_mobile' => 'tribo-slide-tenis-celular.webp'],
        ['title' => 'Tribo na pista: skate, tênis e streetwear', 'button' => 'Ver produtos', 'link' => '/categoria/skate', 'uri' => 'tribo-pista', 'content' => '', 'show_text' => 0, 'image' => 'tribo-slide-pista.webp', 'image_mobile' => 'tribo-slide-pista-celular.webp'],
    ],
    'rates' => [
        ['name' => 'Entrega econômica', 'states' => 'SP,RJ,MG,ES,PR,SC,RS', 'price' => '18.90', 'price_per_kg' => '3.50', 'days' => 6],
        ['name' => 'Entrega econômica', 'states' => 'DF,GO,MT,MS,BA,SE,AL,PE,PB,RN,CE,PI,MA,TO,PA,AP,AM,RR,RO,AC', 'price' => '29.90', 'price_per_kg' => '6.00', 'days' => 10],
        ['name' => 'Entrega rápida', 'states' => null, 'price' => '39.90', 'price_per_kg' => '9.00', 'days' => 3],
    ],
    'coupons' => [['code' => 'TRIBO10', 'type' => 'percent', 'value' => '10.00', 'min_subtotal' => '100.00', 'max_per_customer' => 1]],
];
