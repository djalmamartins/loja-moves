<?php

/**
 * Ponto de partida neutro para uma loja criada pela plataforma. Não fala de nenhum ramo: categorias, opções e textos
 * do ramo vêm do modelo escolhido, e o nome e o logo entram na criação da loja.
 */
return [
    'order_prefix' => 'P',
    'brand' => [
        'name' => 'Minha loja',
        'tagline' => '',
        'logo' => 'brand/nova-loja/logo.svg',
        'logo_dark' => 'brand/nova-loja/logo-escuro.svg',
        'symbol' => 'brand/nova-loja/simbolo.svg',
        'theme' => [
            'primary' => '#1f3a5f', 'primary-dark' => '#142840', 'accent' => '#ffb020', 'on-primary' => '#ffffff', 'on-accent' => '#1c1405',
            'ink' => '#161c26', 'muted' => '#5a6372', 'line' => '#dfe3ea', 'paper' => '#ffffff', 'wash' => '#f3f5f8', 'footer' => '#142840', 'hero-back' => '#142840',
            'display' => "'Archivo', sans-serif", 'display-stretch' => '100%', 'display-weight' => '700', 'display-case' => 'none', 'radius' => '8px',
        ],
        'site' => ['site_name' => 'Minha loja', 'site_title' => 'Minha loja', 'site_desc' => '', 'mail_name' => 'Minha loja'],
    ],
    'texts' => [
        'topbar' => '', 'featured_eyebrow' => '', 'featured' => 'Destaques', 'latest_eyebrow' => '', 'latest' => 'Novidades',
        'newsletter' => 'Receba as novidades', 'newsletter_text' => 'Lançamentos e ofertas no seu e-mail.', 'search' => 'O que você procura?',
    ],
    'benefits' => [
        ['truck', 'Entrega na sua casa', 'calcule pelo CEP'], ['card', 'Pix e cartão', 'pagamento protegido'], ['swap', '7 dias para devolver', 'compras pela internet'], ['user', 'Fale com a gente', 'antes e depois da compra'],
    ],
    'options' => [],
    'attributes' => [],
    'settings' => ['shipping.handling_days' => '2', 'payment.installments' => '1', 'order.pending_hours' => '48'],
    'faq' => [
        ['Qual é o prazo de entrega?', 'O prazo aparece ao informar o CEP no carrinho. Ele já inclui o tempo de separação do pedido.'],
        ['Quando meu pedido é enviado?', 'Depois da confirmação do pagamento. Você recebe um e-mail com o código de rastreio.'],
        ['Posso devolver?', 'Pode, em até 7 dias corridos depois do recebimento.'],
    ],
    'pages' => [
        'sobre' => ['Sobre a loja', '<p>Conte aqui a história da sua loja. Este texto é editado em Páginas, no painel.</p>'],
        'trocas-e-devolucoes' => ['Trocas e devoluções', '<p>Compras feitas pela internet podem ser devolvidas em até 7 dias corridos depois do recebimento, sem precisar explicar o motivo, conforme o artigo 49 do Código de Defesa do Consumidor.</p>'],
        'privacidade' => ['Privacidade', '<p>Usamos seus dados para processar o pedido, entregar a compra, emitir a nota fiscal e responder você. Compartilhamos o necessário com o meio de pagamento e com a transportadora.</p><p>Se você se cadastrar nas novidades, guardamos seu e-mail para enviar ofertas e lançamentos. Se deixar seu e-mail no fechamento e não terminar a compra, podemos enviar um lembrete do carrinho. Depois da entrega, podemos pedir sua avaliação. Todo e-mail desses tem um link para parar de receber.</p><p>Se você girar uma roleta ou pegar um cupom de presente, guardamos seu e-mail e dados técnicos do acesso para entregar o prêmio e evitar participação repetida. Só enviamos ofertas se você marcar a caixa que pede isso.</p><p>Os cookies essenciais cuidam do carrinho, do acesso à conta e da segurança dos formulários. Cookies de medição de visitas e anúncios, do Google, da Meta, do TikTok e do Pinterest, só funcionam se você aceitar.</p><p>Você pode pedir acesso, correção ou exclusão dos seus dados pelos nossos canais de atendimento.</p>'],
        'termos' => ['Termos de compra', '<p>Os preços valem enquanto o produto estiver disponível. O pedido é confirmado depois da aprovação do pagamento. Se o pagamento não for confirmado dentro do prazo, o pedido é cancelado automaticamente e nada é cobrado.</p>'],
    ],
];
