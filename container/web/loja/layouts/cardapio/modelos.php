<?php

/** Modelos que usam as telas da estrutura Cardápio: categorias sempre à mão e pedido direto da lista. */
return [
    'alimentacao' => [
        'name' => 'Alimentação', 'group' => 'Comida e bebida', 'uses' => 'Restaurantes, lanchonetes, pizzarias, hamburguerias, padarias, cafeterias, sorveterias', 'words' => 'pizzaria hamburgueria lanche delivery marmita confeitaria doceria açaí',
        'colors' => ['primary' => '#b3261e', 'accent' => '#ffc145', 'wash' => '#faf3ea', 'ink' => '#2a1613', 'footer' => '#2a0f0c'], 'letters' => ['bricolage-grotesque', 'figtree', '800'], 'radius' => '14px',
        'kit' => [
            'categories' => ['Lanches' => ['Hambúrgueres', 'Sanduíches'], 'Pizzas' => ['Salgadas', 'Doces'], 'Pratos' => [], 'Padaria e café' => [], 'Sobremesas' => ['Sorvetes', 'Bolos'], 'Bebidas' => []],
            'options' => ['Tamanho' => ['Pequeno', 'Médio', 'Grande', 'Família'], 'Ponto' => ['Mal passado', 'Ao ponto', 'Bem passado']],
            'attributes' => ['serve' => ['Serve', '1 pessoa'], 'ingredientes' => ['Ingredientes', 'Pão, carne, queijo'], 'alergicos' => ['Contém', 'Glúten e leite'], 'peso' => ['Peso', '350 g']],
            'texts' => ['search' => 'O que você quer comer?', 'featured' => 'Mais pedidos', 'latest' => 'Do cardápio', 'newsletter' => 'Novidades da cozinha', 'newsletter_text' => 'Pratos novos e promoções da semana.'],
        ],
    ],
    'bebidas' => [
        'name' => 'Bebidas', 'group' => 'Comida e bebida', 'uses' => 'Distribuidoras, adegas e lojas de bebidas', 'words' => 'vinho cerveja',
        'colors' => ['primary' => '#5a1230', 'accent' => '#d8a24a', 'wash' => '#f4efea', 'ink' => '#24131a', 'footer' => '#260713'], 'letters' => ['literata', 'dm-sans', '600'], 'radius' => '4px',
        'kit' => [
            'categories' => ['Vinhos' => ['Tintos', 'Brancos', 'Rosés', 'Espumantes'], 'Cervejas' => ['Lager', 'IPA', 'Sem álcool'], 'Destilados' => ['Gin', 'Uísque', 'Cachaça'], 'Sem álcool' => ['Sucos', 'Refrigerantes', 'Águas'], 'Gelo e copos' => []],
            'options' => ['Volume' => ['350 ml', '600 ml', '750 ml', '1 litro'], 'Embalagem' => ['Unidade', 'Caixa com 6', 'Caixa com 12']],
            'attributes' => ['teor' => ['Teor alcoólico', '13%'], 'origem' => ['Origem', 'Serra Gaúcha'], 'uva' => ['Uva ou estilo', 'Merlot'], 'servir' => ['Servir a', '16 °C'], 'combina' => ['Combina com', 'Massas e queijos']],
            'texts' => ['search' => 'Busque por rótulo ou uva', 'topbar' => 'Venda proibida para menores de 18 anos. Beba com moderação.', 'featured' => 'Escolhas da adega', 'latest' => 'Rótulos novos', 'newsletter' => 'Notícias da adega', 'newsletter_text' => 'Rótulos novos e ofertas. Só para maiores de 18 anos.'],
        ],
    ],
    'conveniencia' => [
        'name' => 'Conveniência', 'group' => 'Comida e bebida', 'uses' => 'Lojas de conveniência e postos de combustíveis', 'words' => 'posto',
        'colors' => ['primary' => '#0b4f3c', 'accent' => '#ff8a3d', 'wash' => '#eef4f0', 'ink' => '#12211c', 'footer' => '#06291f'], 'letters' => ['rubik', 'rubik', '800'], 'radius' => '10px',
        'kit' => [
            'categories' => ['Bebidas geladas' => ['Águas', 'Refrigerantes', 'Energéticos'], 'Lanches' => ['Salgados', 'Sanduíches'], 'Doces' => ['Chocolates', 'Balas'], 'Café' => [], 'Para o carro' => ['Aditivos', 'Limpeza automotiva'], 'Higiene' => []],
            'options' => ['Volume' => ['269 ml', '350 ml', '600 ml', '2 litros'], 'Quantidade' => ['Unidade', 'Pacote com 6']],
            'attributes' => ['peso' => ['Peso ou volume', '350 ml'], 'alergicos' => ['Contém', 'Leite'], 'validade' => ['Validade', '6 meses']],
            'texts' => ['search' => 'Do que você precisa agora?', 'featured' => 'Sai mais', 'latest' => 'Na prateleira', 'newsletter' => 'Promoções da semana', 'newsletter_text' => 'Um resumo do que está mais barato.'],
        ],
    ],
];
