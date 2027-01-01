<?php

/**
 * Identidade do CMS, igual em todas as lojas. A marca de cada loja fica em config/lojas e em Loja virtual > Visual da loja.
 *
 * Moves e Shop dividem o mesmo S. Para trocar o nome, basta mudar aqui: login, menu, rodapé, títulos e e-mails leem deste arquivo.
 */

// A cor da marca sai só daqui: ícone, painel da loja, painel da Moves, site de vendas e e-mails. Antes: azul #1f64d6, depois roxo #9d00ff.
$color = '#6425c9';
$icon = (string)file_get_contents(dirname(__DIR__) . '/container/cms/studio/v1/assets/images/moves/moveshop.svg');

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
    'color' => $color,
    // O mesmo símbolo, pintado com a cor da marca e pronto para a página.
    'icon' => 'data:image/svg+xml,' . rawurlencode((string)preg_replace('/#[0-9a-f]{6}/i', $color, $icon, 1)),

    // Cores do painel. Botões, links e item atual do menu usam o destaque; os tons claros e escuros saem dele.
    'panel_accent' => $color,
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
