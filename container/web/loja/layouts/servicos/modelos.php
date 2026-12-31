<?php

/**
 * Modelos que usam as telas da estrutura Serviços: pedido de orçamento no lugar do carrinho.
 *
 * 'sale' diz o que cada serviço mostra: quote é só o orçamento, sem preço; price é o preço com o orçamento;
 * buy é a compra pela loja, com o orçamento ao lado.
 */
return [
    'servicos-financeiros' => [
        'name' => 'Serviços financeiros', 'group' => 'Serviços', 'uses' => 'Bancos, financeiras, seguradoras e correspondentes bancários', 'words' => 'banco empréstimo', 'sale' => 'quote',
        'colors' => ['primary' => '#0c3b5c', 'accent' => '#3ddc97', 'wash' => '#eef4f6', 'ink' => '#10222e', 'footer' => '#072335'], 'letters' => ['manrope', 'manrope', '800'], 'radius' => '14px',
        'kit' => [
            'categories' => ['Crédito' => ['Consignado', 'Pessoal', 'Imobiliário'], 'Seguros' => ['Auto', 'Vida', 'Residência', 'Empresa'], 'Consórcios' => [], 'Investimentos' => [], 'Para empresas' => []],
            'options' => [],
            'attributes' => ['publico' => ['Para quem', 'Pessoa física'], 'documentos' => ['Documentos', 'RG, CPF e comprovante de renda'], 'prazo' => ['Prazo', 'Até 60 meses'], 'custo' => ['Taxas e custo total', 'Informe o CET']],
            'texts' => ['search' => 'Do que você precisa?', 'featured' => 'Como podemos ajudar', 'latest' => 'Mais soluções', 'newsletter' => 'Informação sem enrolação', 'newsletter_text' => 'Conteúdo sobre dinheiro uma vez por mês.'],
        ],
    ],
    'servicos-profissionais' => [
        'name' => 'Serviços profissionais', 'group' => 'Serviços', 'uses' => 'Contabilidade, advocacia, engenharia e arquitetura', 'words' => 'advogado contador engenheiro arquiteto consultor', 'sale' => 'quote',
        'colors' => ['primary' => '#2a2f3a', 'accent' => '#c8a26a', 'wash' => '#f2f1ee', 'ink' => '#1c2029', 'footer' => '#171a21'], 'letters' => ['source-serif-4', 'public-sans', '600'], 'radius' => '0px',
        'kit' => [
            'categories' => ['Para empresas' => ['Abertura de empresa', 'Contabilidade mensal', 'Contratos'], 'Para você' => ['Imposto de renda', 'Família', 'Imóveis'], 'Projetos' => ['Arquitetura', 'Estrutural', 'Interiores'], 'Consultoria' => [], 'Laudos' => []],
            'options' => [],
            'attributes' => ['atendimento' => ['Atendimento', 'Presencial e online'], 'prazo' => ['Prazo médio', '15 dias'], 'documentos' => ['Documentos', 'Lista enviada no primeiro contato'], 'responsavel' => ['Responsável', 'Nome e registro no conselho']],
            'texts' => ['search' => 'Busque por serviço', 'featured' => 'Áreas de atuação', 'latest' => 'Outros serviços', 'newsletter' => 'Boletim do escritório', 'newsletter_text' => 'Prazos e mudanças que afetam você.'],
        ],
    ],
    'educacao' => [
        'name' => 'Educação', 'group' => 'Serviços', 'uses' => 'Escolas, cursos, idiomas e treinamentos', 'words' => 'professor curso', 'sale' => 'buy',
        'colors' => ['primary' => '#2f2fa2', 'accent' => '#ffb400', 'wash' => '#f0f0fa', 'ink' => '#191938', 'footer' => '#17174f'], 'letters' => ['sora', 'figtree', '700'], 'radius' => '12px',
        'kit' => [
            'categories' => ['Idiomas' => ['Inglês', 'Espanhol', 'Português para estrangeiros'], 'Profissionalizantes' => ['Tecnologia', 'Gestão', 'Saúde'], 'Reforço escolar' => [], 'Preparatórios' => ['Vestibular', 'Concursos'], 'Para empresas' => []],
            'options' => ['Turma' => ['Manhã', 'Tarde', 'Noite', 'Sábado'], 'Modalidade' => ['Presencial', 'Online ao vivo', 'Gravado']],
            'attributes' => ['carga' => ['Carga horária', '40 horas'], 'nivel' => ['Nível', 'Iniciante'], 'inicio' => ['Início das aulas', '10 de março'], 'certificado' => ['Certificado', 'Sim'], 'requisitos' => ['Requisitos', 'Ensino médio']],
            'texts' => ['search' => 'O que você quer aprender?', 'featured' => 'Inscrições abertas', 'latest' => 'Outros cursos', 'newsletter' => 'Novas turmas', 'newsletter_text' => 'Avisamos quando abrir inscrição.'],
        ],
    ],
    'turismo' => [
        'name' => 'Turismo e hospedagem', 'group' => 'Serviços', 'uses' => 'Hotéis, pousadas e agências de viagens', 'words' => 'hotel pousada viagem', 'sale' => 'price',
        'colors' => ['primary' => '#075e68', 'accent' => '#ff8552', 'wash' => '#edf6f5', 'ink' => '#0f2a2d', 'footer' => '#04363c'], 'letters' => ['fraunces', 'figtree', '600'], 'radius' => '18px',
        'kit' => [
            'categories' => ['Quartos' => ['Casal', 'Família', 'Chalés'], 'Pacotes' => ['Praia', 'Serra', 'Internacional'], 'Passeios' => ['Trilhas', 'Barco', 'Cidade'], 'Eventos' => []],
            'options' => ['Pessoas' => ['1 pessoa', '2 pessoas', '3 pessoas', '4 pessoas'], 'Temporada' => ['Baixa', 'Alta', 'Feriado']],
            'attributes' => ['duracao' => ['Duração', '3 noites'], 'inclui' => ['Inclui', 'Café da manhã e estacionamento'], 'saida' => ['Saída', 'Belo Horizonte'], 'acomoda' => ['Acomoda', '2 adultos e 1 criança'], 'cancelamento' => ['Cancelamento', 'Grátis até 7 dias antes']],
            'texts' => ['search' => 'Para onde você quer ir?', 'featured' => 'Próximas saídas', 'latest' => 'Mais roteiros', 'newsletter' => 'Roteiros por e-mail', 'newsletter_text' => 'Datas novas e preços de baixa temporada.'],
        ],
    ],
    'servicos-gerais' => [
        'name' => 'Serviços gerais', 'group' => 'Serviços', 'uses' => 'Lavanderias, chaveiros, gráficas e assistência técnica', 'words' => 'conserto eletricista encanador', 'sale' => 'price',
        'colors' => ['primary' => '#1746a2', 'accent' => '#ffd43b', 'wash' => '#eff3fb', 'ink' => '#14203a', 'footer' => '#0c2659'], 'letters' => ['rubik', 'rubik', '700'], 'radius' => '10px',
        'kit' => [
            'categories' => ['Lavanderia' => ['Roupas', 'Edredons', 'Tapetes'], 'Chaveiro' => ['Cópias', 'Abertura', 'Troca de segredo'], 'Gráfica' => ['Cartões', 'Banners', 'Adesivos'], 'Assistência técnica' => ['Celulares', 'Computadores', 'Eletrodomésticos'], 'Reparos em casa' => []],
            'options' => ['Prazo' => ['Normal', 'Expresso'], 'Quantidade' => ['100 unidades', '500 unidades', '1.000 unidades']],
            'attributes' => ['prazo' => ['Prazo', '2 dias úteis'], 'atendimento' => ['Atendimento', 'Na loja ou na sua casa'], 'garantia' => ['Garantia do serviço', '90 dias'], 'regiao' => ['Região', 'Bairros atendidos']],
            'texts' => ['search' => 'Qual serviço você procura?', 'featured' => 'Mais pedidos', 'latest' => 'Outros serviços', 'newsletter' => 'Promoções por e-mail', 'newsletter_text' => 'Um aviso quando tiver desconto.'],
        ],
    ],
    'imobiliario' => [
        'name' => 'Imobiliário', 'group' => 'Serviços', 'uses' => 'Imobiliárias, corretoras e administradoras', 'words' => 'imóvel casa apartamento corretor', 'sale' => 'price',
        'colors' => ['primary' => '#24433a', 'accent' => '#e0b080', 'wash' => '#f1f3ef', 'ink' => '#1a2622', 'footer' => '#142822'], 'letters' => ['outfit', 'figtree', '600'], 'radius' => '6px',
        'kit' => [
            'categories' => ['Comprar' => ['Apartamentos', 'Casas', 'Terrenos'], 'Alugar' => ['Apartamentos para alugar', 'Casas para alugar', 'Comerciais'], 'Lançamentos' => [], 'Temporada' => [], 'Administração' => []],
            'options' => [],
            'attributes' => ['bairro' => ['Bairro', 'Centro'], 'area' => ['Área', '78 m²'], 'quartos' => ['Quartos', '3, sendo 1 suíte'], 'vagas' => ['Vagas', '2'], 'condominio' => ['Condomínio', 'R$ 520'], 'iptu' => ['IPTU', 'R$ 1.200 por ano'], 'codigo' => ['Código', 'AP-104']],
            'texts' => ['search' => 'Busque por bairro ou código', 'featured' => 'Imóveis em destaque', 'latest' => 'Entraram agora', 'newsletter' => 'Imóveis por e-mail', 'newsletter_text' => 'Avisamos quando entrar algo parecido com o que você procura.'],
        ],
    ],
    'transporte' => [
        'name' => 'Transporte e logística', 'group' => 'Serviços', 'uses' => 'Transportadoras, entregas, fretes e locadoras', 'words' => 'frete mudança', 'sale' => 'quote',
        'colors' => ['primary' => '#1a2b4c', 'accent' => '#ff6b00', 'wash' => '#eff1f5', 'ink' => '#141d30', 'footer' => '#0d172b'], 'letters' => ['saira', 'public-sans', '700'], 'radius' => '4px',
        'kit' => [
            'categories' => ['Fretes' => ['Mudanças', 'Carga fechada', 'Carga fracionada'], 'Entregas' => ['Mesmo dia', 'Programadas'], 'Locação' => ['Carros', 'Vans', 'Caminhões'], 'Armazenagem' => [], 'Para empresas' => []],
            'options' => ['Período' => ['Diária', 'Semana', 'Mês']],
            'attributes' => ['regiao' => ['Região atendida', 'Sudeste'], 'capacidade' => ['Capacidade', '3 toneladas'], 'veiculo' => ['Veículo', 'Caminhão baú'], 'seguro' => ['Seguro da carga', 'Incluído'], 'prazo' => ['Prazo', '2 dias úteis']],
            'texts' => ['search' => 'O que você precisa levar?', 'featured' => 'Nossos serviços', 'latest' => 'Também fazemos', 'newsletter' => 'Notícias da operação', 'newsletter_text' => 'Rotas novas e avisos importantes.'],
        ],
    ],
];
