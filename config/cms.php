<?php

/**
 * Identidade do CMS, igual em todas as lojas. A marca de cada loja fica em config/lojas e em Loja virtual > Visual da loja.
 *
 * O nome é provisório. Para trocar, basta mudar aqui: login, menu, rodapé, títulos e e-mails leem deste arquivo.
 */
return [
    'name' => 'Moves CMS',
    'version' => '1.0.0',
    'tagline' => 'Loja, conteúdo e canais de venda no mesmo lugar.',

    'maker' => 'Moves',
    'maker_url' => 'https://moves.com.br',
    // Crédito no rodapé das lojas. Deixe vazio para não mostrar.
    'credit' => 'Desenvolvido pela Moves',

    // Caminhos a partir de container/cms/studio/v1/assets/images/
    'symbol' => 'moves/simbolo.svg',
    'maker_logo' => 'moves/logo.svg',
    'maker_logo_dark' => 'moves/logo-escuro.svg',
    'color' => '#7411b8',

    // Cores do painel. Botões, links e item atual do menu usam o destaque; os tons claros e escuros saem dele.
    'panel_accent' => '#1f64d6',
    'panel_canvas' => '#eef0f4',
    'panel_menu' => '#ffffff',

    // Tela Atendimento do painel. O que ficar vazio não aparece.
    'support_guides' => '',    // endereço da base de conhecimento, com https://
    'support_whatsapp' => '',  // com DDD
    'support_phone' => '',     // com DDD, do jeito que deve ser lido
    'support_email' => '',
    'support_hours' => '',     // por exemplo: Segunda a sexta, das 9h às 18h
    'support_feedback' => '',  // e-mail que recebe sugestões
];
