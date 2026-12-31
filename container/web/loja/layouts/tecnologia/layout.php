<?php

/** Layout Tecnologia: busca grande no topo, oferta ao lado do destaque e quadro de compra fixo no produto. */
return [
    'contract' => 1,
    'name' => 'Tecnologia',
    'segment' => 'Informática, celulares, eletrônicos, acessórios e assistência técnica',
    'description' => 'Busca em destaque, oferta ao lado do banner, cartões com botão de compra e página de produto em três colunas com a ficha técnica aberta.',
    'words' => 'celular computador notebook',
    'group' => 'Tecnologia e lazer',
    'filled' => true,
    'version' => '1.0.0',
    'kit' => [
        'categories' => ['Celulares' => ['Aparelhos', 'Capas e películas', 'Carregadores'], 'Informática' => ['Notebooks', 'Monitores', 'Teclados e mouses', 'Armazenamento'], 'Áudio' => ['Fones', 'Caixas de som'], 'Casa inteligente' => [], 'Assistência técnica' => []],
        'options' => ['Cor' => ['Preto', 'Branco', 'Azul', 'Grafite'], 'Armazenamento' => ['128 GB', '256 GB', '512 GB'], 'Voltagem' => ['127 V', '220 V', 'Bivolt']],
        'attributes' => ['modelo' => ['Modelo', 'BT-200'], 'conexao' => ['Conexão', 'Bluetooth 5.3, USB-C'], 'bateria' => ['Bateria', 'Até 30 horas'], 'compatibilidade' => ['Compatível com', 'Windows, macOS, Android'], 'na-caixa' => ['Na caixa', 'Cabo USB-C, manual'], 'garantia' => ['Garantia', '12 meses']],
        'texts' => ['search' => 'Busque por produto, marca ou modelo', 'featured' => 'Mais procurados', 'latest' => 'Chegaram agora', 'newsletter' => 'Ofertas por e-mail', 'newsletter_text' => 'Um aviso quando o preço cair ou um produto voltar.'],
    ],
    // Entram por cima do perfil da loja. O que for salvo em Visual da loja tem precedência.
    'theme' => [
        'primary' => '#14314f', 'primary-dark' => '#0c2036', 'secondary' => '#1f4a73', 'accent' => '#ff7a1a', 'on-primary' => '#ffffff', 'on-accent' => '#1a0d02',
        'ink' => '#101c2b', 'muted' => '#56647a', 'line' => '#dbe2ea', 'paper' => '#ffffff', 'wash' => '#eef2f5', 'footer' => '#0c2036', 'radius' => '10px',
        'body' => "'Red Hat Text', system-ui, sans-serif", 'display' => "'Red Hat Display', sans-serif", 'display-stretch' => '100%', 'display-weight' => '800', 'display-case' => 'none',
        'script' => "var(--display)", 'script-weight' => '800', 'script-turn' => '0deg', 'script-size' => '1', 'hero-ink' => '#ffffff', 'hero-mark' => '#ffffff', 'hero-back' => 'transparent',
    ],
    'fonts' => ['red-hat-text.woff2', 'red-hat-display.woff2'],
    // Fontes que passam a aparecer em Visual da loja enquanto este layout está em uso.
    'families' => [
        'red-hat-text' => ['Red Hat Text', "'Red Hat Text', system-ui, sans-serif", 'red-hat-text.woff2'],
        'red-hat-display' => ['Red Hat Display', "'Red Hat Display', sans-serif", 'red-hat-display.woff2'],
    ],
];
