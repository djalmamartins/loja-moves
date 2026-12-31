<?php

/** Loja de exemplo do layout Moda e acessórios. Marca, produtos e preços são fictícios. */
return [
    'order_prefix' => 'A',
    // Layout que já vem publicado na instalação. Depois disso o painel manda.
    'layout' => 'moda',
    'brand' => [
        'name' => 'Alinhavo',
        'tagline' => 'Roupas e acessórios para usar por muitos verões.',
        'logo' => 'brand/demo-moda/logo.svg',
        'logo_dark' => 'brand/demo-moda/logo-escuro.svg',
        'symbol' => 'brand/demo-moda/simbolo.svg',
        'theme' => ['primary' => '#5b1f33', 'primary-dark' => '#421423', 'accent' => '#e9c9c4', 'on-primary' => '#ffffff', 'on-accent' => '#3a0f1d', 'ink' => '#241a1d', 'muted' => '#6f6064', 'line' => '#e5dcdb', 'paper' => '#ffffff', 'wash' => '#f1eeec', 'footer' => '#2a1119', 'radius' => '0px'],
        'site' => ['site_name' => 'Alinhavo', 'site_title' => 'Alinhavo: roupas, bolsas e acessórios', 'site_desc' => 'Vestidos, saias, bolsas e acessórios em pequenas quantidades.', 'mail_name' => 'Alinhavo'],
    ],
    'texts' => [
        'topbar' => 'Primeira troca por nossa conta', 'featured_eyebrow' => '', 'featured' => 'Coleção de verão', 'latest_eyebrow' => '', 'latest' => 'Acabou de chegar',
        'newsletter' => 'Receba as novidades antes', 'newsletter_text' => 'Um e-mail por mês, com as peças novas.', 'social' => 'Use com o que você já tem', 'social_text' => 'Ideias de combinação com as peças da coleção', 'search' => 'Buscar',
    ],
    'banners' => [
        ['title' => 'Uma bolsa / para a semana inteira', 'text' => 'Couro firme, alça regulável e espaço para o que você carrega de verdade.', 'button' => 'Ver bolsas', 'link' => '/categoria/bolsas', 'image' => 'brand/demo-moda/banner-bolsa.webp', 'tone' => 'light'],
        ['title' => 'O detalhe / que muda a roupa', 'text' => 'Lenços e joias para renovar o que já está no armário.', 'button' => 'Ver acessórios', 'link' => '/categoria/acessorios', 'image' => 'brand/demo-moda/banner-joias.webp', 'tone' => 'light'],
    ],
    'gallery' => [
        ['image' => 'brand/demo-moda/feed-argola.webp', 'link' => '/categoria/acessorios'], ['image' => 'brand/demo-moda/feed-oculos.webp', 'link' => '/categoria/acessorios'], ['image' => 'brand/demo-moda/feed-bolsa-caramelo.webp', 'link' => '/categoria/bolsas'],
        ['image' => 'brand/demo-moda/feed-lenco.webp', 'link' => '/categoria/acessorios'], ['image' => 'brand/demo-moda/feed-chapeu.webp', 'link' => '/categoria/acessorios'], ['image' => 'brand/demo-moda/feed-colar.webp', 'link' => '/categoria/acessorios'],
    ],
    'benefits' => [
        ['truck', 'Envio em 2 dias', 'para todo o Brasil'], ['swap', 'Troca de tamanho', 'em até 30 dias'], ['card', 'Pix ou cartão', 'em até 6 vezes'], ['shield', 'Compra segura', 'seus dados protegidos'],
    ],
    'options' => [
        'Cor' => [
            'values' => ['Vinho', 'Marinho', 'Verde', 'Areia', 'Cru', 'Preto', 'Azul', 'Caramelo'],
            'swatches' => ['Vinho' => '#6d1f38', 'Marinho' => '#1f2733', 'Verde' => '#53694f', 'Areia' => '#cdb99a', 'Cru' => '#e9e0d0', 'Preto' => '#24232a', 'Azul' => '#7d9bbf', 'Caramelo' => '#a5602f'],
            'mercadolivre' => 'COLOR',
        ],
        'Tamanho' => ['values' => ['PP', 'P', 'M', 'G', 'GG', 'Único'], 'mercadolivre' => 'SIZE'],
    ],
    'attributes' => [
        'material' => ['label' => 'Composição', 'hint' => '70% viscose, 30% linho'], 'caimento' => ['label' => 'Caimento', 'hint' => 'Solto, ajustado'],
        'medidas' => ['label' => 'Medidas', 'hint' => '24 x 16 x 8 cm'], 'cuidados' => ['label' => 'Cuidados', 'hint' => 'Lavar à mão'],
    ],
    'settings' => [
        'shipping.table.enabled' => '1', 'shipping.free_over' => '', 'shipping.handling_days' => '2', 'payment.installments' => '6', 'payment.demo.enabled' => '1', 'order.pending_hours' => '48',
    ],
    'faq' => [
        ['Como escolho o tamanho?', 'Cada roupa tem uma tabela de medidas. Compare com uma peça sua que veste bem.'],
        ['Posso trocar?', 'Pode, em até 30 dias depois do recebimento, com a peça sem uso e com etiqueta.'],
        ['Quando chega?', 'O prazo aparece ao informar o CEP e já inclui a separação do pedido.'],
    ],
    'pages' => [
        'sobre' => ['Sobre', '<p>Loja de exemplo do layout Moda e acessórios. A marca e os produtos são fictícios.</p>'],
        'trocas-e-devolucoes' => ['Trocas e devoluções', '<p>Compras pela internet podem ser devolvidas em até 7 dias corridos depois do recebimento. A troca de tamanho vale por 30 dias.</p>'],
        'privacidade' => ['Privacidade', '<p>Usamos seus dados para processar e entregar o pedido.</p>'],
        'termos' => ['Termos de compra', '<p>O pedido é confirmado depois da aprovação do pagamento.</p>'],
    ],
];
