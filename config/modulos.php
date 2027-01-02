<?php

/**
 * Módulos do CMS. Cada site liga só os que precisa, em Módulos, no painel.
 *
 * Um módulo com 'menu' está pronto. Sem 'menu' e sem 'core', ele aparece na tela como "Em construção" e não pode ser ligado.
 *
 * menu     itens do menu lateral: [chave, endereço, nome, ícone, permissão]
 * painel   endereços do painel que pertencem ao módulo. Desligado, eles param de responder, não só somem do menu
 * publico  endereços do site que pertencem ao módulo
 * precisa  módulos ligados junto. Desligar um deles desliga este
 * core     sempre ligado
 * porSite  a tela cuida de um site por vez: com "Todos os sites" aberto, ela pede para escolher
 * principal só funciona no site principal, por enquanto
 * pacote   módulo com repositório próprio. As tabelas são criadas na primeira vez que alguém liga
 */
$shop = ['principal' => true];

return [
    'partes' => [
        'site' => ['Site', 'O que o visitante vê'],
        'loja' => ['Loja', 'Vender produtos pela internet'],
        'delivery' => ['Delivery', 'Restaurantes, pedidos e entregas'],
        'atendimento' => ['Atendimento', 'Responder clientes e visitantes'],
        'planos' => ['Clientes e planos', 'Vender um sistema por assinatura'],
        'empresa' => ['Minha empresa', 'Finanças, vendas e equipe da sua empresa'],
        'clubes' => ['Clubes e competições', 'Federações e associações'],
        'gestao' => ['Gestão', 'Acessos, segurança e controle'],
    ],

    'modulos' => [
        // Site
        'inicial' => ['parte' => 'site', 'nome' => 'Página inicial', 'icone' => 'home-outline', 'faz' => 'Ordem das partes, textos e fotos da entrada do site.', 'porSite' => true,
            'menu' => [['site-inicio', '/painel/site/inicio', 'Página inicial', 'home-outline', 'slides.manage']], 'painel' => ['/painel/site/inicio']],
        'destaques' => ['parte' => 'site', 'nome' => 'Banners', 'icone' => 'albums-outline', 'faz' => 'Imagens de divulgação, com data para entrar e sair.',
            'menu' => [['slides', '/painel/slides', 'Banners', 'albums-outline', 'slides.manage']], 'painel' => ['/painel/slides', '/painel/slide']],
        'landings' => ['parte' => 'site', 'nome' => 'Landing pages', 'icone' => 'paper-plane-outline', 'faz' => 'Páginas de campanha com endereço próprio.', 'porSite' => true,
            'menu' => [['site-landings', '/painel/site/landing-pages', 'Landing pages', 'paper-plane-outline', 'slides.manage']], 'painel' => ['/painel/site/landing-pages'],
            'publico' => ['/especial']],
        'reels' => $shop + ['parte' => 'site', 'nome' => 'Reels', 'icone' => 'play-circle-outline', 'faz' => 'Vídeos em pé com o produto que aparece neles.', 'precisa' => ['produtos'],
            'menu' => [['reels', '/painel/reels', 'Reels', 'play-circle-outline', 'slides.manage']], 'painel' => ['/painel/reels', '/painel/reel'],
            'publico' => ['/reels']],
        'menus' => ['parte' => 'site', 'nome' => 'Menus', 'icone' => 'list-outline', 'faz' => 'Itens do topo e do rodapé.', 'porSite' => true,
            'menu' => [['site-menus', '/painel/site/menus', 'Menus', 'list-outline', 'pages.manage']], 'painel' => ['/painel/site/menus']],
        'paginas' => ['parte' => 'site', 'nome' => 'Páginas', 'icone' => 'documents-outline', 'faz' => 'Quem somos, contato, políticas e qualquer outra página.',
            'menu' => [['pages', '/painel/pages', 'Páginas', 'documents-outline', 'pages.manage']], 'painel' => ['/painel/pages', '/painel/page'], 'publico' => ['/p']],
        'politicas' => $shop + ['parte' => 'site', 'nome' => 'Políticas', 'icone' => 'shield-checkmark-outline', 'faz' => 'Privacidade, trocas e entrega preenchidas com os dados da loja.', 'precisa' => ['paginas'],
            'menu' => [['loja-politicas', '/painel/loja/politicas', 'Políticas', 'shield-checkmark-outline', 'pages.manage']], 'painel' => ['/painel/loja/politicas']],
        'blog' => ['parte' => 'site', 'nome' => 'Notícias', 'icone' => 'newspaper-outline', 'faz' => 'Artigos com categorias, capa e data para publicar.',
            'menu' => [['blog', '/painel/blog/home', 'Notícias', 'newspaper-outline', 'articles.manage']], 'painel' => ['/painel/blog'],
            'publico' => ['/diario']],
        'faq' => ['parte' => 'site', 'nome' => 'Perguntas frequentes', 'icone' => 'help-circle-outline', 'faz' => 'Dúvidas comuns e respostas.',
            'menu' => [['faqs', '/painel/faqs', 'Perguntas frequentes', 'help-circle-outline', 'faqs.manage']], 'painel' => ['/painel/faqs'], 'publico' => ['/ajuda']],
        'aparencia' => ['parte' => 'site', 'nome' => 'Visual do site', 'icone' => 'color-palette-outline', 'faz' => 'Logo, cores e cantos do site.', 'porSite' => true,
            'menu' => [['site-aparencia', '/painel/site/aparencia', 'Visual', 'color-palette-outline', 'settings.manage']], 'painel' => ['/painel/site/aparencia']],
        'layouts' => $shop + ['parte' => 'site', 'nome' => 'Layouts', 'icone' => 'layers-outline', 'faz' => 'Modelos prontos para trocar o jeito da loja inteira.', 'precisa' => ['aparencia', 'produtos'],
            'menu' => [['site-layouts', '/painel/site/layouts', 'Layouts', 'layers-outline', 'settings.manage']], 'painel' => ['/painel/site/layouts']],
        'enderecos' => $shop + ['parte' => 'site', 'nome' => 'Endereços antigos', 'icone' => 'link-outline', 'faz' => 'Leva quem tem o endereço antigo para a página nova.',
            'menu' => [['loja-enderecos', '/painel/loja/enderecos', 'Endereços antigos', 'link-outline', 'shop.marketing']], 'painel' => ['/painel/loja/enderecos']],
        'servicos' => ['parte' => 'site', 'nome' => 'Serviços', 'icone' => 'sparkles-outline', 'faz' => 'O que a empresa oferece, com foto e texto.'],
        'equipesite' => ['parte' => 'site', 'nome' => 'Equipe no site', 'icone' => 'person-circle-outline', 'faz' => 'Quem aparece na página da equipe, com registro profissional.'],
        'depoimentos' => ['parte' => 'site', 'nome' => 'Depoimentos', 'icone' => 'chatbubbles-outline', 'faz' => 'O que os clientes dizem, com aprovação antes de publicar.'],
        'formularios' => ['parte' => 'site', 'nome' => 'Formulários', 'icone' => 'clipboard-outline', 'faz' => 'Orçamento, inscrição ou currículo sem programar.'],
        'google' => ['parte' => 'site', 'nome' => 'Google', 'icone' => 'search-outline', 'faz' => 'Texto que sai no Google em cada página.'],
        'privacidade' => ['parte' => 'site', 'nome' => 'Privacidade e cookies', 'icone' => 'shield-checkmark-outline', 'faz' => 'Aviso de cookies, políticas e pedidos de dados.'],

        // Loja
        'pedidos' => $shop + ['parte' => 'loja', 'nome' => 'Pedidos', 'icone' => 'receipt-outline', 'faz' => 'Do pagamento até a entrega, com rastreio e resumo de vendas.',
            'menu' => [['loja-pedidos', '/painel/loja/pedidos', 'Pedidos', 'receipt-outline', 'shop.orders']], 'painel' => ['/painel/loja', '/painel/loja/pedidos', '/painel/loja/pedido', '/painel/loja/relatorios'],
            'publico' => ['/rastrear', '/conta', '/pedido']],
        'vendaconversa' => $shop + ['parte' => 'loja', 'nome' => 'Vender pela conversa', 'icone' => 'chatbox-ellipses-outline', 'faz' => 'Monta o pedido e manda o link de pagamento para o cliente.', 'precisa' => ['produtos'],
            'menu' => [['loja-vendas', '/painel/loja/vendas', 'Vender pela conversa', 'chatbox-ellipses-outline', 'shop.sales']], 'painel' => ['/painel/loja/vendas', '/painel/loja/venda'],
            'publico' => ['/comprar']],
        'saidas' => $shop + ['parte' => 'loja', 'nome' => 'Separação e saída', 'icone' => 'cube-outline', 'faz' => 'Lista de separação, conferência e etiquetas de envio.', 'precisa' => ['pedidos'],
            'menu' => [['loja-saidas', '/painel/loja/saidas', 'Separação e saída', 'cube-outline', 'shop.orders']], 'painel' => ['/painel/loja/saidas']],
        'vales' => $shop + ['parte' => 'loja', 'nome' => 'Vales-presente', 'icone' => 'pricetags-outline', 'faz' => 'Vender e controlar vales.', 'precisa' => ['produtos'],
            'menu' => [['loja-vales', '/painel/loja/vales', 'Vales-presente', 'pricetags-outline', 'shop.orders']], 'painel' => ['/painel/loja/vales', '/painel/loja/vale'],
            'publico' => ['/vale-presente', '/vale']],
        'trocas' => $shop + ['parte' => 'loja', 'nome' => 'Trocas e devoluções', 'icone' => 'swap-horizontal-outline', 'faz' => 'O cliente pede pelo site e a loja aprova.', 'precisa' => ['pedidos'],
            'menu' => [['loja-trocas', '/painel/loja/trocas', 'Trocas e devoluções', 'swap-horizontal-outline', 'shop.orders']], 'painel' => ['/painel/loja/trocas', '/painel/loja/troca']],
        'produtos' => $shop + ['parte' => 'loja', 'nome' => 'Produtos e estoque', 'icone' => 'shirt-outline', 'faz' => 'Fotos, cores, tamanhos, preço, quantidade e etiquetas.', 'precisa' => ['pedidos'],
            'menu' => [['loja-produtos', '/painel/loja/produtos', 'Produtos', 'shirt-outline', 'shop.catalog']], 'painel' => ['/painel/loja/produtos', '/painel/loja/produto', '/painel/loja/estoque'],
            'publico' => ['/loja', '/ofertas', '/kits', '/kit', '/favoritos', '/produto', '/feed', '/carrinho', '/finalizar', '/frete', '/cep', '/compra-rapida', '/avise-me', '/medicao']],
        'categorias' => $shop + ['parte' => 'loja', 'nome' => 'Categorias e marcas', 'icone' => 'file-tray-stacked-outline', 'faz' => 'Organização da vitrine.', 'precisa' => ['produtos'],
            'menu' => [['loja-categorias', '/painel/loja/categorias', 'Categorias', 'file-tray-stacked-outline', 'shop.catalog']], 'painel' => ['/painel/loja/categorias', '/painel/loja/marcas'],
            'publico' => ['/categoria', '/marcas']],
        'importar' => $shop + ['parte' => 'loja', 'nome' => 'Trazer de outra loja', 'icone' => 'cloud-upload-outline', 'faz' => 'Importa produtos de uma planilha ou de outra plataforma.', 'precisa' => ['produtos'],
            'menu' => [['loja-importar', '/painel/loja/importar', 'Trazer de outra loja', 'cloud-upload-outline', 'shop.catalog']], 'painel' => ['/painel/loja/importar']],
        'tamanhos' => $shop + ['parte' => 'loja', 'nome' => 'Sugestão de tamanho', 'icone' => 'expand-outline', 'faz' => 'Ajuda o cliente a escolher pela medida.', 'precisa' => ['produtos'],
            'menu' => [['loja-tamanhos', '/painel/loja/tamanhos', 'Sugestão de tamanho', 'expand-outline', 'shop.catalog']], 'painel' => ['/painel/loja/tamanhos']],
        'avaliacoes' => $shop + ['parte' => 'loja', 'nome' => 'Avaliações', 'icone' => 'star-outline', 'faz' => 'Notas e comentários de quem comprou.', 'precisa' => ['produtos'],
            'menu' => [['loja-avaliacoes', '/painel/loja/avaliacoes', 'Avaliações', 'star-outline', 'shop.marketing']], 'painel' => ['/painel/loja/avaliacoes']],
        'compradores' => $shop + ['parte' => 'loja', 'nome' => 'Clientes da loja', 'icone' => 'people-outline', 'faz' => 'Histórico de compras e pedidos de dados pessoais.', 'precisa' => ['pedidos'],
            'menu' => [['loja-clientes', '/painel/loja/clientes', 'Clientes', 'people-outline', 'users.manage']], 'painel' => ['/painel/loja/clientes', '/painel/loja/cliente', '/painel/loja/dados-pessoais'],
            'publico' => ['/meus-dados']],
        'atacado' => $shop + ['parte' => 'loja', 'nome' => 'Atacado', 'icone' => 'business-outline', 'faz' => 'Preço e regras para revendedores.', 'precisa' => ['produtos'],
            'menu' => [['loja-atacado', '/painel/loja/atacado', 'Atacado', 'business-outline', 'shop.marketing']], 'painel' => ['/painel/loja/atacado'],
            'publico' => ['/atacado']],
        'promocoes' => $shop + ['parte' => 'loja', 'nome' => 'Promoções', 'icone' => 'pricetags-outline', 'faz' => 'Promoções, ofertas com data e regras de venda.', 'precisa' => ['produtos'],
            'menu' => [['loja-promocoes', '/painel/loja/promocoes', 'Promoções', 'pricetags-outline', 'shop.marketing']], 'painel' => ['/painel/loja/promocoes', '/painel/loja/ofertas', '/painel/loja/regras']],
        'metas' => $shop + ['parte' => 'loja', 'nome' => 'Metas e brindes', 'icone' => 'trophy-outline', 'faz' => 'Frete, desconto ou brinde a partir de um valor.', 'precisa' => ['produtos'],
            'menu' => [['loja-metas', '/painel/loja/metas', 'Metas e brindes', 'trophy-outline', 'shop.marketing']], 'painel' => ['/painel/loja/metas']],
        'cupons' => $shop + ['parte' => 'loja', 'nome' => 'Cupons', 'icone' => 'ticket-outline', 'faz' => 'Desconto em valor, porcentagem ou frete.', 'precisa' => ['pedidos'],
            'menu' => [['loja-cupons', '/painel/loja/cupons', 'Cupons', 'ticket-outline', 'shop.marketing']], 'painel' => ['/painel/loja/cupons']],
        'indicacoes' => $shop + ['parte' => 'loja', 'nome' => 'Indique e ganhe', 'icone' => 'share-social-outline', 'faz' => 'O cliente indica um amigo e os dois ganham.', 'precisa' => ['pedidos'],
            'menu' => [['loja-indicacoes', '/painel/loja/indicacoes', 'Indique e ganhe', 'share-social-outline', 'shop.marketing']], 'painel' => ['/painel/loja/indicacoes'],
            'publico' => ['/indique']],
        'redes' => $shop + ['parte' => 'loja', 'nome' => 'Redes e anúncios', 'icone' => 'megaphone-outline', 'faz' => 'Instagram, Google e Facebook ligados à loja.',
            'menu' => [['loja-redes', '/painel/loja/redes', 'Redes e anúncios', 'megaphone-outline', 'shop.social']], 'painel' => ['/painel/loja/redes', '/painel/loja/instagram']],
        'carrinhos' => $shop + ['parte' => 'loja', 'nome' => 'Carrinhos e avisos', 'icone' => 'cart-outline', 'faz' => 'Lembra quem deixou o carrinho pela metade e quem busca sem achar.', 'precisa' => ['produtos'],
            'menu' => [['loja-carrinhos', '/painel/loja/carrinhos', 'Carrinhos e avisos', 'cart-outline', 'shop.marketing']], 'painel' => ['/painel/loja/carrinhos', '/painel/loja/buscas'],
            'publico' => ['/lembretes']],
        'avisoszap' => $shop + ['parte' => 'loja', 'nome' => 'Avisos no WhatsApp', 'icone' => 'logo-whatsapp', 'faz' => 'Avisa o cliente sobre o pedido pelo WhatsApp.', 'precisa' => ['pedidos'],
            'menu' => [['loja-whatsapp', '/painel/loja/whatsapp', 'Avisos no WhatsApp', 'logo-whatsapp', 'shop.marketing']], 'painel' => ['/painel/loja/whatsapp']],
        'roletas' => $shop + ['parte' => 'loja', 'nome' => 'Roleta de descontos', 'icone' => 'sync-outline', 'faz' => 'O visitante deixa o contato e ganha um desconto.', 'precisa' => ['cupons', 'novidades'],
            'menu' => [['loja-roletas', '/painel/loja/roletas', 'Roleta de descontos', 'sync-outline', 'shop.marketing']], 'painel' => ['/painel/loja/roletas', '/painel/loja/roleta'],
            'publico' => ['/roleta']],
        'novidades' => $shop + ['parte' => 'loja', 'nome' => 'Lista de contatos', 'icone' => 'mail-outline', 'faz' => 'Quem pediu para receber novidades.',
            'menu' => [['loja-novidades', '/painel/loja/novidades', 'Contatos', 'mail-outline', 'shop.marketing']], 'painel' => ['/painel/loja/novidades', '/painel/loja/emails'],
            'publico' => ['/novidades', '/contato', '/email']],
        'campanhas' => $shop + ['parte' => 'loja', 'nome' => 'Campanhas de e-mail', 'icone' => 'mail-open-outline', 'faz' => 'Escreve e envia para a lista de contatos.', 'precisa' => ['novidades'],
            'menu' => [['loja-campanhas', '/painel/loja/campanhas', 'Campanhas de e-mail', 'mail-open-outline', 'shop.marketing']], 'painel' => ['/painel/loja/campanhas', '/painel/loja/campanha']],
        'checkout' => $shop + ['parte' => 'loja', 'nome' => 'Visual do checkout', 'icone' => 'card-outline', 'faz' => 'A aparência da tela de pagamento.', 'precisa' => ['pedidos'],
            'menu' => [['site-checkout', '/painel/site/checkout', 'Visual do checkout', 'card-outline', 'settings.manage']], 'painel' => ['/painel/site/checkout']],
        'pagfrete' => $shop + ['parte' => 'loja', 'nome' => 'Pagamento e entrega', 'icone' => 'card-outline', 'faz' => 'Pix, cartão, boleto, tabela de frete e Melhor Envio.', 'precisa' => ['pedidos'],
            'menu' => [['loja-pagamentos', '/painel/loja/pagamentos', 'Pagamentos', 'card-outline', 'shop.integrations']], 'painel' => ['/painel/loja/pagamentos', '/painel/loja/entregas', '/painel/loja/integracoes']],
        'canais' => $shop + ['parte' => 'loja', 'nome' => 'Mercado Livre', 'icone' => 'storefront-outline', 'faz' => 'Anúncios e pedidos com o mesmo estoque da loja.', 'precisa' => ['produtos'],
            'menu' => [['loja-canais', '/painel/loja/canais', 'Mercado Livre', 'storefront-outline', 'shop.integrations']], 'painel' => ['/painel/loja/canais']],
        'bling' => $shop + ['parte' => 'loja', 'nome' => 'Bling, Shopee e TikTok Shop', 'icone' => 'git-network-outline', 'faz' => 'Nota fiscal e vendas de outros canais pelo Bling.', 'precisa' => ['produtos'],
            'menu' => [['loja-canais-bling', '/painel/loja/canais/bling', 'Shopee e TikTok Shop', 'git-network-outline', 'shop.integrations']], 'painel' => ['/painel/loja/canais/bling', '/painel/loja/integracoes/bling']],
        'atendente' => $shop + ['parte' => 'loja', 'nome' => 'Conversas do site', 'icone' => 'chatbubbles-outline', 'faz' => 'Assistente que responde dúvidas dos clientes.', 'precisa' => ['produtos'],
            'menu' => [['loja-conversas', '/painel/loja/conversas', 'Conversas do site', 'chatbubbles-outline', 'shop.orders']], 'painel' => ['/painel/loja/conversas'],
            'publico' => ['/atendente']],

        // Delivery
        'pedidosdel' => ['parte' => 'delivery', 'nome' => 'Pedidos do dia', 'icone' => 'bicycle-outline', 'faz' => 'Todos os pedidos por etapa, em todas as lojas.'],
        'restaurantes' => ['parte' => 'delivery', 'nome' => 'Restaurantes', 'icone' => 'restaurant-outline', 'faz' => 'Cadastro, cardápio, horário, área de entrega e equipe.'],
        'entregadores' => ['parte' => 'delivery', 'nome' => 'Entregadores', 'icone' => 'id-card-outline', 'faz' => 'Conferir documentos, aprovar e ver corridas.'],
        'cozinhas' => ['parte' => 'delivery', 'nome' => 'Tipos de comida', 'icone' => 'fast-food-outline', 'faz' => 'Categorias que o cliente usa para buscar.'],

        // Atendimento
        'mensagens' => ['parte' => 'atendimento', 'nome' => 'Mensagens do site', 'icone' => 'mail-open-outline', 'faz' => 'O que chega pelo formulário de contato.'],
        'chamados' => ['parte' => 'atendimento', 'nome' => 'Chamados', 'icone' => 'headset-outline', 'faz' => 'Fila com prazo, responsável e respostas prontas.'],
        'whatsapp' => ['parte' => 'atendimento', 'nome' => 'WhatsApp', 'icone' => 'logo-whatsapp', 'faz' => 'Conversas, fila, setores e horário de atendimento.'],
        'envios' => ['parte' => 'atendimento', 'nome' => 'Envio em massa', 'icone' => 'paper-plane-outline', 'faz' => 'Mensagem para vários contatos que autorizaram.', 'precisa' => ['whatsapp']],
        'ajuda' => ['parte' => 'atendimento', 'nome' => 'Base de conhecimento', 'icone' => 'book-outline', 'faz' => 'Artigos de ajuda para o cliente se resolver sozinho.'],
        'agenda' => ['parte' => 'atendimento', 'nome' => 'Agenda da equipe', 'icone' => 'calendar-outline', 'faz' => 'Compromissos e plantões.'],

        // Clientes e planos
        'clientes' => ['parte' => 'planos', 'nome' => 'Clientes', 'icone' => 'business-outline', 'faz' => 'Empresas, escolas ou condomínios que usam o sistema.'],
        'planosp' => ['parte' => 'planos', 'nome' => 'Planos e preços', 'icone' => 'pricetags-outline', 'faz' => 'O que cada plano inclui e quanto custa.'],
        'assinaturas' => ['parte' => 'planos', 'nome' => 'Assinaturas', 'icone' => 'repeat-outline', 'faz' => 'Quem assina, desde quando e quando renova.', 'precisa' => ['planosp']],
        'cobrancas' => ['parte' => 'planos', 'nome' => 'Cobranças', 'icone' => 'card-outline', 'faz' => 'Boletos e Pix de cada cliente, com atraso.', 'precisa' => ['clientes']],

        // Minha empresa
        'negocio' => ['parte' => 'empresa', 'nome' => 'Meu Negócio', 'icone' => 'wallet-outline', 'faz' => 'Financeiro da empresa: contas, bancos, investimentos, notas e impostos.', 'porSite' => true, 'pacote' => 'meu-negocio',
            'menu' => [['negocio', '/painel/negocio', 'Meu Negócio', 'wallet-outline', 'finance.view']], 'painel' => ['/painel/negocio']],
        'comercial' => ['parte' => 'empresa', 'nome' => 'Meu Comercial', 'icone' => 'briefcase-outline', 'faz' => 'CRM: contatos, funil de vendas, tarefas e resultados.', 'porSite' => true, 'pacote' => 'meu-comercial',
            'menu' => [['comercial', '/painel/comercial', 'Meu Comercial', 'briefcase-outline', 'crm.view']], 'painel' => ['/painel/comercial']],
        'rh' => ['parte' => 'empresa', 'nome' => 'Meu RH', 'icone' => 'id-card-outline', 'faz' => 'Equipe, custo do mês, férias, 13º e rescisão.', 'porSite' => true, 'pacote' => 'meu-rh',
            'menu' => [['rh', '/painel/rh', 'Meu RH', 'id-card-outline', 'hr.view']], 'painel' => ['/painel/rh']],
        'agentes' => ['parte' => 'empresa', 'nome' => 'Agentes de marketing', 'icone' => 'megaphone-outline', 'faz' => 'Assistentes de IA para redes sociais, anúncios e campanhas.', 'estudo' => true],

        // Clubes e competições
        'clubesm' => ['parte' => 'clubes', 'nome' => 'Clubes', 'icone' => 'shield-outline', 'faz' => 'Clubes filiados, diretoria e situação.'],
        'pombais' => ['parte' => 'clubes', 'nome' => 'Pombais e certificados', 'icone' => 'ribbon-outline', 'faz' => 'Registro dos criadores e certificado para imprimir.', 'precisa' => ['clubesm']],
        'eventos' => ['parte' => 'clubes', 'nome' => 'Eventos', 'icone' => 'calendar-outline', 'faz' => 'Provas, encontros e calendário do ano.'],
        'resultados' => ['parte' => 'clubes', 'nome' => 'Resultados', 'icone' => 'trophy-outline', 'faz' => 'Classificação de cada prova.', 'precisa' => ['eventos']],

        // Gestão
        'midia' => ['parte' => 'gestao', 'nome' => 'Fotos e arquivos', 'icone' => 'images-outline', 'faz' => 'Uma biblioteca só para todas as telas e todos os sites.', 'core' => true,
            'menu' => [['media', '/painel/media', 'Fotos e arquivos', 'images-outline', 'media.manage']]],
        'relatorios' => ['parte' => 'gestao', 'nome' => 'Visitas', 'icone' => 'eye-outline', 'faz' => 'Quantas pessoas entraram e quantas páginas viram.',
            'menu' => [['reports', '/painel/reports', 'Visitas', 'eye-outline', 'reports.view']], 'painel' => ['/painel/reports']],
        'avisos' => ['parte' => 'gestao', 'nome' => 'Avisos', 'icone' => 'notifications-outline', 'faz' => 'Recados para a equipe e os e-mails que estão na fila.',
            'menu' => [['notifications', '/painel/notifications', 'Avisos', 'notifications-outline', 'notifications.manage']], 'painel' => ['/painel/notifications']],
        'log' => ['parte' => 'gestao', 'nome' => 'Erros do sistema', 'icone' => 'bug-outline', 'faz' => 'O que falhou, para o suporte técnico.',
            'menu' => [['system-logs', '/painel/system-logs', 'Erros do sistema', 'bug-outline', 'logs.view']], 'painel' => ['/painel/system-logs']],
        'usuarios' => ['parte' => 'gestao', 'nome' => 'Usuários e permissões', 'icone' => 'people-outline', 'faz' => 'Quem entra e o que cada pessoa pode fazer.', 'core' => true,
            'menu' => [['users', '/painel/users', 'Usuários', 'people-outline', 'users.manage']]],
        'config' => ['parte' => 'gestao', 'nome' => 'Configurações', 'icone' => 'settings-outline', 'faz' => 'Contatos, redes sociais e e-mail da instalação.', 'core' => true,
            'menu' => [['settings', '/painel/settings', 'Configurações', 'settings-outline', 'settings.manage']]],
        'historico' => ['parte' => 'gestao', 'nome' => 'Histórico', 'icone' => 'time-outline', 'faz' => 'Quem mudou o quê, e quando.', 'core' => true,
            'menu' => [['history', '/painel/historico', 'Histórico', 'time-outline', 'audit.view']]],
        'emails' => ['parte' => 'gestao', 'nome' => 'E-mails do sistema', 'icone' => 'mail-outline', 'faz' => 'Textos dos e-mails automáticos.'],
        'aprovacao' => ['parte' => 'gestao', 'nome' => 'Aprovar antes de publicar', 'icone' => 'checkmark-done-outline', 'faz' => 'Uma pessoa escreve e outra libera.'],
        'copia' => ['parte' => 'gestao', 'nome' => 'Cópia de segurança', 'icone' => 'cloud-download-outline', 'faz' => 'Ver a última cópia, baixar e restaurar.'],
        'lixeira' => ['parte' => 'gestao', 'nome' => 'Lixeira', 'icone' => 'trash-outline', 'faz' => 'Recuperar o que foi apagado nos últimos 30 dias.'],
    ],

    /** Conjuntos prontos. O que ainda está em construção fica de fora até existir. */
    'modelos' => [
        'Site institucional' => ['inicial', 'destaques', 'landings', 'menus', 'paginas', 'blog', 'faq', 'aparencia', 'servicos', 'equipesite', 'depoimentos', 'google', 'privacidade', 'mensagens', 'relatorios'],
        'Loja virtual' => ['inicial', 'destaques', 'landings', 'reels', 'menus', 'paginas', 'politicas', 'blog', 'faq', 'aparencia', 'layouts', 'enderecos', 'pedidos', 'vendaconversa', 'saidas', 'vales', 'trocas', 'produtos', 'categorias', 'importar', 'tamanhos', 'avaliacoes', 'compradores', 'atacado', 'promocoes', 'metas', 'cupons', 'indicacoes', 'redes', 'carrinhos', 'avisoszap', 'roletas', 'novidades', 'campanhas', 'checkout', 'pagfrete', 'canais', 'bling', 'atendente', 'google', 'privacidade', 'relatorios', 'avisos', 'log'],
        'Delivery' => ['paginas', 'faq', 'aparencia', 'pedidosdel', 'restaurantes', 'entregadores', 'cozinhas', 'mensagens', 'clientes', 'planosp', 'privacidade', 'relatorios'],
        'Sistema por assinatura' => ['paginas', 'blog', 'menus', 'faq', 'aparencia', 'depoimentos', 'chamados', 'ajuda', 'clientes', 'planosp', 'assinaturas', 'cobrancas', 'privacidade', 'relatorios'],
        'Federação ou clube' => ['inicial', 'destaques', 'menus', 'paginas', 'blog', 'faq', 'aparencia', 'clubesm', 'pombais', 'eventos', 'resultados', 'relatorios'],
        'Atendimento por WhatsApp' => ['whatsapp', 'envios', 'agenda', 'aparencia'],
        'Começar do zero' => ['paginas', 'aparencia'],
    ],
];
