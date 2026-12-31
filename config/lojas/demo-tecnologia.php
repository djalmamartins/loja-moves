<?php

/** Loja de exemplo do layout Tecnologia. Marca, produtos e preços são fictícios. */
return [
    'order_prefix' => 'B',
    // Layout que já vem publicado na instalação. Depois disso o painel manda.
    'layout' => 'tecnologia',
    'brand' => [
        'name' => 'Bitola',
        'tagline' => 'Eletrônicos e acessórios para trabalhar, jogar e ouvir.',
        'logo' => 'brand/demo-tecnologia/logo.svg',
        'logo_dark' => 'brand/demo-tecnologia/logo-escuro.svg',
        'symbol' => 'brand/demo-tecnologia/simbolo.svg',
        'theme' => ['primary' => '#14314f', 'primary-dark' => '#0c2036', 'accent' => '#ff7a1a', 'on-primary' => '#ffffff', 'on-accent' => '#1a0d02', 'ink' => '#101c2b', 'muted' => '#56647a', 'line' => '#dbe2ea', 'paper' => '#ffffff', 'wash' => '#eef2f5', 'footer' => '#0c2036', 'radius' => '10px'],
        'site' => ['site_name' => 'Bitola', 'site_title' => 'Bitola: eletrônicos e acessórios', 'site_desc' => 'Fones, teclados, celulares e acessórios com ficha técnica completa.', 'mail_name' => 'Bitola'],
    ],
    'texts' => [
        'topbar' => 'Frete grátis em compras a partir de R$ 299', 'featured_eyebrow' => '', 'featured' => 'Mais procurados', 'latest_eyebrow' => '', 'latest' => 'Chegaram agora',
        'newsletter' => 'Ofertas por e-mail', 'newsletter_text' => 'Um aviso quando o preço cair ou um produto voltar.', 'search' => 'Busque por produto, marca ou modelo',
    ],
    'banners' => [
        ['title' => 'Som para / a casa toda', 'text' => 'Caixas que tocam até 18 horas longe da tomada', 'button' => 'Ver caixas', 'link' => '/categoria/audio', 'image' => 'brand/demo-tecnologia/banner-som.webp', 'tone' => 'light'],
        ['title' => 'Três câmeras / no bolso', 'text' => 'Tela de 120 Hz, bateria para o dia', 'button' => 'Ver celulares', 'link' => '/categoria/celulares-e-relogios', 'image' => 'brand/demo-tecnologia/banner-celular.webp', 'tone' => 'light'],
    ],
    'benefits' => [
        ['truck', 'Frete grátis', 'a partir de R$ 299'], ['card', 'Até 10 vezes', 'no cartão de crédito'], ['shield', 'Garantia de 1 ano', 'em todos os produtos'], ['swap', '7 dias para devolver', 'sem explicar o motivo'],
    ],
    'options' => [
        'Cor' => [
            'values' => ['Preto', 'Branco', 'Azul', 'Grafite', 'Areia'],
            'swatches' => ['Preto' => '#1c1f26', 'Branco' => '#f4f5f7', 'Azul' => '#1f4a80', 'Grafite' => '#4a5261', 'Areia' => '#e6d9c6'],
            'mercadolivre' => 'COLOR',
        ],
        'Armazenamento' => ['values' => ['128 GB', '256 GB', '512 GB']],
        'Capacidade' => ['values' => ['10.000 mAh', '20.000 mAh']],
    ],
    'attributes' => [
        'modelo' => ['label' => 'Modelo', 'hint' => 'BT-200'], 'conexao' => ['label' => 'Conexão', 'hint' => 'Bluetooth 5.3, USB-C'], 'bateria' => ['label' => 'Bateria', 'hint' => 'Até 30 horas'],
        'tela' => ['label' => 'Tela', 'hint' => '6,5 polegadas'], 'compatibilidade' => ['label' => 'Compatível com', 'hint' => 'Windows, macOS, Android'], 'na-caixa' => ['label' => 'Na caixa', 'hint' => 'Cabo USB-C, manual'], 'garantia' => ['label' => 'Garantia', 'hint' => '12 meses'],
    ],
    'settings' => [
        'shipping.table.enabled' => '1', 'shipping.free_over' => '299,00', 'shipping.handling_days' => '1', 'payment.installments' => '10', 'payment.pix.discount' => '5', 'payment.demo.enabled' => '1', 'order.pending_hours' => '48',
    ],
    'faq' => [
        ['Como funciona a garantia?', 'São 12 meses a partir da entrega. Fale com a gente com o número do pedido e combinamos a coleta.'],
        ['O produto vem com nota?', 'Sim, a nota fiscal segue junto com o pedido.'],
        ['Posso devolver?', 'Pode, em até 7 dias corridos depois do recebimento, com todos os itens da caixa.'],
    ],
    'pages' => [
        'sobre' => ['Sobre', '<p>Loja de exemplo do layout Tecnologia. A marca e os produtos são fictícios.</p>'],
        'trocas-e-devolucoes' => ['Trocas e devoluções', '<p>Compras pela internet podem ser devolvidas em até 7 dias corridos depois do recebimento.</p>'],
        'privacidade' => ['Privacidade', '<p>Usamos seus dados para processar e entregar o pedido.</p>'],
        'termos' => ['Termos de compra', '<p>O pedido é confirmado depois da aprovação do pagamento.</p>'],
    ],
];
