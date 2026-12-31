<?php

/** Modelos que usam as telas da estrutura Tecnologia: busca grande, oferta ao lado do banner e ficha técnica aberta. */
return [
    'eletrodomesticos' => [
        'name' => 'Eletrodomésticos', 'group' => 'Casa e presentes', 'uses' => 'Eletroportáteis, eletrodomésticos e equipamentos comerciais', 'words' => 'geladeira fogão',
        'colors' => ['primary' => '#a51d2d', 'accent' => '#ffd23f', 'wash' => '#f4f3f1', 'ink' => '#1e1b1c', 'footer' => '#2b1115'], 'letters' => ['manrope', 'manrope', '800'], 'radius' => '12px',
        'kit' => [
            'categories' => ['Cozinha' => ['Geladeiras', 'Fogões e cooktops', 'Micro-ondas'], 'Lavanderia' => ['Lavadoras', 'Secadoras', 'Ferros de passar'], 'Eletroportáteis' => ['Liquidificadores', 'Batedeiras', 'Cafeteiras', 'Fritadeiras'], 'Clima' => ['Ventiladores', 'Ar-condicionado', 'Aquecedores'], 'Equipamentos comerciais' => []],
            'options' => ['Voltagem' => ['127 V', '220 V', 'Bivolt'], 'Cor' => ['Branco', 'Preto', 'Inox', 'Vermelho']],
            'attributes' => ['capacidade' => ['Capacidade', '12 kg'], 'potencia' => ['Potência', '1.200 W'], 'consumo' => ['Selo de consumo', 'Classe A'], 'medidas' => ['Medidas', '60 x 85 x 65 cm'], 'garantia' => ['Garantia', '12 meses']],
            'texts' => ['search' => 'Busque por aparelho ou marca', 'featured' => 'Para a casa funcionar', 'latest' => 'Chegaram agora', 'newsletter' => 'Ofertas por e-mail', 'newsletter_text' => 'Um aviso quando o aparelho que você quer baixar de preço.'],
        ],
    ],
    'games' => [
        'name' => 'Games e entretenimento', 'group' => 'Tecnologia e lazer', 'uses' => 'Jogos, consoles, colecionáveis e acessórios', 'words' => 'videogame',
        'colors' => ['primary' => '#2a1a5e', 'accent' => '#2ee6a6', 'wash' => '#efedf7', 'ink' => '#17112b', 'footer' => '#120a2e'], 'letters' => ['exo-2', 'exo-2', '800'], 'radius' => '6px',
        'kit' => [
            'categories' => ['Jogos' => ['Ação e aventura', 'Esportes', 'RPG', 'Infantis'], 'Consoles' => [], 'Acessórios' => ['Controles', 'Headsets', 'Cadeiras'], 'Colecionáveis' => ['Estatuetas', 'Miniaturas'], 'Jogos de mesa' => ['Tabuleiro', 'Cartas']],
            'options' => ['Plataforma' => ['PlayStation 5', 'PlayStation 4', 'Xbox Series', 'Nintendo Switch', 'PC'], 'Formato' => ['Mídia física', 'Digital']],
            'attributes' => ['genero' => ['Gênero', 'Aventura'], 'classificacao' => ['Classificação', '12 anos'], 'jogadores' => ['Jogadores', '1 a 4'], 'idioma' => ['Idioma', 'Legendas em português'], 'estado' => ['Estado', 'Novo, lacrado']],
            'texts' => ['search' => 'Busque por jogo ou console', 'featured' => 'Próxima partida', 'latest' => 'Lançamentos', 'newsletter' => 'Lançamentos por e-mail', 'newsletter_text' => 'Avisamos quando abrir a pré-venda ou voltar ao estoque.'],
        ],
    ],
    'seguranca' => [
        'name' => 'Segurança', 'group' => 'Obra, carro e indústria', 'uses' => 'Câmeras, alarmes, fechaduras e equipamentos de segurança', 'words' => 'câmera',
        'colors' => ['primary' => '#20302c', 'accent' => '#f2b705', 'wash' => '#eef1ef', 'ink' => '#141b19', 'footer' => '#111b18'], 'letters' => ['public-sans', 'public-sans', '800'], 'radius' => '4px',
        'kit' => [
            'categories' => ['Câmeras' => ['Internas', 'Externas', 'Kits com gravador'], 'Alarmes' => ['Centrais', 'Sensores', 'Sirenes'], 'Fechaduras' => ['Digitais', 'Cadeados', 'Tetra'], 'Portaria' => ['Interfones', 'Controle de acesso'], 'Proteção individual' => []],
            'options' => ['Cor' => ['Preto', 'Branco', 'Prata'], 'Quantidade' => ['1 unidade', 'Kit com 2', 'Kit com 4']],
            'attributes' => ['uso' => ['Uso', 'Interno e externo'], 'resolucao' => ['Resolução', 'Full HD'], 'alimentacao' => ['Alimentação', 'Bivolt'], 'conexao' => ['Conexão', 'Wi-Fi'], 'instalacao' => ['Instalação', 'Parafusada'], 'garantia' => ['Garantia', '12 meses']],
            'texts' => ['search' => 'Busque câmera, alarme ou fechadura', 'featured' => 'Proteja a entrada', 'latest' => 'Novidades', 'newsletter' => 'Dicas de segurança', 'newsletter_text' => 'Conteúdo e ofertas para cuidar da casa e da empresa.'],
            'benefits' => [['truck', 'Entrega na sua porta', 'calcule pelo CEP'], ['user', 'Ajuda para escolher', 'fale com a gente'], ['shield', 'Garantia de fábrica', 'em cada produto'], ['card', 'Pix e cartão', 'pagamento protegido']],
        ],
    ],
    'instrumentos-musicais' => [
        'name' => 'Instrumentos musicais', 'group' => 'Tecnologia e lazer', 'uses' => 'Instrumentos, equipamentos de áudio e acessórios', 'words' => 'violão música',
        'colors' => ['primary' => '#3b2316', 'accent' => '#e08e45', 'wash' => '#f5f0e9', 'ink' => '#211612', 'footer' => '#1d110a'], 'letters' => ['bitter', 'figtree', '700'], 'radius' => '8px',
        'kit' => [
            'categories' => ['Cordas' => ['Violões', 'Guitarras', 'Baixos', 'Ukuleles'], 'Teclas' => ['Teclados', 'Pianos digitais'], 'Percussão' => ['Baterias', 'Pandeiros', 'Cajons'], 'Sopros' => [], 'Áudio' => ['Microfones', 'Caixas', 'Interfaces'], 'Acessórios' => ['Encordoamentos', 'Cabos', 'Suportes']],
            'options' => ['Cor' => ['Natural', 'Preto', 'Vermelho', 'Azul'], 'Mão' => ['Destro', 'Canhoto']],
            'attributes' => ['nivel' => ['Nível', 'Iniciante'], 'madeira' => ['Madeira', 'Tampo em spruce'], 'cordas' => ['Cordas', 'Nylon'], 'captacao' => ['Captação', 'Ativa'], 'acompanha' => ['Acompanha', 'Capa e palheta']],
            'texts' => ['search' => 'Busque por instrumento ou marca', 'featured' => 'Para tocar hoje', 'latest' => 'Chegaram na loja', 'newsletter' => 'Notícias da loja', 'newsletter_text' => 'Instrumentos novos, ofertas e dicas de manutenção.'],
        ],
    ],
];
