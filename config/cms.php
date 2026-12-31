<?php

/**
 * Identidade do CMS, igual em todas as lojas. A marca de cada loja fica em config/lojas e em Loja virtual > Visual da loja.
 *
 * Moves e Shop dividem o mesmo S. Para trocar o nome, basta mudar aqui: login, menu, rodapé, títulos e e-mails leem deste arquivo.
 */
return [
    'name' => 'Moveshop',
    // Letra do nome que ganha a cor de destaque no menu e na entrada. Vazio não destaca nada.
    'name_accent' => 's',
    'version' => '1.0.0',
    'tagline' => 'Loja, conteúdo e canais de venda no mesmo lugar.',

    'maker' => 'Moves',
    'maker_url' => 'https://moves.com.br',
    // Assinatura no rodapé das lojas, seguida do coração e do logo. Deixe vazio para não mostrar.
    'credit' => 'Desenvolvido com',

    // Caminhos a partir de container/cms/studio/v1/assets/images/
    'symbol' => 'moves/moveshop.svg',
    'maker_logo' => 'moves/logo.svg',
    'maker_logo_dark' => 'moves/logo-escuro.svg',
    'color' => '#1f64d6',

    // Cores do painel. Botões, links e item atual do menu usam o destaque; os tons claros e escuros saem dele.
    'panel_accent' => '#1f64d6',
    'panel_canvas' => '#eef0f4',
    'panel_menu' => '#ffffff',

    // Tela Atendimento do painel. Os contatos ficam no .env de cada instalação, nunca aqui. O que ficar vazio não aparece.
    'support_guides' => getenv('SUPPORT_GUIDES') ?: '',
    'support_whatsapp' => getenv('SUPPORT_WHATSAPP') ?: '',
    'support_phone' => getenv('SUPPORT_PHONE') ?: '',
    'support_email' => getenv('SUPPORT_EMAIL') ?: '',
    'support_hours' => getenv('SUPPORT_HOURS') ?: '',
    'support_feedback' => getenv('SUPPORT_FEEDBACK') ?: '',
];
