<?php

/** Layout Moda e acessórios: logo no centro, fotos em pé e páginas com bastante espaço. */
return [
    'contract' => 1,
    'name' => 'Moda e acessórios',
    'segment' => 'Roupas, bolsas, joias e acessórios',
    'description' => 'Logo no centro, destaque de ponta a ponta, vitrine com uma peça grande, chamadas em faixas e produto com fotos em pé.',
    'version' => '1.0.0',
    // Entram por cima do perfil da loja. O que for salvo em Visual da loja tem precedência.
    'theme' => [
        'primary' => '#5b1f33', 'primary-dark' => '#421423', 'secondary' => '#7d3a4e', 'accent' => '#e9c9c4', 'on-primary' => '#ffffff', 'on-accent' => '#3a0f1d',
        'ink' => '#241a1d', 'muted' => '#6f6064', 'line' => '#e5dcdb', 'paper' => '#ffffff', 'wash' => '#f1eeec', 'footer' => '#2a1119', 'radius' => '0px',
        'body' => "'Jost', system-ui, sans-serif", 'display' => "'Jost', sans-serif", 'display-stretch' => '100%', 'display-weight' => '400', 'display-case' => 'none',
        'script' => 'var(--display)', 'script-weight' => '400', 'script-turn' => '0deg', 'script-size' => '1', 'hero-ink' => '#241a1d', 'hero-mark' => '#241a1d', 'hero-back' => 'transparent',
    ],
    'fonts' => ['jost.woff2'],
    // Fontes que passam a aparecer em Visual da loja enquanto este layout está em uso.
    'families' => ['jost' => ['Jost', "'Jost', system-ui, sans-serif", 'jost.woff2']],
];
