<?php

use Source\Services\Shop\Site;
use Source\Services\Sites\Sites;

/**
 * Perfil neutro dos outros sites do painel: usa o nome e a cor cadastrados em "Sites deste painel".
 * Textos, menus, logo e cores mudam no painel, em Página inicial, Menus e Aparência.
 */
$site = Sites::context();
$dark = '#' . implode('', array_map(static fn(string $pair): string => sprintf('%02x', (int)round(hexdec($pair) * 0.72)), str_split(ltrim($site->color, '#'), 2)));

return [
    'order_prefix' => 'S',
    'brand' => [
        'name' => $site->name, 'tagline' => (string)$site->description,
        // Enquanto ninguém envia um logo, o nome do site escrito faz o papel dele.
        'logo' => Sites::wordmark($site, '#171717'), 'logo_dark' => Sites::wordmark($site, '#ffffff'), 'symbol' => Sites::badge($site),
        'theme' => [
            'primary' => $site->color, 'primary-dark' => $dark, 'accent' => $site->color, 'on-primary' => Sites::ink($site->color), 'on-accent' => Sites::ink($site->color),
            'ink' => '#171717', 'muted' => '#5b5e69', 'line' => '#e8e8ec', 'paper' => '#ffffff', 'wash' => '#f7f7f8',
            'footer' => Site::contrast($site->color, '#ffffff') >= 7 ? $site->color : '#171717',
            'display' => "'Archivo', sans-serif", 'display-stretch' => '100%', 'display-weight' => '800', 'display-case' => 'none', 'radius' => '10px',
            'script' => "'Archivo', sans-serif", 'script-weight' => '800', 'script-turn' => '0deg', 'hero-ink' => '#171717', 'hero-mark' => '#171717',
        ],
        'site' => [],
    ],
    'texts' => ['topbar' => '', 'manifesto_title' => '', 'manifesto' => ''],
    'benefits' => [],
    'banners' => [],
    'menus' => [
        'items' => [['Início', '/'], ['Quem somos', '/p/sobre'], ['Blog', '/diario'], ['Dúvidas', '/ajuda'], ['Contato', '/p/contato']],
        'footer' => [
            ['title' => 'O site', 'items' => [['Quem somos', '/p/sobre'], ['Blog', '/diario'], ['Privacidade', '/p/privacidade']]],
            ['title' => 'Ajuda', 'items' => [['Perguntas frequentes', '/ajuda'], ['Contato', '/p/contato'], ['WhatsApp', 'whatsapp']]],
        ],
    ],
    'settings' => [], 'options' => [], 'attributes' => [], 'pages' => [], 'faq' => [],
];
