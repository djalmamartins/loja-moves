<?php

/** Modelos que usam as telas da estrutura Moda: logo no centro, destaque de ponta a ponta e foto em pé. */
return [
    'calcados' => [
        'name' => 'Calçados', 'group' => 'Moda e beleza', 'uses' => 'Sapatos, tênis, sandálias e botas', 'words' => 'sapataria chinelo',
        'colors' => ['primary' => '#1f2a37', 'accent' => '#e4572e', 'wash' => '#eceef0', 'ink' => '#171c22'], 'letters' => ['outfit', 'outfit', '600'], 'radius' => '0px',
        'kit' => [
            'categories' => ['Feminino' => ['Sandálias', 'Sapatilhas', 'Saltos', 'Botas'], 'Masculino' => ['Sapatos', 'Tênis', 'Chinelos', 'Botas masculinas'], 'Infantil' => [], 'Esportivos' => ['Corrida', 'Academia'], 'Cuidados' => ['Palmilhas', 'Limpeza']],
            'options' => ['Tamanho' => ['33', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44'], 'Cor' => ['Preto', 'Branco', 'Marrom', 'Nude', 'Azul']],
            'attributes' => ['material' => ['Material', 'Couro'], 'solado' => ['Solado', 'Borracha'], 'salto' => ['Altura do salto', '4 cm'], 'forma' => ['Forma', 'Normal'], 'cuidados' => ['Cuidados', 'Pano úmido']],
            'texts' => ['search' => 'Busque por modelo ou número', 'featured' => 'Passo certo', 'latest' => 'Recém-chegados', 'newsletter' => 'Novos pares por e-mail', 'newsletter_text' => 'Avisamos quando chegar modelo novo ou o seu número voltar.'],
        ],
    ],
    'acessorios' => [
        'name' => 'Acessórios', 'group' => 'Moda e beleza', 'uses' => 'Bolsas, bijuterias, joalherias, relojoarias e óticas', 'words' => 'bijuteria joia relógio ótica óculos',
        'colors' => ['primary' => '#123c36', 'accent' => '#c79a3b', 'wash' => '#eef0ea', 'ink' => '#16211f'], 'letters' => ['newsreader', 'dm-sans', '500'], 'radius' => '0px',
        'kit' => [
            'categories' => ['Bolsas' => ['Ombro', 'Mochilas', 'Carteiras'], 'Joias' => ['Anéis', 'Brincos', 'Colares', 'Pulseiras'], 'Relógios' => [], 'Óculos' => ['Sol', 'Grau'], 'Presentes' => []],
            'options' => ['Cor' => ['Dourado', 'Prateado', 'Rosé', 'Preto', 'Caramelo'], 'Aro' => ['14', '16', '18', '20', '22']],
            'attributes' => ['material' => ['Material', 'Prata 925'], 'pedra' => ['Pedra', 'Zircônia'], 'medidas' => ['Medidas', '45 cm'], 'fecho' => ['Fecho', 'Mosquetão'], 'cuidados' => ['Cuidados', 'Guardar seco'], 'garantia' => ['Garantia', '6 meses']],
            'texts' => ['search' => 'Busque por peça ou material', 'featured' => 'Peças da casa', 'latest' => 'Novas peças', 'newsletter' => 'Peças novas por e-mail', 'newsletter_text' => 'Um aviso curto a cada coleção.'],
        ],
    ],
    'beleza' => [
        'name' => 'Beleza e estética', 'group' => 'Moda e beleza', 'uses' => 'Cosméticos, perfumarias, salões, barbearias e esmalterias', 'words' => 'maquiagem perfume cabeleireiro',
        'colors' => ['primary' => '#8c2f4b', 'accent' => '#f3b8a5', 'wash' => '#f9efed', 'ink' => '#2c1920'], 'letters' => ['fraunces', 'figtree', '400'], 'radius' => '18px',
        'kit' => [
            'categories' => ['Rosto' => ['Limpeza', 'Hidratação', 'Protetor solar'], 'Maquiagem' => ['Lábios', 'Olhos', 'Pele'], 'Cabelos' => ['Shampoos', 'Tratamentos', 'Finalizadores'], 'Perfumes' => ['Femininos', 'Masculinos'], 'Unhas' => ['Esmaltes', 'Cuidados das unhas'], 'Barba' => []],
            'options' => ['Volume' => ['30 ml', '50 ml', '100 ml', '250 ml', '500 ml'], 'Tom' => ['Claro', 'Médio', 'Escuro']],
            'attributes' => ['indicacao' => ['Indicado para', 'Todos os tipos de pele'], 'acao' => ['Ação', 'Hidratante'], 'modo-de-uso' => ['Modo de uso', 'Aplicar à noite'], 'ingredientes' => ['Ingredientes', 'Lista completa do rótulo'], 'validade' => ['Validade', '24 meses'], 'registro' => ['Registro na Anvisa', 'Número do rótulo']],
            'texts' => ['search' => 'Busque por produto ou marca', 'featured' => 'Sua rotina', 'latest' => 'Acabou de chegar', 'newsletter' => 'Dicas de cuidado', 'newsletter_text' => 'Novidades e ofertas para a sua rotina.'],
        ],
    ],
    'esportes' => [
        'name' => 'Esportes', 'group' => 'Tecnologia e lazer', 'uses' => 'Artigos esportivos, bicicletas, academias e suplementos', 'words' => 'fitness bicicletaria suplemento',
        'colors' => ['primary' => '#0f3d91', 'accent' => '#d7f205', 'wash' => '#edf0f4', 'ink' => '#0e1626', 'footer' => '#0a1c40'], 'letters' => ['saira', 'saira', '800'], 'radius' => '4px',
        'kit' => [
            'categories' => ['Treino' => ['Halteres', 'Acessórios de treino', 'Colchonetes'], 'Corrida' => [], 'Bicicletas' => ['Urbanas', 'Montanha', 'Peças de bicicleta'], 'Bola' => ['Futebol', 'Basquete', 'Vôlei'], 'Suplementos' => ['Proteínas', 'Creatina', 'Barras'], 'Roupas esportivas' => []],
            'options' => ['Tamanho' => ['PP', 'P', 'M', 'G', 'GG'], 'Cor' => ['Preto', 'Branco', 'Azul', 'Amarelo'], 'Peso' => ['1 kg', '2 kg', '5 kg', '10 kg'], 'Sabor' => ['Baunilha', 'Chocolate', 'Morango']],
            'attributes' => ['modalidade' => ['Modalidade', 'Musculação'], 'material' => ['Material', 'Ferro emborrachado'], 'medidas' => ['Medidas', '30 cm'], 'suporta' => ['Suporta até', '120 kg'], 'nivel' => ['Nível', 'Iniciante']],
            'texts' => ['search' => 'Busque por esporte ou produto', 'featured' => 'Hora do treino', 'latest' => 'Novos na loja', 'newsletter' => 'Treine com a gente', 'newsletter_text' => 'Ofertas e lançamentos do seu esporte.'],
        ],
    ],
    'infantil' => [
        'name' => 'Infantil', 'group' => 'Moda e beleza', 'uses' => 'Brinquedos, roupas infantis, enxovais e artigos para bebês', 'words' => 'criança bebê',
        'colors' => ['primary' => '#1d5b79', 'accent' => '#ffb84c', 'wash' => '#eaf3f5', 'ink' => '#183039'], 'letters' => ['baloo-2', 'nunito', '700'], 'radius' => '20px',
        'kit' => [
            'categories' => ['Brinquedos' => ['Madeira', 'Pelúcias', 'Educativos', 'Ao ar livre'], 'Roupas' => ['Bebê', '1 a 3 anos', '4 a 8 anos', '9 a 14 anos'], 'Enxoval' => ['Berço', 'Banho', 'Maternidade'], 'Alimentação' => ['Mamadeiras', 'Pratinhos'], 'Passeio' => ['Carrinhos', 'Bolsas']],
            'options' => ['Tamanho' => ['RN', 'P', 'M', 'G', '1', '2', '4', '6', '8', '10', '12'], 'Cor' => ['Azul', 'Amarelo', 'Verde', 'Rosa', 'Branco']],
            'attributes' => ['idade' => ['Idade indicada', 'A partir de 3 anos'], 'material' => ['Material', 'Algodão'], 'selo' => ['Selo do Inmetro', 'Número da embalagem'], 'medidas' => ['Medidas', '30 x 20 cm'], 'cuidados' => ['Cuidados', 'Lavar à mão']],
            'texts' => ['search' => 'Busque por brinquedo ou idade', 'featured' => 'Para brincar e crescer', 'latest' => 'Novidades', 'newsletter' => 'Notícias da turma', 'newsletter_text' => 'Lançamentos, ofertas e ideias de presente.'],
        ],
    ],
    'brecho' => [
        'name' => 'Brechós', 'group' => 'Moda e beleza', 'uses' => 'Roupas, móveis e produtos usados', 'words' => 'desapego segunda mão',
        'colors' => ['primary' => '#6b3e2e', 'accent' => '#9fb58a', 'wash' => '#f1ece2', 'ink' => '#2a1d17', 'paper' => '#fdfbf6'], 'letters' => ['bricolage-grotesque', 'dm-sans', '700'], 'radius' => '2px',
        'kit' => [
            'categories' => ['Roupas' => ['Vestidos', 'Blusas', 'Calças', 'Casacos'], 'Sapatos' => [], 'Bolsas e acessórios' => [], 'Casa' => ['Móveis', 'Louças', 'Objetos'], 'Livros e discos' => []],
            'options' => ['Tamanho' => ['PP', 'P', 'M', 'G', 'GG'], 'Cor' => ['Preto', 'Branco', 'Bege', 'Azul', 'Estampado']],
            'attributes' => ['estado' => ['Estado', 'Muito bom'], 'sinais' => ['Sinais de uso', 'Pequena marca na manga'], 'marca' => ['Marca', 'Sem etiqueta'], 'medidas' => ['Medidas da peça', 'Busto 92 cm, comprimento 68 cm'], 'epoca' => ['Época', 'Anos 90']],
            'texts' => ['search' => 'Busque por peça ou tamanho', 'featured' => 'Achados da semana', 'latest' => 'Entraram agora', 'newsletter' => 'Achados por e-mail', 'newsletter_text' => 'Cada peça é uma só. Avisamos quando chegar mais.'],
            'benefits' => [['heart', 'Peça única', 'cada uma com a sua história'], ['shield', 'Estado descrito', 'com fotos e medidas'], ['truck', 'Entrega na sua casa', 'calcule pelo CEP'], ['swap', '7 dias para devolver', 'compras pela internet']],
        ],
    ],
];
