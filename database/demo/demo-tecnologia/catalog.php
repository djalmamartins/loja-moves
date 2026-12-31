<?php

/** Catálogo de exemplo do layout Tecnologia. Produtos e preços fictícios; as fotos são modelos 3D feitos para a Moveshop. */
$colors = static fn(string $sku, array $list, string $price, ?string $compare = null, int $stock = 15): array => array_map(
    static fn(string $code, string $color): array => ['sku' => "{$sku}-{$code}", 'options' => ['Cor' => $color], 'price' => $price, 'compare_at' => $compare, 'stock' => $stock],
    array_keys($list),
    $list
);
$one = static fn(string $sku, string $price, ?string $compare = null, int $stock = 15): array => [['sku' => $sku, 'options' => [], 'price' => $price, 'compare_at' => $compare, 'stock' => $stock]];
$small = ['weight_g' => 350, 'length_cm' => 20, 'width_cm' => 16, 'height_cm' => 8];
$medium = ['weight_g' => 1100, 'length_cm' => 40, 'width_cm' => 20, 'height_cm' => 12];
$year = ['garantia' => '12 meses'];

return [
    'categories' => [
        ['name' => 'Áudio', 'image' => 'fone-branco.webp', 'description' => 'Fones e caixas de som, com e sem fio.'],
        ['name' => 'Computador', 'image' => 'teclado.webp', 'description' => 'O que fica na mesa de trabalho ou de jogo.'],
        ['name' => 'Celulares e relógios', 'image' => 'celular.webp'],
        ['name' => 'Energia', 'image' => 'bateria.webp'],
    ],
    'products' => [
        ['name' => 'Celular Horizonte', 'subtitle' => 'Tela de 6,5 polegadas e três câmeras', 'brand' => 'Horizonte', 'categories' => ['Celulares e relógios'], 'featured' => true, 'attributes' => ['modelo' => 'HZ-1', 'tela' => '6,5 polegadas, 120 Hz', 'conexao' => '5G, Wi-Fi 6 e USB-C', 'bateria' => '5.000 mAh', 'na-caixa' => 'Cabo USB-C e capa transparente'] + $year, 'package' => $small,
            'description' => '<p>Tela que acompanha o dedo sem engasgar e bateria para um dia inteiro fora de casa.</p>', 'images' => ['celular.webp'], 'variants' => [
                ['sku' => 'CEL-HZ-128', 'options' => ['Armazenamento' => '128 GB'], 'price' => '1899.00', 'compare_at' => '2199.00', 'stock' => 8], ['sku' => 'CEL-HZ-256', 'options' => ['Armazenamento' => '256 GB'], 'price' => '2199.00', 'compare_at' => '2499.00', 'stock' => 5], ['sku' => 'CEL-HZ-512', 'options' => ['Armazenamento' => '512 GB'], 'price' => '2699.00', 'stock' => 0],
            ]],
        ['name' => 'Fone sem fio Bitola Um', 'subtitle' => 'Cancelamento de ruído e 40 horas de bateria', 'brand' => 'Bitola', 'categories' => ['Áudio'], 'featured' => true, 'attributes' => ['modelo' => 'BT-UM', 'conexao' => 'Bluetooth 5.3 e cabo P2', 'bateria' => 'Até 40 horas', 'compatibilidade' => 'Android, iOS, Windows e macOS', 'na-caixa' => 'Estojo, cabo USB-C e cabo P2'] + $year, 'package' => ['weight_g' => 620, 'length_cm' => 24, 'width_cm' => 21, 'height_cm' => 10],
            'description' => '<p>Almofadas largas, que não apertam a orelha, e um botão só para ligar e desligar o cancelamento de ruído.</p><p>Dez minutos na tomada rendem três horas de música.</p>', 'images' => ['Preto' => 'fone-preto.webp', 'Branco' => 'fone-branco.webp', 'Azul' => 'fone-azul.webp'], 'variants' => $colors('FON-UM', ['PRE' => 'Preto', 'BRA' => 'Branco', 'AZU' => 'Azul'], '349.90', '449.90')],
        ['name' => 'Teclado mecânico 65%', 'subtitle' => 'Compacto, com teclas trocáveis', 'brand' => 'Bitola', 'categories' => ['Computador'], 'featured' => true, 'attributes' => ['modelo' => 'TK-65', 'conexao' => 'USB-C, Bluetooth e 2,4 GHz', 'bateria' => 'Até 90 horas', 'compatibilidade' => 'Windows, macOS e Linux', 'na-caixa' => 'Cabo USB-C, receptor e extrator de teclas'] + $year, 'package' => $medium,
            'description' => '<p>Do tamanho certo para sobrar mesa. A chave de cada tecla sai sem solda, então dá para trocar o toque depois.</p>', 'images' => ['teclado.webp'], 'variants' => $one('TEC-65', '429.90')],
        ['name' => 'Caixa de som Tambor', 'subtitle' => 'Som para todos os lados, 18 horas de bateria', 'brand' => 'Bitola', 'categories' => ['Áudio'], 'featured' => true, 'attributes' => ['modelo' => 'CX-18', 'conexao' => 'Bluetooth 5.3', 'bateria' => 'Até 18 horas', 'na-caixa' => 'Cabo USB-C'] + $year, 'package' => $medium,
            'description' => '<p>Dois alto-falantes virados para lados opostos. Aguenta respingo e pode ser usada em par.</p>', 'images' => ['Grafite' => 'caixa-grafite.webp', 'Areia' => 'caixa-areia.webp'], 'variants' => $colors('CAI-TAM', ['GRA' => 'Grafite', 'ARE' => 'Areia'], '389.90')],
        ['name' => 'Mouse sem fio Seixo', 'subtitle' => 'Clique silencioso, 60 gramas', 'brand' => 'Bitola', 'categories' => ['Computador'], 'featured' => true, 'attributes' => ['modelo' => 'MS-60', 'conexao' => 'Bluetooth e 2,4 GHz', 'bateria' => 'Até 70 horas', 'compatibilidade' => 'Windows, macOS e Linux', 'na-caixa' => 'Cabo USB-C e receptor'] + $year, 'package' => $small,
            'description' => '<p>Leve, sem furos na carcaça e com dois botões laterais programáveis.</p>', 'images' => ['Preto' => 'mouse-preto.webp', 'Branco' => 'mouse-branco.webp'], 'variants' => $colors('MOU-SEI', ['PRE' => 'Preto', 'BRA' => 'Branco'], '159.90', '199.90', 30)],
        ['name' => 'Monitor 27 polegadas QHD', 'subtitle' => '165 Hz, com ajuste de altura', 'brand' => 'Horizonte', 'categories' => ['Computador'], 'attributes' => ['modelo' => 'MN-27', 'tela' => '27 polegadas, 2560 x 1440, 165 Hz', 'conexao' => 'HDMI, DisplayPort e USB-C', 'na-caixa' => 'Base, cabo HDMI e fonte'] + $year, 'package' => ['weight_g' => 7200, 'length_cm' => 70, 'width_cm' => 18, 'height_cm' => 48],
            'description' => '<p>Bordas finas e base que sobe, desce e gira. Um cabo USB-C só leva imagem e energia para o notebook.</p>', 'images' => ['monitor.webp'], 'variants' => $one('MON-27', '1599.00', '1849.00', 6)],
        ['name' => 'Relógio Pulso', 'subtitle' => 'GPS, sono e batimentos', 'brand' => 'Horizonte', 'categories' => ['Celulares e relógios'], 'attributes' => ['modelo' => 'RL-2', 'tela' => '1,8 polegada', 'conexao' => 'Bluetooth 5.2 e GPS', 'bateria' => 'Até 7 dias', 'compatibilidade' => 'Android e iOS'] + $year, 'package' => $small,
            'description' => '<p>Marca a corrida sem levar o celular e fica no pulso a semana toda sem carregar.</p>', 'images' => ['relogio.webp'], 'variants' => $one('REL-PUL', '599.90', null, 12)],
        ['name' => 'Fone de bolso Grão', 'subtitle' => 'Estojo com 24 horas de carga', 'brand' => 'Bitola', 'categories' => ['Áudio'], 'attributes' => ['modelo' => 'BT-GR', 'conexao' => 'Bluetooth 5.3', 'bateria' => '6 horas, 24 com o estojo', 'na-caixa' => 'Três pares de ponteiras e cabo USB-C'] + $year, 'package' => $small,
            'description' => '<p>Cabe no bolso da calça e conecta assim que o estojo abre.</p>', 'images' => ['fone-bolso.webp'], 'variants' => $one('FON-GRA', '229.90', null, 25)],
        ['name' => 'Bateria portátil Reserva', 'subtitle' => 'Carga rápida de 22,5 W', 'brand' => 'Bitola', 'categories' => ['Energia'], 'attributes' => ['modelo' => 'PB-22', 'conexao' => 'USB-C e duas USB-A', 'na-caixa' => 'Cabo USB-C'] + $year, 'package' => $small,
            'description' => '<p>Três aparelhos ao mesmo tempo e um visor que mostra quanto falta.</p>', 'images' => ['bateria.webp'], 'variants' => [['sku' => 'BAT-10', 'options' => ['Capacidade' => '10.000 mAh'], 'price' => '129.90', 'stock' => 40], ['sku' => 'BAT-20', 'options' => ['Capacidade' => '20.000 mAh'], 'price' => '189.90', 'stock' => 22]]],
        ['name' => 'Webcam Full HD', 'subtitle' => 'Foco automático e tampa de privacidade', 'brand' => 'Horizonte', 'categories' => ['Computador'], 'attributes' => ['modelo' => 'WC-10', 'conexao' => 'USB-C', 'compatibilidade' => 'Windows, macOS e Linux', 'na-caixa' => 'Adaptador USB-A'] + $year, 'package' => $small,
            'description' => '<p>Imagem nítida mesmo com pouca luz e microfone duplo.</p>', 'images' => ['webcam.webp'], 'variants' => $one('WEB-10', '249.90', null, 0)],
    ],
    'slides' => [
        ['title' => 'Ouça só / o que importa', 'subtitle' => 'Fone Bitola Um, com cancelamento de ruído e 40 horas de bateria.', 'button' => 'Ver o fone', 'link' => '/produto/fone-sem-fio-bitola-um', 'uri' => 'ouca-so-o-que-importa', 'content' => '', 'position' => 'left', 'image' => 'slide-1.webp', 'image_mobile' => 'slide-1-celular.webp'],
        ['title' => 'Mesa pronta / para o dia', 'subtitle' => 'Teclado, mouse e fone que funcionam juntos, sem fio.', 'button' => 'Montar a mesa', 'link' => '/categoria/computador', 'uri' => 'mesa-pronta-para-o-dia', 'content' => '', 'position' => 'left', 'image' => 'slide-2.webp', 'image_mobile' => 'slide-2-celular.webp'],
    ],
    'rates' => [['name' => 'Entrega econômica', 'states' => null, 'price' => '19.90', 'price_per_kg' => '4.00', 'days' => 7], ['name' => 'Entrega rápida', 'states' => null, 'price' => '39.90', 'price_per_kg' => '9.00', 'days' => 3]],
];
