<?php

/** Catálogo de demonstração do segundo nicho. Marca, preços e origens são fictícios. */
$bags = static function (string $prefix, array $prices): array {
    $variants = [];
    foreach ($prices as $weight => $price) {
        foreach (['GRA' => 'Em grão', 'ESP' => 'Espresso', 'COA' => 'Coado', 'PRE' => 'Prensa francesa'] as $code => $grind) {
            $variants[] = ['sku' => "{$prefix}-" . str_replace(' ', '', strtoupper($weight)) . "-{$code}", 'options' => ['Peso' => $weight, 'Moagem' => $grind], 'price' => $price, 'stock' => 20];
        }
    }
    return $variants;
};
$package = ['weight_g' => 550, 'length_cm' => 24, 'width_cm' => 14, 'height_cm' => 8];

return [
    'categories' => [['name' => 'Cafés do dia a dia'], ['name' => 'Edições limitadas']],
    'products' => [
        ['name' => 'Café Serra', 'subtitle' => 'Chocolate e caramelo, corpo alto', 'categories' => ['Cafés do dia a dia'], 'featured' => true, 'ncm' => '09012100', 'attributes' => ['origem' => 'Sul de Minas', 'variedade' => 'Catuaí amarelo', 'torra' => 'Média', 'notas' => 'Chocolate, caramelo', 'validade' => '90 dias'], 'package' => $package,
            'description' => '<p>Doce e encorpado. Funciona bem no coador e segura o leite.</p>', 'images' => ['serra.jpg'], 'variants' => $bags('SER', ['250 g' => '32.90', '500 g' => '58.90', '1 kg' => '109.90'])],
        ['name' => 'Café Mata', 'subtitle' => 'Frutas vermelhas, acidez viva', 'categories' => ['Edições limitadas'], 'featured' => true, 'ncm' => '09012100', 'attributes' => ['origem' => 'Matas de Minas', 'variedade' => 'Catucaí vermelho', 'torra' => 'Média clara', 'notas' => 'Frutas vermelhas, mel', 'validade' => '90 dias'], 'package' => $package,
            'description' => '<p>Lote pequeno, de fermentação natural. Fica melhor coado.</p>', 'images' => ['mata.jpg'], 'variants' => $bags('MAT', ['250 g' => '46.90'])],
        ['name' => 'Café Lua', 'subtitle' => 'Cacau e nozes, para espresso', 'categories' => ['Cafés do dia a dia'], 'featured' => true, 'ncm' => '09012100', 'attributes' => ['origem' => 'Mogiana', 'variedade' => 'Mundo novo', 'torra' => 'Média escura', 'notas' => 'Cacau, nozes', 'validade' => '90 dias'], 'package' => $package,
            'description' => '<p>Torra mais longa, crema densa e final limpo.</p>', 'images' => ['lua.jpg'], 'variants' => $bags('LUA', ['250 g' => '34.90', '500 g' => '61.90'])],
    ],
    'slides' => [['title' => 'Torrado / nesta semana', 'subtitle' => 'Escolha o grão, o peso e a moagem.', 'button' => 'Ver os cafés', 'link' => '/loja', 'uri' => 'torrado-nesta-semana', 'content' => '', 'position' => 'left', 'image' => 'slide.jpg']],
    'rates' => [['name' => 'Entrega padrão', 'states' => null, 'price' => '16.90', 'price_per_kg' => '4.00', 'days' => 7]],
];
