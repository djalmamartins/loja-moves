<?php

/** Segundo nicho, usado para provar que o núcleo não depende de moda. Marca fictícia. */
return [
    'order_prefix' => 'C',
    'brand' => [
        'name' => 'Café Serra Alta',
        'tagline' => 'Torra da semana',
        'logo' => 'brand/cafe-serra/logo.svg',
        'logo_dark' => 'brand/cafe-serra/logo-escuro.svg',
        'symbol' => 'brand/cafe-serra/simbolo.svg',
        'theme' => [
            'primary' => '#1f4d3a', 'primary-dark' => '#12301f', 'accent' => '#e8683f', 'on-primary' => '#ffffff', 'on-accent' => '#1b0d07',
            'ink' => '#1c211d', 'muted' => '#5e6760', 'line' => '#d9dfd8', 'paper' => '#ffffff', 'wash' => '#eff3ee', 'footer' => '#0c1f15', 'hero-back' => '#12301f',
            'display' => "'Archivo', sans-serif", 'display-stretch' => '88%', 'display-weight' => '650', 'display-case' => 'none', 'radius' => '14px',
        ],
        'site' => ['site_name' => 'Café Serra Alta', 'site_title' => 'Café Serra Alta: grãos especiais', 'site_desc' => 'Cafés especiais torrados toda semana, em grão ou moídos para o seu método.', 'mail_name' => 'Café Serra Alta'],
    ],
    'texts' => [
        'topbar' => 'Frete grátis em compras a partir de R$ 180', 'featured' => 'Torra desta semana', 'latest' => 'Todos os cafés',
        'latest_eyebrow' => 'Catálogo', 'featured_eyebrow' => 'Saiu do torrador', 'newsletter' => 'Aviso de torra', 'newsletter_text' => 'Receba um e-mail quando sair café novo.',
        'manifesto_title' => 'Da fazenda à xícara', 'manifesto' => 'Compramos direto de quem planta e torramos em lotes pequenos.', 'search' => 'Buscar café',
    ],
    'benefits' => [
        ['truck', 'Envio em até 2 dias', 'O café sai logo depois da torra'], ['pix', 'Pague com Pix ou cartão', 'Você escolhe no fechamento'], ['swap', 'Chegou errado?', 'A gente troca o pacote'], ['shield', 'Compra segura', 'Seus dados protegidos'],
    ],
    'options' => [
        'Peso' => ['values' => ['250 g', '500 g', '1 kg']],
        'Moagem' => ['values' => ['Em grão', 'Espresso', 'Coado', 'Prensa francesa']],
    ],
    'attributes' => [
        'origem' => ['label' => 'Origem', 'hint' => 'Sul de Minas'], 'variedade' => ['label' => 'Variedade', 'hint' => 'Catuaí amarelo'],
        'torra' => ['label' => 'Torra', 'hint' => 'Média'], 'notas' => ['label' => 'Notas', 'hint' => 'Chocolate, caramelo'], 'validade' => ['label' => 'Validade', 'hint' => '90 dias'],
    ],
    'settings' => [
        'shipping.table.enabled' => '1', 'shipping.free_over' => '180,00', 'shipping.handling_days' => '2', 'payment.installments' => '3', 'payment.demo.enabled' => '1', 'order.pending_hours' => '24',
    ],
    'faq' => [['O café vem moído?', 'Você escolhe: em grão ou moído para o seu método.'], ['Quando foi torrado?', 'A data da torra vem impressa no pacote.']],
    'pages' => ['sobre' => ['Sobre', '<p>Marca de demonstração do segundo perfil de loja.</p>'], 'trocas-e-devolucoes' => ['Trocas e devoluções', '<p>Compras pela internet podem ser devolvidas em até 7 dias corridos depois do recebimento.</p>'], 'privacidade' => ['Privacidade', '<p>Usamos seus dados para processar e entregar o pedido.</p>'], 'termos' => ['Termos de compra', '<p>O pedido é confirmado depois da aprovação do pagamento.</p>']],
];
