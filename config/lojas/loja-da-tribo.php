<?php

/**
 * Perfil da Loja da Tribo: moda de rua e skate.
 *
 * Tudo o que diferencia esta loja de outra feita com o mesmo núcleo mora aqui.
 * Para abrir um novo nicho, copie este arquivo e mude STORE_PROFILE no .env.
 */
return [
    'order_prefix' => 'T',

    'brand' => [
        'name' => 'Loja da Tribo',
        'tagline' => 'Mais que uma loja, um estilo de vida.',
        // Caminhos a partir de container/web/loja/v1/assets/
        'logo' => 'brand/loja-da-tribo/logo.svg',
        // Versão para fundos escuros, usada no rodapé.
        'logo_dark' => 'brand/loja-da-tribo/logo-escuro.svg',
        'symbol' => 'brand/loja-da-tribo/simbolo.svg',
        'theme' => [
            'primary' => '#4d2575', 'primary-dark' => '#381955', 'secondary' => '#763da0', 'accent' => '#ffc600', 'on-primary' => '#ffffff', 'on-accent' => '#101414',
            'ink' => '#101414', 'muted' => '#5f6166', 'line' => '#e2e2e4', 'paper' => '#ffffff', 'wash' => '#f5f5f5', 'footer' => '#101414',
            'body' => "'Inter', system-ui, sans-serif", 'display' => "'Montserrat', sans-serif", 'display-stretch' => '100%', 'display-weight' => '850', 'display-case' => 'uppercase', 'radius' => '6px',
            // Letra de grafite das chamadas e o tom do texto sobre as fotos de destaque.
            'script' => "'Road Rage', cursive", 'script-weight' => '400', 'script-turn' => '-5deg', 'script-size' => '1.36', 'hero-ink' => '#101414', 'hero-mark' => '#4d2575',
        ],
        // Fontes carregadas antes do texto aparecer.
        'fonts' => ['inter.woff2', 'montserrat.woff2', 'road-rage.woff2'],
        // Gravado em settings na instalação; depois disso o painel manda.
        'site' => [
            'site_name' => 'Loja da Tribo', 'site_title' => 'Loja da Tribo: tênis, roupas e skate',
            'site_desc' => 'Tênis, camisetas, moletons, bonés e skates para quem vive o skate e a cultura de rua. Envio para todo o Brasil.',
            'mail_name' => 'Loja da Tribo',
        ],
    ],

    'texts' => [
        'topbar' => 'Frete grátis em compras a partir de R$ 299',
        'featured_eyebrow' => 'Em destaque',
        'featured' => 'Escolhidos pela tribo',
        'latest_eyebrow' => 'Lançamentos',
        'latest' => 'Chegou na tribo',
        'newsletter' => 'Faça parte / da nossa tribo',
        'newsletter_text' => 'Receba novidades, ofertas exclusivas e lançamentos.',
        'social' => '#LOJADATRIBO',
        'social_text' => 'Compartilhe seu estilo com a gente',
        'signature' => 'Tribo / sempre',
        'search' => 'O que você procura?',
    ],

    /** Chamadas no meio da página inicial: título, texto, botão, endereço, imagem e tom do texto. */
    'banners' => [
        ['title' => 'Tênis que contam histórias', 'link' => '/categoria/tenis', 'image' => 'brand/loja-da-tribo/chamada-tenis.webp', 'image_mobile' => 'brand/loja-da-tribo/chamada-tenis-celular.webp', 'whole' => true],
    ],
    'newsletter_image' => 'brand/loja-da-tribo/mural-tribo.webp',
    /** Arte no lado direito do rodapé, enquanto a assinatura for a dos textos acima. */
    'signature_image' => 'brand/loja-da-tribo/assinatura.webp',

    /** Fotos ao lado da hashtag. Sem esta lista, entram as fotos dos produtos. */
    'gallery' => [
        ['image' => 'brand/loja-da-tribo/mural-1.webp', 'link' => '/loja'],
        ['image' => 'brand/loja-da-tribo/mural-2.webp', 'link' => '/categoria/roupas'],
        ['image' => 'brand/loja-da-tribo/mural-3.webp', 'link' => '/categoria/camisetas'],
        ['image' => 'brand/loja-da-tribo/mural-4.webp', 'link' => '/categoria/tenis'],
        ['image' => 'brand/loja-da-tribo/mural-5.webp', 'link' => '/categoria/bones'],
        ['image' => 'brand/loja-da-tribo/mural-6.webp', 'link' => '/categoria/skate'],
    ],

    /** Vitrines da página inicial que ficam numa fileira só, passando para o lado quando não cabem. */
    'carousels' => ['latest'],

    /** Como as marcas aparecem na página Marcas. O nome é o do campo Marca dos produtos. */
    'brands' => [
        'Tribo' => ['image' => 'brand/loja-da-tribo/marca-tribo.webp', 'text' => 'Tênis, roupas, acessórios e skate com o símbolo da tribo.', 'position' => 1],
        'Asfalto' => ['image' => 'brand/loja-da-tribo/marca-asfalto.webp', 'text' => 'Camisetas, bonés e skates com a coroa e a cidade na estampa.', 'position' => 2],
    ],

    'benefits' => [
        ['truck', 'Frete grátis', 'acima de R$ 299,00'],
        ['shield', 'Compra segura', 'Seus dados protegidos'],
        ['card', 'Pix, boleto ou cartão', 'em até 6 vezes'],
        ['box', 'Troca fácil', 'em até 30 dias'],
    ],

    /** Como as peças variam. A ordem dos valores define a ordem dos botões na página do produto. */
    'options' => [
        'Cor' => [
            'values' => ['Preto', 'Branco', 'Roxo', 'Amarelo', 'Laranja', 'Vermelho', 'Vinho', 'Cinza', 'Cru', 'Camuflado', 'Roxo e branco', 'Roxo e preto', 'Preto e branco'],
            'swatches' => ['Preto' => '#17131a', 'Branco' => '#ffffff', 'Roxo' => '#4d2575', 'Amarelo' => '#ffc600', 'Cinza' => '#5a555e', 'Cru' => '#efe8da', 'Camuflado' => '#5d6148',
                'Laranja' => '#f58220', 'Vermelho' => '#d01217', 'Vinho' => '#5a1224', 'Roxo e branco' => 'linear-gradient(90deg, #4d2575 50%, #ffffff 50%)', 'Roxo e preto' => 'linear-gradient(90deg, #4d2575 50%, #17131a 50%)', 'Preto e branco' => 'linear-gradient(90deg, #17131a 50%, #ffffff 50%)'],
            'mercadolivre' => 'COLOR',
        ],
        'Tamanho' => [
            'values' => ['PP', 'P', 'M', 'G', 'GG', 'XG', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44', 'Único'],
            'mercadolivre' => 'SIZE',
        ],
    ],

    /** Características exibidas na ficha do produto e no cadastro do painel. */
    'attributes' => [
        'material' => ['label' => 'Composição', 'hint' => '100% algodão'],
        'modelagem' => ['label' => 'Modelagem', 'hint' => 'Oversized, regular'],
        'genero' => ['label' => 'Gênero', 'hint' => 'Unissex'],
        'cuidados' => ['label' => 'Cuidados', 'hint' => 'Lavar do avesso em água fria'],
    ],

    /** Valores iniciais. O que for salvo em Integrações, no painel, tem precedência. */
    'settings' => [
        'shipping.table.enabled' => '1',
        'shipping.free_over' => '299,00',
        'shipping.handling_days' => '2',
        // Jadlog .Package e .Com, pelo Melhor Envio.
        'shipping.melhorenvio.services' => '3,4',
        'payment.installments' => '6',
        'payment.demo.enabled' => '1',
        'order.pending_hours' => '48',
        'channel.mercadolivre.fee_percent' => '0',
        'channel.mercadolivre.fee_fixed' => '0',
    ],

    'faq' => [
        ['Qual é o prazo de entrega?', 'O prazo aparece ao informar o CEP no carrinho. Ele já inclui o tempo de separação do pedido.'],
        ['Como escolho o tamanho?', 'Cada produto tem uma tabela de medidas em centímetros. Compare com uma peça sua que veste bem.'],
        ['Posso trocar se não servir?', 'Pode. A troca de tamanho vale por 30 dias depois do recebimento. Para devolver a compra e receber o valor de volta, o prazo é de 7 dias corridos.'],
        ['Quando meu pedido é enviado?', 'Depois da confirmação do pagamento. Você recebe um e-mail com o código de rastreio.'],
    ],

    /** Páginas iniciais, editáveis em Páginas no painel. Revise os textos antes de publicar a loja. */
    'pages' => [
        'sobre' => ['Sobre a tribo', '<p>A Loja da Tribo nasceu do skate e da cultura de rua. Cada peça é pensada para quem passa o dia fora: na pista, no trampo, no rolê.</p><p>Edite este texto em Páginas, no painel, e conte a sua história.</p>'],
        'trocas-e-devolucoes' => ['Trocas e devoluções', '<h2>Desistência</h2><p>Compras feitas pela internet podem ser devolvidas em até 7 dias corridos depois do recebimento, sem precisar explicar o motivo, conforme o artigo 49 do Código de Defesa do Consumidor. Devolvemos o valor total, incluindo o frete da entrega.</p><h2>Troca de tamanho</h2><p>Você tem até 30 dias depois do recebimento. A peça precisa estar sem uso e com etiqueta. Fale com a gente informando o número do pedido.</p><h2>Defeito</h2><p>Você tem até 90 dias para reclamar de defeitos em roupas e calçados. A loja cuida da coleta e da troca.</p>'],
        'privacidade' => ['Privacidade', '<p>Usamos seus dados para processar o pedido, entregar a compra, emitir a nota fiscal e responder você. Compartilhamos o necessário com o meio de pagamento e com a transportadora.</p><p>Se você se cadastrar nas novidades, guardamos seu e-mail para enviar ofertas e lançamentos. Para sair da lista, é só pedir.</p><p>Se você deixar seu e-mail no fechamento e não terminar a compra, podemos enviar um lembrete do carrinho. Depois da entrega, podemos pedir sua avaliação. Todo e-mail desses tem um link para parar de receber.</p><p>Se você girar uma roleta ou pegar um cupom de presente, guardamos seu e-mail e dados técnicos do acesso para entregar o prêmio e evitar participação repetida. Só enviamos ofertas se você marcar a caixa que pede isso.</p><p>Os cookies essenciais cuidam do carrinho, do acesso à conta e da segurança dos formulários. Cookies de medição de visitas e anúncios, do Google, da Meta, do TikTok e do Pinterest, só funcionam se você aceitar, e a escolha pode ser mudada no rodapé.</p><p>Você pode pedir acesso, correção ou exclusão dos seus dados pelos nossos canais de atendimento. Alguns registros de compra são mantidos pelo prazo que a lei fiscal exige.</p>'],
        'termos' => ['Termos de compra', '<p>Os preços valem enquanto o produto estiver disponível. O pedido é confirmado depois da aprovação do pagamento e o estoque fica reservado até o prazo informado no fechamento.</p><p>Se o pagamento não for confirmado dentro do prazo, o pedido é cancelado automaticamente e nada é cobrado.</p>'],
    ],
];
