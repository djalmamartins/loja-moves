<?php

/** Modelos que usam as telas da estrutura Mercado: atalhos redondos, grade cheia e botão de adicionar no cartão. */
return [
    'supermercados' => [
        'name' => 'Supermercados', 'group' => 'Comida e bebida', 'uses' => 'Mercados, mercearias, atacadistas, hortifrutis, açougues', 'words' => 'mercadinho feira',
        'colors' => ['primary' => '#1c6b34', 'accent' => '#ffd100', 'wash' => '#f1f5ec', 'ink' => '#17231a', 'footer' => '#0f3a1c'], 'letters' => ['nunito', 'nunito', '900'], 'radius' => '14px',
        'kit' => [
            'categories' => ['Hortifruti' => ['Frutas', 'Verduras', 'Legumes'], 'Açougue' => ['Bovinos', 'Aves', 'Suínos'], 'Mercearia' => ['Arroz e feijão', 'Massas', 'Molhos'], 'Padaria' => [], 'Frios e laticínios' => ['Queijos', 'Leites', 'Iogurtes'], 'Bebidas' => [], 'Limpeza' => []],
            'options' => ['Peso' => ['250 g', '500 g', '1 kg', '5 kg'], 'Embalagem' => ['Unidade', 'Fardo']],
            'attributes' => ['peso' => ['Peso ou volume', '1 kg'], 'ingredientes' => ['Ingredientes', 'Lista do rótulo'], 'alergicos' => ['Contém', 'Glúten'], 'conservar' => ['Conservar', 'Em local seco'], 'origem' => ['Origem', 'Produtor local']],
            'texts' => ['search' => 'O que falta na sua casa?', 'featured' => 'Ofertas da semana', 'latest' => 'Para a despensa', 'newsletter' => 'Encarte por e-mail', 'newsletter_text' => 'As ofertas da semana antes de sair de casa.'],
        ],
    ],
    'saude' => [
        'name' => 'Saúde', 'group' => 'Dia a dia', 'uses' => 'Farmácias, drogarias, clínicas, laboratórios e produtos hospitalares', 'words' => 'remédio',
        'colors' => ['primary' => '#0a5c7a', 'accent' => '#ff6b5e', 'wash' => '#ecf5f7', 'ink' => '#10272f', 'footer' => '#06323f'], 'letters' => ['figtree', 'figtree', '800'], 'radius' => '12px',
        'kit' => [
            'categories' => ['Cuidados diários' => ['Curativos', 'Termômetros', 'Bolsas térmicas'], 'Vitaminas' => ['Vitamina C', 'Vitamina D', 'Multivitamínicos'], 'Higiene' => ['Bucal', 'Corpo', 'Mãos'], 'Mamãe e bebê' => ['Fraldas', 'Assaduras'], 'Ortopedia' => ['Joelho', 'Punho', 'Coluna'], 'Hospitalar' => []],
            'options' => ['Tamanho' => ['P', 'M', 'G', 'GG'], 'Quantidade' => ['30 cápsulas', '60 cápsulas', '120 cápsulas']],
            'attributes' => ['indicacao' => ['Indicação', 'Conforme o rótulo'], 'modo-de-uso' => ['Modo de uso', 'Conforme o rótulo'], 'composicao' => ['Composição', 'Lista do rótulo'], 'registro' => ['Registro na Anvisa', 'Número do rótulo'], 'validade' => ['Validade', '24 meses']],
            'texts' => ['search' => 'Busque por produto ou marca', 'featured' => 'Cuidados de todo dia', 'latest' => 'Novos na loja', 'newsletter' => 'Saúde em dia', 'newsletter_text' => 'Ofertas e lembretes de cuidado.'],
        ],
    ],
    'pet-shop' => [
        'name' => 'Pet shop', 'group' => 'Dia a dia', 'uses' => 'Rações, acessórios, banho e tosa e clínicas veterinárias', 'words' => 'veterinário cachorro gato',
        'colors' => ['primary' => '#4a2c83', 'accent' => '#ffb703', 'wash' => '#f4f0fa', 'ink' => '#21173a', 'footer' => '#25124a'], 'letters' => ['baloo-2', 'nunito', '800'], 'radius' => '22px',
        'kit' => [
            'categories' => ['Cães' => ['Ração para cães', 'Petiscos', 'Brinquedos', 'Coleiras'], 'Gatos' => ['Ração para gatos', 'Areia', 'Arranhadores'], 'Pássaros' => [], 'Peixes' => ['Aquários', 'Alimento'], 'Banho e tosa' => [], 'Farmácia pet' => ['Antipulgas', 'Vermífugos']],
            'options' => ['Peso' => ['1 kg', '3 kg', '10 kg', '15 kg'], 'Porte' => ['Mini', 'Pequeno', 'Médio', 'Grande'], 'Sabor' => ['Frango', 'Carne', 'Peixe']],
            'attributes' => ['especie' => ['Para', 'Cães adultos'], 'idade' => ['Idade', 'A partir de 12 meses'], 'composicao' => ['Composição', 'Lista do rótulo'], 'medidas' => ['Medidas', '40 x 30 cm'], 'modo-de-uso' => ['Modo de uso', 'Conforme a embalagem']],
            'texts' => ['search' => 'Busque ração, brinquedo ou marca', 'featured' => 'Eles pedem mais', 'latest' => 'Novidades para o seu pet', 'newsletter' => 'Notícias para tutores', 'newsletter_text' => 'Ofertas de ração e dicas de cuidado.'],
        ],
    ],
    'papelaria' => [
        'name' => 'Papelaria', 'group' => 'Dia a dia', 'uses' => 'Material escolar, material de escritório e artigos de papelaria', 'words' => 'escola escritório',
        'colors' => ['primary' => '#24408e', 'accent' => '#ff7f6b', 'wash' => '#f0f2fa', 'ink' => '#161d36', 'footer' => '#131f49'], 'letters' => ['quicksand', 'quicksand', '700'], 'radius' => '10px',
        'kit' => [
            'categories' => ['Escolar' => ['Cadernos', 'Mochilas', 'Estojos'], 'Escrita' => ['Canetas', 'Lápis', 'Marca-textos'], 'Escritório' => ['Papel', 'Organização', 'Grampeadores'], 'Arte' => ['Tintas', 'Pincéis', 'Papéis especiais'], 'Agendas' => []],
            'options' => ['Cor' => ['Azul', 'Preto', 'Vermelho', 'Rosa', 'Verde'], 'Folhas' => ['80 folhas', '96 folhas', '160 folhas']],
            'attributes' => ['formato' => ['Formato', 'A5'], 'gramatura' => ['Gramatura', '90 g/m²'], 'pauta' => ['Pauta', 'Pontilhada'], 'quantidade' => ['Quantidade', '12 unidades'], 'ponta' => ['Ponta', '0,7 mm']],
            'texts' => ['search' => 'Busque caderno, caneta ou marca', 'featured' => 'Volta às aulas', 'latest' => 'Papéis novos', 'newsletter' => 'Novidades por e-mail', 'newsletter_text' => 'Listas prontas, lançamentos e ofertas.'],
        ],
    ],
    'produtos-naturais' => [
        'name' => 'Produtos naturais', 'group' => 'Comida e bebida', 'uses' => 'Produtos orgânicos, integrais e alimentação saudável',
        'colors' => ['primary' => '#4b5d23', 'accent' => '#e3a63b', 'wash' => '#f5f3e7', 'ink' => '#23281a', 'footer' => '#262f12', 'paper' => '#fffefa'], 'letters' => ['lora', 'figtree', '600'], 'radius' => '16px',
        'kit' => [
            'categories' => ['Grãos e cereais' => ['Granolas', 'Aveias', 'Quinoas'], 'Castanhas' => [], 'Farinhas' => [], 'Chás e ervas' => [], 'Orgânicos' => ['Mel', 'Café', 'Azeites'], 'Sem glúten' => [], 'Suplementos naturais' => []],
            'options' => ['Peso' => ['100 g', '250 g', '500 g', '1 kg']],
            'attributes' => ['ingredientes' => ['Ingredientes', 'Lista do rótulo'], 'alergicos' => ['Contém', 'Castanhas'], 'certificacao' => ['Certificação', 'Orgânico Brasil'], 'origem' => ['Origem', 'Sul de Minas'], 'conservar' => ['Conservar', 'Em pote fechado']],
            'texts' => ['search' => 'Busque grão, chá ou farinha', 'featured' => 'Para a mesa de todo dia', 'latest' => 'Da nova colheita', 'newsletter' => 'Receitas e novidades', 'newsletter_text' => 'O que chegou e como preparar.'],
        ],
    ],
    'agropecuaria' => [
        'name' => 'Agropecuária', 'group' => 'Obra, carro e indústria', 'uses' => 'Produtos agrícolas, rações, sementes e equipamentos', 'words' => 'fazenda sítio',
        'colors' => ['primary' => '#2f4a1e', 'accent' => '#f08a24', 'wash' => '#f3f1e6', 'ink' => '#1d2415', 'footer' => '#18270e'], 'letters' => ['bitter', 'public-sans', '800'], 'radius' => '6px',
        'kit' => [
            'categories' => ['Sementes' => ['Hortaliças', 'Pastagem', 'Grãos'], 'Nutrição animal' => ['Bovinos', 'Aves', 'Equinos'], 'Adubos' => [], 'Ferramentas' => ['Manuais', 'Motorizadas'], 'Irrigação' => [], 'Cercas e arames' => [], 'Vestuário' => []],
            'options' => ['Peso' => ['1 kg', '5 kg', '25 kg', '50 kg']],
            'attributes' => ['indicacao' => ['Indicado para', 'Gado de leite'], 'composicao' => ['Composição', 'Lista do rótulo'], 'rendimento' => ['Rendimento', '10 kg por hectare'], 'epoca' => ['Época de plantio', 'Setembro a novembro'], 'registro' => ['Registro no Mapa', 'Número do rótulo']],
            'texts' => ['search' => 'Busque semente, ração ou ferramenta', 'featured' => 'Na lida', 'latest' => 'Chegou no galpão', 'newsletter' => 'Notícias do campo', 'newsletter_text' => 'Ofertas de cada safra no seu e-mail.'],
        ],
    ],
    'embalagens' => [
        'name' => 'Embalagens', 'group' => 'Obra, carro e indústria', 'uses' => 'Descartáveis, embalagens comerciais e industriais',
        'colors' => ['primary' => '#7a4a1e', 'accent' => '#39b6a4', 'wash' => '#f6f1ea', 'ink' => '#2a1e13', 'footer' => '#33200f'], 'letters' => ['space-grotesk', 'space-grotesk', '700'], 'radius' => '4px',
        'kit' => [
            'categories' => ['Caixas' => ['E-commerce', 'Mudança', 'Presente'], 'Sacolas' => ['Papel', 'Plástico'], 'Descartáveis' => ['Copos', 'Pratos', 'Talheres'], 'Para alimentos' => ['Marmitas', 'Potes'], 'Fitas e proteção' => ['Fitas', 'Plástico-bolha']],
            'options' => ['Quantidade' => ['25 unidades', '50 unidades', '100 unidades', '500 unidades'], 'Tamanho' => ['P', 'M', 'G', 'GG']],
            'attributes' => ['medidas' => ['Medidas internas', '20 x 15 x 10 cm'], 'material' => ['Material', 'Papelão kraft'], 'suporta' => ['Suporta até', '5 kg'], 'alimentos' => ['Contato com alimentos', 'Sim'], 'personaliza' => ['Personalização', 'A partir de 500 unidades']],
            'texts' => ['search' => 'Busque por medida ou tipo', 'featured' => 'Mais compradas', 'latest' => 'Novas medidas', 'newsletter' => 'Preços por e-mail', 'newsletter_text' => 'Condições de atacado e medidas novas.'],
        ],
    ],
    'limpeza' => [
        'name' => 'Limpeza', 'group' => 'Dia a dia', 'uses' => 'Produtos de limpeza, higiene e equipamentos',
        'colors' => ['primary' => '#0067a5', 'accent' => '#a6e22e', 'wash' => '#ebf5fb', 'ink' => '#0e2536', 'footer' => '#003a5e'], 'letters' => ['outfit', 'outfit', '700'], 'radius' => '18px',
        'kit' => [
            'categories' => ['Cozinha' => ['Detergentes', 'Desengordurantes', 'Esponjas'], 'Banheiro' => [], 'Roupas' => ['Sabão', 'Amaciantes', 'Tira-manchas'], 'Pisos' => [], 'Equipamentos' => ['Vassouras e rodos', 'Baldes', 'Aspiradores'], 'Profissional' => ['Galões', 'Dispensers']],
            'options' => ['Volume' => ['500 ml', '1 litro', '2 litros', '5 litros'], 'Fragrância' => ['Neutro', 'Lavanda', 'Limão']],
            'attributes' => ['uso' => ['Onde usar', 'Pisos e azulejos'], 'diluicao' => ['Diluição', '50 ml para 5 litros'], 'rendimento' => ['Rendimento', '100 litros'], 'composicao' => ['Composição', 'Lista do rótulo'], 'cuidados' => ['Cuidados', 'Manter longe de crianças']],
            'texts' => ['search' => 'Busque por produto ou ambiente', 'featured' => 'Casa limpa', 'latest' => 'Novidades', 'newsletter' => 'Ofertas por e-mail', 'newsletter_text' => 'Promoções e dicas para cada ambiente.'],
        ],
    ],
    'variedades' => [
        'name' => 'Lojas de variedades', 'group' => 'Dia a dia', 'uses' => 'Utilidades, importados e produtos diversos', 'words' => 'bazar',
        'colors' => ['primary' => '#d1322b', 'accent' => '#1ec8d8', 'wash' => '#fbf1ef', 'ink' => '#2b1412', 'footer' => '#5c1310'], 'letters' => ['rubik', 'rubik', '800'], 'radius' => '8px',
        'kit' => [
            'categories' => ['Utilidades' => ['Cozinha', 'Organização', 'Limpeza'], 'Brinquedos' => [], 'Eletrônicos' => ['Cabos', 'Fones', 'Luminárias'], 'Papelaria' => [], 'Beleza' => [], 'Festa' => [], 'Ferramentas' => []],
            'options' => ['Cor' => ['Azul', 'Preto', 'Branco', 'Vermelho', 'Sortido']],
            'attributes' => ['material' => ['Material', 'Plástico'], 'medidas' => ['Medidas', '20 x 10 cm'], 'quantidade' => ['Quantidade', '1 unidade'], 'cuidados' => ['Cuidados', 'Lavar com água e sabão']],
            'texts' => ['search' => 'Aqui tem de tudo. Busque', 'featured' => 'Bom e barato', 'latest' => 'Acabou de chegar', 'newsletter' => 'Ofertas por e-mail', 'newsletter_text' => 'Toda semana tem coisa nova.'],
        ],
    ],
];
