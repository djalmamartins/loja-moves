<?php

/**
 * O que o site de vendas mostra enquanto ninguém mudou pelo painel da Moves, em Site.
 *
 * Só entra aqui o que o sistema faz hoje. Preços e limites vêm do cadastro de planos.
 */
return [
    'inicio' => [
        'title' => 'Uma loja pronta para o que você vende',
        'text' => 'Escolha o seu ramo e comece com o layout, as cores e as categorias no lugar. O resto você muda pelo painel, sem programar.',
        'button' => 'Criar minha loja',
        'panel_title' => 'O dia a dia da loja num painel só',
        'panel_text' => 'Produtos, pedidos, página inicial e relatórios ficam no mesmo lugar.',
        'panel' => [
            ['title' => 'Monte a página vendo a loja', 'text' => 'Ligue, desligue e troque a ordem das seções com a prévia ao lado, no computador e no celular.', 'image' => 'pagina-inicial'],
            ['title' => 'Cuide dos produtos', 'text' => 'Preço, estoque, cores e tamanhos. Dá para alterar vários de uma vez e desfazer.', 'image' => 'produtos'],
            ['title' => 'Acompanhe cada pedido', 'text' => 'Do pagamento à entrega, com a situação de todos na mesma lista.', 'image' => 'pedidos'],
            ['title' => 'Veja o que vende', 'text' => 'Vendas por dia, valor médio do pedido e produtos mais vendidos, contra o período anterior.', 'image' => 'relatorios'],
        ],
        'demo' => [],
        'end_title' => 'Qual loja você vai abrir?',
        'end_text' => 'Escolha um layout e comece por ele. Trocar depois não apaga nada.',
    ],
    'recursos' => [
        'title' => 'Tudo o que a sua loja já traz',
        'text' => 'Cada recurso é ligado pelo painel quando você precisar dele.',
        'items' => [
            ['group' => 'Vitrine', 'title' => 'Layouts por ramo', 'text' => 'Troque telas, cores e letras com prévia. Produtos e textos continuam os mesmos.'],
            ['group' => 'Vitrine', 'title' => 'Editor da página inicial', 'text' => 'Seções que você adiciona, repete e ordena vendo a loja ao lado.'],
            ['group' => 'Vitrine', 'title' => 'Visual com prévia', 'text' => 'Logo, cores e letras mudam na loja só quando você publica.'],
            ['group' => 'Vitrine', 'title' => 'Banners com data', 'text' => 'Escolha o dia de entrar e de sair, com imagem própria para o celular.'],
            ['group' => 'Vitrine', 'title' => 'Páginas de campanha', 'text' => 'Monte uma página para cada anúncio com o mesmo editor.'],
            ['group' => 'Vitrine', 'title' => 'Menu grande', 'text' => 'Categorias, subcategorias, marcas e banner no mesmo menu.'],
            ['group' => 'Vitrine', 'title' => 'Reels', 'text' => 'Vídeos em pé que tocam na página inicial, com até cinco produtos em cada um.'],
            ['group' => 'Vitrine', 'title' => 'Página de vídeos', 'text' => 'Todos os Reels numa página, separados por tema. O painel mostra vistos, cliques e vendas de cada um.'],
            ['group' => 'Vitrine', 'title' => 'Blog e páginas', 'text' => 'Notícias, perguntas frequentes e páginas institucionais.'],
            ['group' => 'Venda', 'title' => 'Cores e tamanhos', 'text' => 'Cada variação com foto, preço e estoque próprios, e tabela de medidas.'],
            ['group' => 'Venda', 'title' => 'Compra sem conta', 'text' => 'O cliente fecha o pedido só com os dados da entrega.'],
            ['group' => 'Venda', 'title' => 'Cupons', 'text' => 'Desconto em porcentagem ou em valor, com limite de uso.'],
            ['group' => 'Venda', 'title' => 'Kits e compre junto', 'text' => 'De dois a seis produtos com preço de conjunto.'],
            ['group' => 'Venda', 'title' => 'Monte seu conjunto', 'text' => 'O cliente junta peças de categorias diferentes com o desconto que você definir.'],
            ['group' => 'Venda', 'title' => 'Desconto progressivo', 'text' => 'O carrinho mostra quanto falta para o próximo desconto.'],
            ['group' => 'Venda', 'title' => 'Ofertas com hora marcada', 'text' => 'A promoção começa e termina sozinha no minuto certo.'],
            ['group' => 'Venda', 'title' => 'Brinde por valor', 'text' => 'O presente entra no pedido quando a compra atinge o valor.'],
            ['group' => 'Venda', 'title' => 'Cashback', 'text' => 'Parte da compra vira saldo para a próxima.'],
            ['group' => 'Venda', 'title' => 'Atacado', 'text' => 'Preço próprio para revendedores que você aprova.'],
            ['group' => 'Clientes', 'title' => 'Roleta de cupons', 'text' => 'O visitante deixa o e-mail, gira e ganha um cupom para usar na loja.'],
            ['group' => 'Clientes', 'title' => 'Redes e anúncios', 'text' => 'Suas redes e os códigos do Google, da Meta, do TikTok e do Pinterest numa tela só.'],
            ['group' => 'Clientes', 'title' => 'Avaliações', 'text' => 'Só quem recebeu o pedido avalia, e você aprova antes de aparecer.'],
            ['group' => 'Clientes', 'title' => 'Avise-me quando chegar', 'text' => 'Quem queria um produto esgotado recebe um e-mail na volta do estoque.'],
            ['group' => 'Clientes', 'title' => 'Lembrete de carrinho', 'text' => 'Um e-mail para quem parou no meio da compra, com cupom se você quiser.'],
            ['group' => 'Clientes', 'title' => 'Ficha do cliente', 'text' => 'Compras, total gasto e última compra, com ou sem conta.'],
            ['group' => 'Clientes', 'title' => 'Textos dos e-mails', 'text' => 'Escreva os avisos do pedido com as suas palavras.'],
            ['group' => 'Gestão', 'title' => 'Alterar vários produtos', 'text' => 'Preço, estoque, situação e categoria de uma vez, com conferência e desfazer.'],
            ['group' => 'Gestão', 'title' => 'Relatórios', 'text' => 'Vendas por período, produtos mais vendidos e planilhas para baixar.'],
            ['group' => 'Gestão', 'title' => 'Saída e etiquetas', 'text' => 'Separe com leitor de código de barras, registre quem despachou e imprima etiquetas de produto e de envio.'],
            ['group' => 'Gestão', 'title' => 'Nota fiscal no pedido', 'text' => 'Guarde a nota que você emitiu, e o cliente baixa na página do pedido.'],
            ['group' => 'Gestão', 'title' => 'Entrega do seu jeito', 'text' => 'Tabela de frete por estado e peso, e retirada no local.'],
            ['group' => 'Gestão', 'title' => 'Buscas sem resultado', 'text' => 'Descubra o que os clientes procuram e a loja ainda não tem.'],
            ['group' => 'Gestão', 'title' => 'Equipe com permissões', 'text' => 'Cada pessoa vê só as telas que precisa.'],
            ['group' => 'Gestão', 'title' => 'Login em duas etapas', 'text' => 'Senha e código do celular para entrar no painel.'],
        ],
    ],
    'layouts' => [
        'title' => 'Um layout para cada ramo',
        'text' => 'Cada um já vem com cores, letras, textos e categorias do ramo.',
        'featured' => ['alimentacao', 'floricultura', 'pet-shop', 'calcados', 'games', 'livraria', 'automotivo', 'infantil', 'moveis-e-decoracao'],
        'hidden' => [],
    ],
    'portfolio' => [
        'title' => 'Lojas feitas com a Moveshop',
        'text' => 'Cada uma com a sua marca, o seu catálogo e o seu jeito de vender.',
        // As lojas entram pelo painel, com as imagens. Vazio, a página fica fora do site.
        'items' => [],
    ],
    'planos' => [
        'title' => 'Escolha pelo tamanho da sua loja',
        'text' => 'Todos os planos têm os mesmos recursos. O que muda é quantos produtos, quantas pessoas e quantas fotos e vídeos cabem.',
        // Vazio, o plano do meio. "nenhum" não destaca.
        'highlight' => '',
        'highlight_label' => 'Nossa sugestão',
        'common' => ['Layouts grátis de todos os ramos', 'Domínio próprio', 'Editor da página inicial', 'Cupons, kits, ofertas e brindes', 'Pix na sua chave', 'Frete por tabela e retirada no local', 'Avaliações e aviso de estoque', 'Relatórios e planilhas', 'Atacado e cashback'],
        // Zero deixa o plano anual fora do site.
        'annual_discount' => 0,
        // Loja montada pela equipe da Moves. Desligada até a Moves definir o que entra e quanto custa.
        'setup_on' => false,
        'setup_title' => 'Prefere receber a loja montada?',
        'setup_text' => 'Conte o que você vende, e a gente responde com o que dá para fazer.',
        'setup_button' => 'Quero ajuda para montar',
    ],
    'integracoes' => [
        'title' => 'Integrações',
        'text' => 'Veja o que já funciona e o que ainda está em testes.',
        'status' => [],
    ],
    'parceiros' => [
        'on' => true,
        'title' => 'Trabalhe com a Moveshop',
        'text' => 'Você atende lojistas, cria lojas ou conhece quem quer vender pela internet? Conte como podemos trabalhar juntos.',
        'ways' => ['Quero indicar lojistas', 'Monto e cuido de lojas', 'Crio layouts', 'Tenho um sistema para integrar', 'Outra ideia'],
    ],
    'duvidas' => [
        'title' => 'Perguntas frequentes',
        'items' => [
            ['title' => 'Preciso saber programar?', 'text' => 'Não. A loja nasce com o layout do seu ramo, e textos, fotos, cores e produtos mudam pelo painel.'],
            ['title' => 'Posso trocar de layout depois?', 'text' => 'Sim. Você vê o novo layout com os seus produtos antes de publicar e pode voltar ao anterior. Produtos, textos e menus continuam os mesmos.'],
            ['title' => 'Posso usar o meu domínio?', 'text' => 'Sim. A loja começa com um endereço da Moveshop e depois pode atender no seu domínio.'],
            ['title' => 'Como recebo dos clientes?', 'text' => 'Pelo Pix, direto na sua chave: a loja mostra o QR Code e você confirma o recebimento no painel. Cartão e boleto, pelo Mercado Pago, estão em testes.'],
            ['title' => 'E se eu chegar ao limite do plano?', 'text' => 'O que já está na loja continua funcionando. Para cadastrar mais, é só passar para um plano maior. Se faltar só espaço para fotos e vídeos, dá para contratar mais sem trocar de plano.'],
            ['title' => 'A loja funciona no celular?', 'text' => 'Sim. Todos os layouts têm versão para celular, e a prévia do painel mostra as duas.'],
        ],
    ],
    'contato' => [
        'description' => 'Crie sua loja virtual com o layout do seu ramo e cuide de tudo num painel só.',
        'whatsapp' => '', 'email' => '', 'hours' => '', 'instagram' => '',
        // Desligado, os buscadores são avisados para não listar o site.
        'index' => false,
    ],
];
