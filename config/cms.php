<?php

/**
 * Identidade do CMS, igual em todas as lojas. A marca de cada loja fica em config/lojas e em Aparência, no painel.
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
];
