<?php

/** Modelos que usam as telas da estrutura Casa: muito respiro, categorias em mosaico e fotos grandes. */
return [
    'moveis-e-decoracao' => [
        'name' => 'Móveis e decoração', 'group' => 'Casa e presentes', 'uses' => 'Móveis, colchões, iluminação, cortinas e decoração', 'words' => 'marcenaria sofá',
        'colors' => ['primary' => '#3a4a3f', 'accent' => '#d98e5f', 'wash' => '#eeefe9', 'ink' => '#232823', 'footer' => '#232d26'], 'letters' => ['outfit', 'figtree', '500'], 'radius' => '4px',
        'kit' => [
            'categories' => ['Sala' => ['Sofás', 'Poltronas', 'Mesas de centro'], 'Quarto' => ['Camas', 'Colchões', 'Guarda-roupas'], 'Jantar' => ['Mesas', 'Cadeiras'], 'Iluminação' => ['Pendentes', 'Luminárias'], 'Decoração' => ['Cortinas', 'Tapetes', 'Quadros'], 'Escritório' => []],
            'options' => ['Cor' => ['Natural', 'Nogueira', 'Branco', 'Preto', 'Verde', 'Cinza'], 'Tamanho' => ['Solteiro', 'Casal', 'Queen', 'King']],
            'attributes' => ['medidas' => ['Medidas', '210 x 90 x 85 cm'], 'material' => ['Material', 'Madeira de reflorestamento'], 'revestimento' => ['Revestimento', 'Linho'], 'suporta' => ['Suporta até', '120 kg por lugar'], 'montagem' => ['Montagem', 'Precisa montar'], 'garantia' => ['Garantia', '12 meses']],
            'texts' => ['search' => 'Busque por móvel ou ambiente', 'featured' => 'Para morar bem', 'latest' => 'Peças novas', 'newsletter' => 'Ideias para a casa', 'newsletter_text' => 'Ambientes, lançamentos e ofertas.'],
        ],
    ],
    'casa-e-utilidades' => [
        'name' => 'Casa e utilidades', 'group' => 'Casa e presentes', 'uses' => 'Utensílios domésticos, cama, mesa e banho', 'words' => 'cama mesa banho panela',
        'colors' => ['primary' => '#1f4e5f', 'accent' => '#f2a65a', 'wash' => '#f0f3f2', 'ink' => '#18272d', 'footer' => '#122f3a'], 'letters' => ['dm-sans', 'dm-sans', '700'], 'radius' => '12px',
        'kit' => [
            'categories' => ['Cama' => ['Lençóis', 'Edredons', 'Travesseiros'], 'Mesa' => ['Toalhas de mesa', 'Louças', 'Talheres'], 'Banho' => ['Toalhas', 'Tapetes', 'Acessórios de banheiro'], 'Cozinha' => ['Panelas', 'Utensílios', 'Potes'], 'Organização' => ['Cestos', 'Cabides']],
            'options' => ['Tamanho' => ['Solteiro', 'Casal', 'Queen', 'King'], 'Cor' => ['Branco', 'Areia', 'Azul', 'Cinza', 'Terracota']],
            'attributes' => ['material' => ['Material', 'Algodão, 200 fios'], 'medidas' => ['Medidas', '1,40 x 1,90 m'], 'pecas' => ['Peças', '4 peças'], 'lavagem' => ['Lavagem', 'Máquina, água fria'], 'capacidade' => ['Capacidade', '3 litros']],
            'texts' => ['search' => 'Busque panela, toalha ou lençol', 'featured' => 'Casa arrumada', 'latest' => 'Chegaram agora', 'newsletter' => 'Novidades para a casa', 'newsletter_text' => 'Coleções novas e ofertas.'],
        ],
    ],
    'floricultura' => [
        'name' => 'Floricultura', 'group' => 'Casa e presentes', 'uses' => 'Flores, plantas, jardinagem e paisagismo', 'words' => 'florista',
        'colors' => ['primary' => '#2f6044', 'accent' => '#f29cb7', 'wash' => '#eff4ed', 'ink' => '#1c2b22', 'footer' => '#1a3626'], 'letters' => ['newsreader', 'figtree', '500'], 'radius' => '24px',
        'kit' => [
            'categories' => ['Buquês' => ['Rosas', 'Girassóis', 'Flores do campo'], 'Plantas' => ['Para dentro de casa', 'Para o jardim', 'Suculentas'], 'Vasos' => [], 'Jardinagem' => ['Terra e adubo', 'Ferramentas', 'Sementes'], 'Datas especiais' => ['Aniversário', 'Namorados', 'Condolências']],
            'options' => ['Tamanho' => ['Pequeno', 'Médio', 'Grande'], 'Cor' => ['Vermelho', 'Rosa', 'Branco', 'Amarelo']],
            'attributes' => ['luz' => ['Luz', 'Meia sombra'], 'rega' => ['Rega', 'Duas vezes por semana'], 'altura' => ['Altura', '40 cm'], 'pet' => ['Segura para pets', 'Sim'], 'acompanha' => ['Acompanha', 'Cartão com a sua mensagem']],
            'texts' => ['search' => 'Busque flor, planta ou ocasião', 'featured' => 'Flores do dia', 'latest' => 'Recém-colhidas', 'newsletter' => 'Lembretes de datas', 'newsletter_text' => 'Avisos antes das datas especiais.'],
            'benefits' => [['truck', 'Entrega com cuidado', 'calcule pelo CEP'], ['heart', 'Cartão com mensagem', 'escreva a sua'], ['user', 'Ajuda para escolher', 'fale com a gente'], ['card', 'Pix e cartão', 'pagamento protegido']],
        ],
    ],
    'presentes' => [
        'name' => 'Presentes', 'group' => 'Casa e presentes', 'uses' => 'Lembranças, personalizados, cestas e artigos para presentes',
        'colors' => ['primary' => '#7b1e3a', 'accent' => '#f4c95d', 'wash' => '#f8f0ea', 'ink' => '#2d1520', 'footer' => '#410f1e'], 'letters' => ['bricolage-grotesque', 'figtree', '700'], 'radius' => '16px',
        'kit' => [
            'categories' => ['Para ela' => [], 'Para ele' => [], 'Cestas' => ['Café da manhã', 'Vinhos e queijos', 'Chocolates'], 'Personalizados' => ['Canecas', 'Quadros', 'Chaveiros'], 'Lembranças' => ['Casamento', 'Nascimento'], 'Empresas' => []],
            'options' => ['Tamanho' => ['Pequeno', 'Médio', 'Grande'], 'Embalagem' => ['Simples', 'Para presente']],
            'attributes' => ['ocasiao' => ['Ocasião', 'Aniversário'], 'acompanha' => ['Acompanha', 'Caixa e cartão'], 'personaliza' => ['Personalização', 'Nome e data'], 'prazo' => ['Prazo de produção', '3 dias úteis'], 'medidas' => ['Medidas', '25 x 20 cm']],
            'texts' => ['search' => 'Para quem é o presente?', 'featured' => 'Prontos para presentear', 'latest' => 'Ideias novas', 'newsletter' => 'Não esqueça a data', 'newsletter_text' => 'Ideias de presente antes de cada data.'],
        ],
    ],
    'festas-e-eventos' => [
        'name' => 'Festas e eventos', 'group' => 'Casa e presentes', 'uses' => 'Decoração, fantasias, artigos para festas e locações', 'words' => 'buffet aluguel',
        'colors' => ['primary' => '#6a1fa0', 'accent' => '#ff9f1c', 'wash' => '#f7f0fb', 'ink' => '#28123a', 'footer' => '#380d58'], 'letters' => ['baloo-2', 'dm-sans', '800'], 'radius' => '20px',
        'kit' => [
            'categories' => ['Temas' => ['Infantil', 'Adulto', 'Datas comemorativas'], 'Balões' => ['Números', 'Metalizados', 'Kits de balões'], 'Mesa' => ['Pratos e copos', 'Toalhas', 'Velas'], 'Fantasias' => ['Infantis', 'Adultas', 'Máscaras'], 'Locação' => ['Mesas e cadeiras', 'Painéis']],
            'options' => ['Cor' => ['Dourado', 'Prateado', 'Rosa', 'Azul', 'Colorido'], 'Quantidade' => ['10 unidades', '25 unidades', '50 unidades'], 'Tamanho' => ['P', 'M', 'G']],
            'attributes' => ['tema' => ['Tema', 'Arco-íris'], 'serve' => ['Serve', '20 convidados'], 'conteudo' => ['O que vem', '20 pratos, 20 copos'], 'medidas' => ['Medidas', '2 x 1,5 m'], 'locacao' => ['Locação', 'Retirada na véspera']],
            'texts' => ['search' => 'Busque tema, balão ou fantasia', 'featured' => 'Prontos para a festa', 'latest' => 'Temas novos', 'newsletter' => 'Ideias de festa', 'newsletter_text' => 'Temas novos e kits prontos.'],
        ],
    ],
    'artesanato' => [
        'name' => 'Artesanato', 'group' => 'Casa e presentes', 'uses' => 'Artes, tecidos, armarinhos e materiais artesanais', 'words' => 'costura crochê',
        'colors' => ['primary' => '#9a3f1d', 'accent' => '#e9b949', 'wash' => '#f7efe4', 'ink' => '#2f1c12', 'footer' => '#4a1d0c', 'paper' => '#fffdf9'], 'letters' => ['fraunces', 'nunito', '600'], 'radius' => '10px',
        'kit' => [
            'categories' => ['Tecidos' => ['Algodão', 'Linho', 'Estampados'], 'Linhas e lãs' => ['Crochê', 'Tricô', 'Bordado'], 'Armarinho' => ['Botões', 'Zíperes', 'Agulhas'], 'Pintura' => ['Tintas', 'Pincéis', 'Telas'], 'Peças prontas' => ['Cerâmica', 'Cestaria']],
            'options' => ['Cor' => ['Cru', 'Terracota', 'Mostarda', 'Verde', 'Azul'], 'Medida' => ['50 cm', '1 metro', '5 metros']],
            'attributes' => ['material' => ['Material', '100% algodão'], 'largura' => ['Largura', '1,50 m'], 'espessura' => ['Espessura ou agulha', '3 mm'], 'feito' => ['Feito por', 'Nome do artesão'], 'cuidados' => ['Cuidados', 'Lavar à mão']],
            'texts' => ['search' => 'Busque tecido, linha ou técnica', 'featured' => 'Para criar', 'latest' => 'Materiais novos', 'newsletter' => 'Moldes e novidades', 'newsletter_text' => 'Materiais novos e ideias para fazer.'],
        ],
    ],
    'livraria' => [
        'name' => 'Livraria', 'group' => 'Tecnologia e lazer', 'uses' => 'Livros, revistas e materiais educativos', 'words' => 'sebo editora',
        'colors' => ['primary' => '#1d2d44', 'accent' => '#c44556', 'wash' => '#f2f0ea', 'ink' => '#17202c', 'footer' => '#101a29', 'paper' => '#fefdfb'], 'letters' => ['source-serif-4', 'source-serif-4', '700'], 'radius' => '2px',
        'kit' => [
            'categories' => ['Literatura' => ['Brasileira', 'Estrangeira', 'Poesia'], 'Infantil' => ['Até 6 anos', '7 a 12 anos'], 'Não ficção' => ['História', 'Biografias', 'Negócios'], 'Didáticos' => [], 'Quadrinhos' => [], 'Revistas' => []],
            'options' => ['Formato' => ['Brochura', 'Capa dura', 'Bolso']],
            'attributes' => ['autor' => ['Autor', 'Nome do autor'], 'editora' => ['Editora', 'Nome da editora'], 'paginas' => ['Páginas', '240'], 'idioma' => ['Idioma', 'Português'], 'isbn' => ['ISBN', '978-85-0000-000-0'], 'ano' => ['Ano', '2026']],
            'texts' => ['search' => 'Busque por título, autor ou editora', 'featured' => 'Na mesa da livraria', 'latest' => 'Lançamentos', 'newsletter' => 'Cartas da livraria', 'newsletter_text' => 'Lançamentos e indicações de leitura.'],
        ],
    ],
    'produtos-religiosos' => [
        'name' => 'Produtos religiosos', 'group' => 'Casa e presentes', 'uses' => 'Artigos religiosos e acessórios', 'words' => 'igreja católica evangélica',
        'colors' => ['primary' => '#2b3a67', 'accent' => '#d9b44a', 'wash' => '#f3f3f0', 'ink' => '#1b2136', 'footer' => '#18213e'], 'letters' => ['lora', 'public-sans', '600'], 'radius' => '6px',
        'kit' => [
            'categories' => ['Livros' => ['Bíblias', 'Devocionais', 'Infantis'], 'Velas e incensos' => [], 'Imagens' => [], 'Terços e colares' => [], 'Vestuário' => [], 'Presentes' => ['Batismo', 'Casamento']],
            'options' => ['Tamanho' => ['Pequeno', 'Médio', 'Grande'], 'Cor' => ['Branco', 'Dourado', 'Azul', 'Marrom']],
            'attributes' => ['material' => ['Material', 'Madeira'], 'medidas' => ['Medidas', '20 cm de altura'], 'tradicao' => ['Tradição', 'Informe a religião'], 'acompanha' => ['Acompanha', 'Caixa'], 'cuidados' => ['Cuidados', 'Limpar com pano seco']],
            'texts' => ['search' => 'Busque por artigo', 'featured' => 'Para o dia a dia da fé', 'latest' => 'Novos na loja', 'newsletter' => 'Notícias da loja', 'newsletter_text' => 'Datas, novidades e ofertas.'],
        ],
    ],
];
