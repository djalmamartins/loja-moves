<?php

/** Layout Moda praia: cabeçalho sobre a foto, categorias em pé, vitrines em carrossel, vídeos e fim de página na cor da marca. */
return [
    'contract' => 1,
    'name' => 'Moda praia',
    'segment' => 'Biquínis, maiôs, saídas de praia, moda fitness e resort',
    'description' => 'Cabeçalho transparente sobre uma foto de ponta a ponta, categorias em pé, vitrines em carrossel, vídeos curtos com o produto e fim de página na cor da marca.',
    'words' => 'biquini maio saida praia piscina verao canga sunga beachwear resort boutique',
    'group' => 'Moda e beleza',
    'version' => '1.0.0',
    // Atalhos de categoria na página inicial. Passou de quatro, vira carrossel.
    'tiles' => 10,
    // Altura do topo da página inicial, para 1920 de largura. O painel avisa quando a imagem não cabe.
    'hero' => 900,
    // Foto de produto em pé, duas partes de largura para três de altura, em toda a loja.
    'photo' => 1.5,
    // Produto que já apareceu numa vitrine de cima vai para o fim da seguinte.
    'varied' => true,
    'kit' => [
        'categories' => ['Biquínis' => ['Conjuntos', 'Tops', 'Calcinhas'], 'Maiôs' => [], 'Saídas de praia' => ['Vestidos', 'Saias e shorts'], 'Cangas' => [], 'Acessórios' => ['Chapéus', 'Bolsas', 'Óculos']],
        'options' => ['Tamanho' => ['PP', 'P', 'M', 'G', 'GG'], 'Cor' => ['Preto', 'Branco', 'Areia', 'Verde', 'Azul', 'Coral', 'Estampado']],
        'attributes' => ['tecido' => ['Tecido', '82% poliamida, 18% elastano'], 'forro' => ['Forro', 'Com forro'], 'bojo' => ['Bojo', 'Removível'], 'cobertura' => ['Cobertura', 'Média'], 'modelo' => ['Medidas de quem veste', '1,72 m, veste M'], 'cuidados' => ['Cuidados', 'Lavar à mão, secar à sombra']],
        'texts' => ['search' => 'O que deseja procurar?', 'featured' => 'Destaques', 'latest' => 'Novidades', 'newsletter' => 'Newsletter', 'newsletter_text' => 'Receba novidades e promoções'],
        // A página inicial de uma loja que nasce com este modelo. Seção sem conteúdo não aparece para o cliente.
        'home' => [
            ['type' => 'hero'],
            ['type' => 'benefits', 'items' => [
                ['icon' => 'shield', 'title' => 'Compra segura', 'text' => 'seus dados protegidos'], ['icon' => 'truck', 'title' => 'Entrega na sua casa', 'text' => 'calcule pelo CEP'],
                ['icon' => 'card', 'title' => 'Pix e cartão', 'text' => 'você escolhe'], ['icon' => 'swap', 'title' => '7 dias para devolver', 'text' => 'compras pela internet'],
            ]],
            ['type' => 'tiles', 'title' => 'Nossas categorias'],
            ['type' => 'products', 'title' => 'Novidades', 'source' => 'latest', 'count' => 10, 'carousel' => 1],
            ['type' => 'video', 'shape' => 'tall', 'show' => ''],
            ['type' => 'banners', 'show' => ''],
            ['type' => 'products', 'title' => 'Mais vendidos', 'source' => 'sold', 'count' => 15, 'carousel' => 1],
            ['type' => 'testimonials', 'title' => 'Quem comprou'],
            ['type' => 'news', 'title' => 'Notícias', 'count' => 4],
            ['type' => 'gallery'],
        ],
    ],
    // Entram por cima do perfil da loja. O que for salvo em Visual da loja tem precedência.
    'theme' => [
        'primary' => '#000000', 'primary-dark' => '#2b2b2b', 'secondary' => '#000000', 'accent' => '#f0eefa', 'on-primary' => '#ffffff', 'on-accent' => '#111111',
        'ink' => '#111111', 'muted' => '#5c5c5c', 'line' => '#e6e6e6', 'paper' => '#ffffff', 'wash' => '#f4f3f1', 'footer' => '#000000', 'radius' => '0px',
        'body' => "'Jost', system-ui, sans-serif", 'display' => "'Jost', sans-serif", 'display-stretch' => '100%', 'display-weight' => '400', 'display-case' => 'none',
        'script' => "'Newsreader', Georgia, serif", 'script-weight' => '400', 'script-turn' => '0deg', 'script-size' => '1', 'hero-ink' => '#ffffff', 'hero-mark' => 'currentColor', 'hero-back' => 'transparent',
    ],
    'fonts' => ['jost.woff2'],
    'families' => ['jost' => ['Jost', "'Jost', system-ui, sans-serif", 'jost.woff2'], 'newsreader' => ['Newsreader', "'Newsreader', Georgia, serif", 'newsreader.woff2']],
];
