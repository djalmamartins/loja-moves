<?php

/** Loja de exemplo do layout Moda praia. Marca, produtos e preços são fictícios. */
return [
    'order_prefix' => 'M',
    // Layout que já vem publicado na instalação. Depois disso o painel manda.
    'layout' => 'praia',
    'brand' => [
        'name' => 'Maré de Dentro',
        'tagline' => 'Loja de exemplo, com marca e produtos fictícios.',
        'logo' => 'brand/demo-praia/logo.svg',
        'logo_dark' => 'brand/demo-praia/logo-escuro.svg',
        'symbol' => 'brand/demo-praia/simbolo.svg',
        'theme' => ['primary' => '#000000', 'primary-dark' => '#2b2b2b', 'accent' => '#000000', 'on-primary' => '#ffffff', 'on-accent' => '#ffffff', 'ink' => '#111111', 'muted' => '#5c5c5c', 'line' => '#e6e6e6', 'paper' => '#ffffff', 'wash' => '#f4f3f1', 'footer' => '#000000', 'radius' => '0px'],
        'site' => ['site_name' => 'Maré de Dentro', 'site_title' => 'Maré de Dentro: biquínis, maiôs e saídas de praia', 'site_desc' => 'Loja de exemplo do layout Moda praia.', 'mail_name' => 'Maré de Dentro'],
    ],
    'texts' => [
        'topbar' => 'Loja de exemplo: marca e produtos fictícios', 'featured_eyebrow' => '', 'featured' => 'Destaques', 'latest_eyebrow' => '', 'latest' => 'Novidades',
        'newsletter' => 'Newsletter', 'newsletter_text' => 'Receba novidades e promoções', 'search' => 'O que deseja procurar?',
    ],
    'benefits' => [
        ['shield', 'Compra segura', 'seus dados protegidos'], ['truck', 'Entrega na sua casa', 'calcule pelo CEP'], ['card', 'Pix e cartão', 'você escolhe'], ['swap', '7 dias para devolver', 'compras pela internet'],
    ],
    'options' => [
        'Cor' => ['values' => ['Verde', 'Coral', 'Preto', 'Areia', 'Cru', 'Estampado'], 'swatches' => ['Verde' => '#1f6f63', 'Coral' => '#e2553f', 'Preto' => '#222222', 'Areia' => '#c9b48f', 'Cru' => '#f0e4cd'], 'mercadolivre' => 'COLOR'],
        'Tamanho' => ['values' => ['PP', 'P', 'M', 'G', 'GG'], 'mercadolivre' => 'SIZE'],
    ],
    'attributes' => [
        'tecido' => ['label' => 'Tecido', 'hint' => '82% poliamida, 18% elastano'], 'forro' => ['label' => 'Forro', 'hint' => 'Com forro'], 'bojo' => ['label' => 'Bojo', 'hint' => 'Removível'],
        'cobertura' => ['label' => 'Cobertura', 'hint' => 'Média'], 'medidas' => ['label' => 'Medidas', 'hint' => '100 x 150 cm'], 'cuidados' => ['label' => 'Cuidados', 'hint' => 'Lavar à mão, secar à sombra'],
    ],
    'settings' => [
        'shipping.table.enabled' => '1', 'shipping.free_over' => '', 'shipping.handling_days' => '2', 'payment.installments' => '5', 'payment.pix.discount' => '5', 'payment.demo.enabled' => '1', 'order.pending_hours' => '48',
    ],
    'faq' => [
        ['Como escolho o tamanho?', 'Cada peça tem uma tabela de medidas. Compare com uma peça sua que veste bem.'],
        ['Posso trocar?', 'Compras pela internet podem ser devolvidas em até 7 dias corridos depois do recebimento.'],
        ['Quando chega?', 'O prazo aparece ao informar o CEP e já inclui a separação do pedido.'],
    ],
    'pages' => [
        'sobre' => ['Sobre a loja', '<p>Loja de exemplo do layout Moda praia. A marca e os produtos são fictícios.</p>'],
        'trocas-e-devolucoes' => ['Trocas e devoluções', '<p>Compras pela internet podem ser devolvidas em até 7 dias corridos depois do recebimento.</p>'],
        'privacidade' => ['Privacidade', '<p>Usamos seus dados para processar e entregar o pedido.</p>'],
        'termos' => ['Termos de compra', '<p>O pedido é confirmado depois da aprovação do pagamento.</p>'],
    ],
];
