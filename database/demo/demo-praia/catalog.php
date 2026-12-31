<?php

/** Catálogo de exemplo do layout Moda praia. Produtos e preços fictícios; as fotos são modelos 3D feitos para a Moveshop. */
$sizes = ['PP', 'P', 'M', 'G', 'GG'];
$grade = static fn(string $sku, string $color, string $price, ?string $compare = null, int $stock = 6): array => array_map(
    static fn(string $size): array => ['sku' => "{$sku}-{$size}", 'options' => ['Cor' => $color, 'Tamanho' => $size], 'price' => $price, 'compare_at' => $compare, 'stock' => $stock],
    $sizes
);
$one = static fn(string $sku, string $price, ?string $compare = null, int $stock = 10): array => [['sku' => $sku, 'options' => [], 'price' => $price, 'compare_at' => $compare, 'stock' => $stock]];
$light = ['weight_g' => 220, 'length_cm' => 24, 'width_cm' => 18, 'height_cm' => 4];
$cover = ['weight_g' => 420, 'length_cm' => 32, 'width_cm' => 26, 'height_cm' => 5];
$bag = ['weight_g' => 800, 'length_cm' => 42, 'width_cm' => 32, 'height_cm' => 18];
$chart = [['Tamanho', 'Busto', 'Cintura', 'Quadril'], ['PP', '80 cm', '62 cm', '88 cm'], ['P', '84 cm', '66 cm', '92 cm'], ['M', '90 cm', '72 cm', '98 cm'], ['G', '96 cm', '78 cm', '104 cm'], ['GG', '104 cm', '86 cm', '112 cm']];
$swim = ['tecido' => '82% poliamida, 18% elastano', 'forro' => 'Com forro', 'cuidados' => 'Lavar à mão, secar à sombra'];
$assets = '/container/web/loja/v1/assets/brand/demo-praia';
$product = static fn(string $name, string $subtitle, string $category, string $image, array $variants, string $text, array $more = []): array => $more + [
    'name' => $name, 'subtitle' => $subtitle, 'categories' => [$category], 'images' => ["{$image}.webp"], 'variants' => $variants, 'description' => "<p>{$text}</p>",
    'attributes' => $swim, 'size_chart' => $chart, 'package' => $light, 'ncm' => '61124100',
];
$loose = ['attributes' => ['tecido' => '100% viscose', 'cuidados' => 'Lavar à mão, secar à sombra'], 'package' => $cover, 'ncm' => '62114200'];
$reel = static fn(int $n, string $slug): array => ['video' => "{$assets}/reel-{$n}.mp4", 'image' => "brand/demo-praia/reel-{$n}.webp", 'product' => "/produto/{$slug}"];

return [
    'categories' => [
        ['name' => 'Biquínis', 'image' => 'cat-biquinis.webp', 'description' => 'Cortininha, tomara que caia e um ombro só.'],
        ['name' => 'Maiôs', 'image' => 'cat-maios.webp'],
        ['name' => 'Saídas de praia', 'image' => 'cat-saidas.webp'],
        ['name' => 'Cangas', 'image' => 'cat-cangas.webp'],
        ['name' => 'Acessórios', 'image' => 'cat-acessorios.webp'],
    ],
    'products' => [
        $product('Saída de praia Semente', 'Manga curta e decote de amarrar', 'Saídas de praia', 'saida-gomos', $grade('SAI-SEM', 'Estampado', '289.90'), 'Solta no corpo, com fenda pequena no decote. Vai da areia para o almoço.', $loose),
        $product('Biquíni cortininha Enseada', 'Top de amarrar e calcinha de laço', 'Biquínis', 'biquini-verde', $grade('BIQ-ENS', 'Verde', '219.90'), 'O top corre no cordão e ajusta no corpo. A calcinha regula nos laços.', ['featured' => true]),
        $product('Maiô decote V Mata', 'Alças finas e cintura marcada', 'Maiôs', 'maio-folhas', $grade('MAI-MAT', 'Estampado', '319.90'), 'Decote em V e pernas mais altas. O forro vai do busto ao quadril.'),
        $product('Biquíni tomara que caia Duna', 'Argolas douradas', 'Biquínis', 'biquini-coral', $grade('BIQ-DUN', 'Coral', '239.90'), 'A argola do centro segura o franzido. A faixa de dentro não deixa descer.', ['featured' => true]),
        $product('Saia envelope Cais', 'Longa, com nó na cintura', 'Saídas de praia', 'saia-listras', $grade('SAI-CAI', 'Estampado', '249.90'), 'Amarra do lado e regula na cintura. Seca rápido.', $loose),
        $product('Maiô um ombro só Jardim', 'Estampa de flores', 'Maiôs', 'maio-flor', $grade('MAI-JAR', 'Estampado', '329.90'), 'Uma alça só, larga, que não marca o ombro.', ['featured' => true]),
        $product('Canga Mata', 'Viscose com franja', 'Cangas', 'canga-folhas', $one('CAN-MAT', '129.90'), 'Grande o bastante para deitar e leve para amarrar no corpo.', ['attributes' => ['tecido' => '100% viscose', 'medidas' => '100 x 150 cm'], 'size_chart' => [], 'ncm' => '62149010']),
        $product('Biquíni um ombro só Corrente', 'Estampa de ondas', 'Biquínis', 'biquini-ondas', $grade('BIQ-COR', 'Estampado', '229.90'), 'Top firme, com uma alça só, e calcinha de lateral larga.'),
        $product('Bolsa de palha Vila', 'Alça de couro sintético', 'Acessórios', 'cesta', $one('BOL-VIL', '189.90'), 'Cabe a toalha, o protetor e o livro. O fundo fica em pé sozinho.', ['featured' => true, 'attributes' => ['medidas' => '40 x 30 x 18 cm'], 'size_chart' => [], 'package' => $bag, 'ncm' => '42022900']),
        $product('Maiô clássico Farol', 'Liso, com costas baixas', 'Maiôs', 'maio-preto', $grade('MAI-FAR', 'Preto', '299.90'), 'Corte reto e tecido firme. Funciona com saia ou short por cima.', ['featured' => true]),
        $product('Chemise Duna', 'Curta, em tecido leve', 'Saídas de praia', 'chemise', $grade('CHE-DUN', 'Cru', '269.90'), 'Veste por cima do biquíni e não gruda no corpo molhado.', $loose + ['featured' => true]),
        $product('Biquíni cortininha Jardim', 'Estampa de flores', 'Biquínis', 'biquini-flor', $grade('BIQ-JAR', 'Estampado', '219.90', '259.90'), 'O mesmo corte do Enseada, na estampa de flores.'),
        $product('Short de praia Areia', 'Cós com cordão', 'Saídas de praia', 'short-areia', $grade('SHO-ARE', 'Areia', '159.90'), 'Solto na perna, com elástico atrás e cordão na frente.', $loose),
        $product('Biquíni tomara que caia Semente', 'Argolas douradas', 'Biquínis', 'biquini-gomos', $grade('BIQ-SEM', 'Estampado', '239.90'), 'A estampa da saída Semente no corte do Duna.', ['featured' => true]),
        $product('Canga Corrente', 'Viscose com franja', 'Cangas', 'canga-ondas', $one('CAN-COR', '129.90'), 'Listras de onda em azul e coral, com franja numa ponta.', ['attributes' => ['tecido' => '100% viscose', 'medidas' => '100 x 150 cm'], 'size_chart' => [], 'ncm' => '62149010']),
        $product('Chapéu Praia Grande', 'Palha com fita', 'Acessórios', 'chapeu', $one('CHA-PRG', '149.90'), 'Aba larga, que faz sombra no rosto inteiro.', ['featured' => true, 'attributes' => ['tecido' => 'Palha natural'], 'size_chart' => [], 'package' => $bag, 'ncm' => '65040090']),
        $product('Óculos Tarde', 'Armação de acetato', 'Acessórios', 'oculos', $one('OCU-TRD', '199.90'), 'Armação larga e lente marrom. Vem com estojo.', ['attributes' => ['tecido' => 'Acetato'], 'size_chart' => [], 'ncm' => '90041000']),
    ],
    'slides' => [
        ['title' => 'Uma estampa, / três jeitos', 'subtitle' => 'Biquíni de um ombro só, tomara que caia e saída.', 'button' => 'Ver novidades', 'link' => '/loja', 'uri' => 'uma-estampa-tres-jeitos', 'content' => '', 'position' => 'center', 'image' => 'slide.webp', 'image_mobile' => 'slide-celular.webp'],
        ['title' => 'Dias longos, / mala leve', 'subtitle' => 'Biquíni, maiô e canga que combinam entre si.', 'button' => 'Ver biquínis', 'link' => '/categoria/biquinis', 'uri' => 'dias-longos-mala-leve', 'content' => '', 'position' => 'center', 'image' => 'slide-2.webp', 'image_mobile' => 'slide-2-celular.webp'],
    ],
    'posts' => [
        ['title' => 'Como lavar maiô e biquíni sem gastar o tecido', 'subtitle' => 'Água fria, sabão neutro e sombra. O que fazer logo depois do mar e da piscina.', 'image' => 'nota-1.webp', 'content' => '<p>Texto de exemplo. Passe a peça em água doce logo depois do uso, lave à mão com sabão neutro e seque à sombra, na horizontal.</p>'],
        ['title' => 'Biquíni ou maiô: por onde começar', 'subtitle' => 'O que olhar no corte, na alça e no forro antes de escolher a primeira peça.', 'image' => 'nota-2.webp', 'content' => '<p>Texto de exemplo. Comece pelo uso: para nadar, alça firme; para tomar sol, alça que solta.</p>'],
        ['title' => 'Quatro jeitos de amarrar a canga', 'subtitle' => 'Saia, vestido, blusa ou bolsa: uma peça só para o dia inteiro na praia.', 'image' => 'nota-3.webp', 'content' => '<p>Texto de exemplo. Dobre em triângulo para a saia curta ou amarre as pontas atrás do pescoço para o vestido.</p>'],
        ['title' => 'O que levar para um fim de semana na praia', 'subtitle' => 'Uma lista curta para a mala caber embaixo do banco e nada ficar para trás.', 'image' => 'nota-4.webp', 'content' => '<p>Texto de exemplo. Dois biquínis, uma saída, um short, chapéu, canga e protetor.</p>'],
    ],
    // Página inicial de exemplo. "category:Nome" vira o número da categoria na instalação.
    'home' => [
        ['type' => 'hero'],
        ['type' => 'benefits', 'items' => [
            ['icon' => 'shield', 'title' => 'Compra segura', 'text' => 'seus dados protegidos'], ['icon' => 'truck', 'title' => 'Entrega na sua casa', 'text' => 'calcule pelo CEP'],
            ['icon' => 'card', 'title' => 'Pix e cartão', 'text' => 'você escolhe'], ['icon' => 'swap', 'title' => '7 dias para devolver', 'text' => 'compras pela internet'],
        ]],
        ['type' => 'tiles', 'title' => 'Nossas categorias'],
        ['type' => 'products', 'title' => 'Novidades', 'source' => 'latest', 'count' => 10, 'carousel' => 1],
        ['type' => 'video', 'shape' => 'tall', 'items' => [$reel(1, 'canga-corrente'), $reel(2, 'biquini-cortininha-enseada'), $reel(3, 'saia-envelope-cais'), $reel(4, 'canga-mata'), $reel(5, 'biquini-tomara-que-caia-duna'), $reel(6, 'saida-de-praia-semente'), $reel(7, 'maio-um-ombro-so-jardim')]],
        ['type' => 'banners', 'items' => [['image' => 'brand/demo-praia/chamada.webp', 'label' => 'Estampa Semente', 'title' => 'Um desenho, / três peças', 'text' => 'Biquíni, saída e o que mais couber na mala.', 'button' => 'Ver saídas de praia', 'link' => '/categoria/saidas-de-praia', 'tone' => 'light']]],
        ['type' => 'products', 'title' => 'Biquínis', 'source' => 'category:Biquínis', 'count' => 15, 'carousel' => 1],
        ['type' => 'products', 'title' => 'Destaques', 'source' => 'featured', 'count' => 15, 'carousel' => 1],
        ['type' => 'testimonials', 'title' => 'Quem comprou', 'items' => array_map(static fn(int $n): array => ['name' => "Cliente de exemplo {$n}", 'text' => 'Texto de exemplo. Aqui entra o que a pessoa escreveu sobre a peça, a entrega e o atendimento, com a autorização dela.', 'rating' => 5], range(1, 5))],
        ['type' => 'news', 'title' => 'Notícias', 'count' => 4],
        ['type' => 'gallery'],
    ],
    'rates' => [['name' => 'Entrega econômica', 'states' => null, 'price' => '18.90', 'price_per_kg' => '3.50', 'days' => 7], ['name' => 'Entrega rápida', 'states' => null, 'price' => '36.90', 'price_per_kg' => '9.00', 'days' => 3]],
];
