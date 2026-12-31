<?php

/** Modelos que usam as telas da estrutura Peças: lista em linhas, com ficha, código e quantidade. */
return [
    'construcao' => [
        'name' => 'Construção', 'group' => 'Obra, carro e indústria', 'uses' => 'Materiais de construção, ferragens, tintas, ferramentas e acabamentos', 'words' => 'depósito obra',
        'colors' => ['primary' => '#1d2b3a', 'accent' => '#ff9e1b', 'wash' => '#eff1f2', 'ink' => '#161c22', 'footer' => '#121b25'], 'letters' => ['oswald', 'public-sans', '600'], 'radius' => '4px',
        'kit' => [
            'categories' => ['Ferramentas' => ['Elétricas', 'Manuais', 'Medição'], 'Tintas' => ['Paredes', 'Madeira', 'Acessórios de pintura'], 'Hidráulica' => ['Tubos e conexões', 'Torneiras', 'Caixas-d\'água'], 'Elétrica' => ['Fios e cabos', 'Tomadas', 'Disjuntores'], 'Ferragens' => ['Parafusos', 'Dobradiças'], 'Básico' => ['Cimento', 'Argamassa'], 'Acabamento' => ['Pisos', 'Rejuntes']],
            'options' => ['Voltagem' => ['127 V', '220 V', 'Bivolt'], 'Cor' => ['Branco', 'Cinza', 'Areia', 'Preto'], 'Volume' => ['900 ml', '3,6 litros', '18 litros'], 'Medida' => ['1/2"', '3/4"', '1"']],
            'attributes' => ['aplicacao' => ['Aplicação', 'Alvenaria e concreto'], 'rendimento' => ['Rendimento', '300 m² por demão'], 'potencia' => ['Potência', '750 W'], 'medidas' => ['Medidas', '30 x 60 cm'], 'norma' => ['Norma', 'NBR'], 'garantia' => ['Garantia', '12 meses']],
            'texts' => ['search' => 'Busque material, ferramenta ou código', 'featured' => 'Para a obra andar', 'latest' => 'Novos no estoque', 'newsletter' => 'Preços da semana', 'newsletter_text' => 'Ofertas de material e ferramenta.'],
        ],
    ],
    'automotivo' => [
        'name' => 'Automotivo', 'group' => 'Obra, carro e indústria', 'uses' => 'Autopeças, oficinas, pneus, concessionárias e acessórios', 'words' => 'carro mecânica',
        'colors' => ['primary' => '#17181c', 'accent' => '#e10b17', 'wash' => '#f0f0f1', 'ink' => '#17181c', 'footer' => '#0d0e10'], 'letters' => ['saira', 'saira', '700'], 'radius' => '2px',
        'kit' => [
            'categories' => ['Pneus e rodas' => ['Aro 13', 'Aro 14', 'Aro 15', 'Aro 16'], 'Motor' => ['Filtros', 'Óleos', 'Velas'], 'Freios' => ['Pastilhas', 'Discos'], 'Suspensão' => ['Amortecedores', 'Molas'], 'Elétrica' => ['Baterias', 'Lâmpadas'], 'Acessórios' => ['Tapetes', 'Som', 'Capas']],
            'options' => ['Lado' => ['Dianteiro', 'Traseiro', 'Direito', 'Esquerdo'], 'Medida' => ['175/70 R13', '185/65 R14', '195/55 R15', '205/55 R16'], 'Quantidade' => ['Unidade', 'Par', 'Jogo com 4']],
            'attributes' => ['montadora' => ['Montadora', 'Informe a marca'], 'modelo' => ['Serve em', 'Modelo e versão'], 'ano' => ['Ano', '2015 a 2022'], 'codigo' => ['Código original', '000 000 000'], 'posicao' => ['Posição', 'Dianteira'], 'garantia' => ['Garantia', '3 meses']],
            'texts' => ['search' => 'Busque por peça, carro ou código', 'featured' => 'Revisão em dia', 'latest' => 'Peças novas', 'newsletter' => 'Lembrete de revisão', 'newsletter_text' => 'Ofertas de peças, pneus e óleo.'],
        ],
    ],
    'motociclismo' => [
        'name' => 'Motociclismo', 'group' => 'Obra, carro e indústria', 'uses' => 'Motos, peças, capacetes e acessórios', 'words' => 'moto',
        'colors' => ['primary' => '#2b2420', 'accent' => '#ff5a1f', 'wash' => '#f2efec', 'ink' => '#1f1a17', 'footer' => '#171310'], 'letters' => ['big-shoulders', 'figtree', '800', 'uppercase'], 'radius' => '0px',
        'kit' => [
            'categories' => ['Capacetes' => ['Fechados', 'Articulados', 'Abertos'], 'Vestuário' => ['Jaquetas', 'Luvas', 'Botas'], 'Peças' => ['Transmissão', 'Freios', 'Filtros'], 'Pneus' => [], 'Bagagem' => ['Baús', 'Alforjes'], 'Óleos' => []],
            'options' => ['Tamanho' => ['54', '56', '58', '60', '62', 'P', 'M', 'G', 'GG'], 'Cor' => ['Preto', 'Branco', 'Vermelho', 'Fosco']],
            'attributes' => ['moto' => ['Serve em', 'Marca e modelo'], 'ano' => ['Ano', '2018 a 2024'], 'certificacao' => ['Selo do Inmetro', 'Número do selo'], 'material' => ['Material', 'Couro'], 'peso' => ['Peso', '1.500 g'], 'garantia' => ['Garantia', '6 meses']],
            'texts' => ['search' => 'Busque capacete, peça ou moto', 'featured' => 'Pronto para a estrada', 'latest' => 'Chegou na garagem', 'newsletter' => 'Novidades da estrada', 'newsletter_text' => 'Equipamento novo e ofertas.'],
        ],
    ],
    'industria' => [
        'name' => 'Indústria', 'group' => 'Obra, carro e indústria', 'uses' => 'Máquinas, equipamentos, ferramentas e insumos',
        'colors' => ['primary' => '#0e4a5b', 'accent' => '#ffc400', 'wash' => '#edf1f2', 'ink' => '#122127', 'footer' => '#082a34'], 'letters' => ['space-grotesk', 'public-sans', '700'], 'radius' => '2px',
        'kit' => [
            'categories' => ['Máquinas' => ['Compressores', 'Motores', 'Bombas'], 'Ferramentas' => ['Corte', 'Solda', 'Medição'], 'Transmissão' => ['Rolamentos', 'Correias', 'Engrenagens'], 'Fixação' => ['Parafusos', 'Porcas', 'Arruelas'], 'EPIs' => ['Capacetes', 'Luvas', 'Óculos'], 'Insumos' => ['Lubrificantes', 'Abrasivos']],
            'options' => ['Tensão' => ['220 V', '380 V', '440 V'], 'Medida' => ['M6', 'M8', 'M10', 'M12'], 'Quantidade' => ['Unidade', 'Caixa com 50', 'Caixa com 100']],
            'attributes' => ['aplicacao' => ['Aplicação', 'Uso contínuo'], 'potencia' => ['Potência', '5 cv'], 'material' => ['Material', 'Aço carbono'], 'norma' => ['Norma', 'ISO ou DIN'], 'ca' => ['Número do CA', 'Para EPIs'], 'garantia' => ['Garantia', '12 meses']],
            'texts' => ['search' => 'Busque por produto, medida ou norma', 'featured' => 'Mais pedidos pela indústria', 'latest' => 'Novos no catálogo', 'newsletter' => 'Catálogo por e-mail', 'newsletter_text' => 'Itens novos e condições por volume.'],
            'benefits' => [['truck', 'Entrega programada', 'calcule pelo CEP'], ['box', 'Compra por volume', 'peça uma cotação'], ['user', 'Apoio técnico', 'fale com a gente'], ['card', 'Pix e cartão', 'pagamento protegido']],
        ],
    ],
];
