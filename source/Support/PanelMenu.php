<?php

declare(strict_types=1);

namespace Source\Support;

use Source\Services\Sites\Modules;

/**
 * Menu lateral do painel, separado em Gestão, Canais de venda e Geral.
 *
 * Item: chave da tela, endereço, nome e permissão. Um grupo "direct" abre a tela dele, sem lista; o "fixed" fica preso embaixo.
 */
final class PanelMenu
{
    public const GROUPS = [
        'inicio' => ['label' => 'Início', 'icon' => 'grid-outline', 'section' => '', 'direct' => true, 'items' => [['dash', '/painel/dash', 'Início', 'dashboard.view']]],
        'analises' => ['label' => 'Análises', 'icon' => 'stats-chart-outline', 'section' => '', 'items' => [
            ['loja-relatorios', '/painel/loja/relatorios', 'Relatórios', 'shop.orders'],
            ['reports', '/painel/reports', 'Visitas', 'reports.view'],
            ['loja-buscas', '/painel/loja/buscas', 'Buscas', 'shop.marketing'],
        ]],
        'vendas' => ['label' => 'Vendas', 'icon' => 'receipt-outline', 'section' => 'Gestão', 'items' => [
            ['loja', '/painel/loja', 'Resumo de vendas', 'shop.orders'],
            ['loja-pedidos', '/painel/loja/pedidos', 'Pedidos', 'shop.orders'],
            ['loja-vendas', '/painel/loja/vendas', 'Vender pela conversa', 'shop.sales'],
            ['loja-saidas', '/painel/loja/saidas', 'Separação e saída', 'shop.orders'],
            ['loja-vales', '/painel/loja/vales', 'Vales-presente', 'shop.orders'],
            ['loja-trocas', '/painel/loja/trocas', 'Trocas e devoluções', 'shop.orders'],
        ]],
        'produtos' => ['label' => 'Produtos', 'icon' => 'shirt-outline', 'section' => 'Gestão', 'items' => [
            ['loja-produtos', '/painel/loja/produtos', 'Produtos', 'shop.catalog'],
            ['loja-categorias', '/painel/loja/categorias', 'Categorias', 'shop.catalog'],
            ['loja-marcas', '/painel/loja/marcas', 'Marcas', 'shop.catalog'],
            ['loja-tamanhos', '/painel/loja/tamanhos', 'Sugestão de tamanho', 'shop.catalog'],
            ['loja-importar', '/painel/loja/importar', 'Trazer de outra loja', 'shop.catalog'],
            ['loja-etiquetas', '/painel/loja/produtos/etiquetas', 'Etiquetas de produto', 'shop.catalog'],
            ['loja-estoque', '/painel/loja/estoque/saida', 'Saída avulsa', 'shop.catalog'],
            ['loja-avaliacoes', '/painel/loja/avaliacoes', 'Avaliações', 'shop.marketing'],
        ]],
        'clientes' => ['label' => 'Clientes', 'icon' => 'people-outline', 'section' => 'Gestão', 'items' => [
            ['loja-clientes', '/painel/loja/clientes', 'Clientes', 'users.manage'],
            ['loja-conversas', '/painel/loja/conversas', 'Conversas do site', 'shop.orders'],
            ['loja-atacado', '/painel/loja/atacado', 'Atacado', 'shop.marketing'],
            ['loja-dados', '/painel/loja/dados-pessoais', 'Dados pessoais', 'users.manage'],
        ]],
        'promocoes' => ['label' => 'Promoções', 'icon' => 'pricetags-outline', 'section' => 'Gestão', 'items' => [
            ['loja-promocoes', '/painel/loja/promocoes', 'Promoções', 'shop.marketing'],
            ['loja-ofertas', '/painel/loja/ofertas', 'Ofertas com data', 'shop.marketing'],
            ['loja-metas', '/painel/loja/metas', 'Metas e brindes', 'shop.marketing'],
            ['loja-cupons', '/painel/loja/cupons', 'Cupons', 'shop.marketing'],
            ['loja-indicacoes', '/painel/loja/indicacoes', 'Indique e ganhe', 'shop.marketing'],
            ['loja-regras', '/painel/loja/regras', 'Regras de venda', 'shop.marketing'],
        ]],
        'marketing' => ['label' => 'Marketing', 'icon' => 'megaphone-outline', 'section' => 'Gestão', 'items' => [
            ['loja-redes', '/painel/loja/redes', 'Redes e anúncios', 'shop.social'],
            ['loja-carrinhos', '/painel/loja/carrinhos', 'Carrinhos e avisos', 'shop.marketing'],
            ['loja-whatsapp', '/painel/loja/whatsapp', 'Avisos no WhatsApp', 'shop.marketing'],
            ['loja-roletas', '/painel/loja/roletas', 'Roleta de descontos', 'shop.marketing'],
            ['loja-novidades', '/painel/loja/novidades', 'Contatos', 'shop.marketing'],
            ['loja-campanhas', '/painel/loja/campanhas', 'Campanhas de e-mail', 'shop.marketing'],
            ['loja-emails', '/painel/loja/emails', 'Textos dos e-mails', 'shop.marketing'],
        ]],
        'negocio' => ['label' => 'Meu Negócio', 'icon' => 'wallet-outline', 'section' => 'Minha empresa', 'direct' => true, 'items' => [['negocio', '/painel/negocio', 'Meu Negócio', 'finance.view']]],
        'comercial' => ['label' => 'Meu Comercial', 'icon' => 'briefcase-outline', 'section' => 'Minha empresa', 'direct' => true, 'items' => [['comercial', '/painel/comercial', 'Meu Comercial', 'crm.view']]],
        'rh' => ['label' => 'Meu RH', 'icon' => 'id-card-outline', 'section' => 'Minha empresa', 'direct' => true, 'items' => [['rh', '/painel/rh', 'Meu RH', 'hr.view']]],
        'loja-virtual' => ['label' => 'Loja virtual', 'icon' => 'storefront-outline', 'section' => 'Canais de venda', 'items' => [
            ['site-aparencia', '/painel/site/aparencia', 'Visual da loja', 'settings.manage'],
            ['site-layouts', '/painel/site/layouts', 'Layouts', 'settings.manage'],
            ['site-checkout', '/painel/site/checkout', 'Visual do checkout', 'settings.manage'],
            ['slides', '/painel/slides', 'Banners', 'slides.manage'],
            ['reels', '/painel/reels', 'Reels', 'slides.manage'],
            ['site-inicio', '/painel/site/inicio', 'Página inicial', 'slides.manage'],
            ['site-landings', '/painel/site/landing-pages', 'Landing pages', 'slides.manage'],
            ['site-menus', '/painel/site/menus', 'Menus', 'pages.manage'],
            ['pages', '/painel/pages', 'Páginas internas', 'pages.manage'],
            ['loja-politicas', '/painel/loja/politicas', 'Políticas', 'pages.manage'],
            ['blog', '/painel/blog/home', 'Notícias', 'articles.manage'],
            ['faqs', '/painel/faqs', 'Perguntas frequentes', 'faqs.manage'],
            ['media', '/painel/media', 'Imagens', 'media.manage'],
            ['space', '/painel/espaco', 'Espaço em disco', 'media.manage'],
        ]],
        'marketplaces' => ['label' => 'Marketplaces', 'icon' => 'git-network-outline', 'section' => 'Canais de venda', 'items' => [['loja-canais', '/painel/loja/canais', 'Mercado Livre', 'shop.integrations'], ['loja-canais-bling', '/painel/loja/canais/bling', 'Shopee e TikTok Shop', 'shop.integrations']]],
        'pagamentos' => ['label' => 'Pagamentos', 'icon' => 'card-outline', 'section' => 'Geral', 'direct' => true, 'items' => [['loja-pagamentos', '/painel/loja/pagamentos', 'Pagamentos', 'shop.integrations']]],
        'entregas' => ['label' => 'Entregas', 'icon' => 'cube-outline', 'section' => 'Geral', 'direct' => true, 'items' => [['loja-entregas', '/painel/loja/entregas', 'Entregas', 'shop.integrations']]],
        'integracoes' => ['label' => 'Integrações', 'icon' => 'extension-puzzle-outline', 'section' => 'Geral', 'direct' => true, 'items' => [['loja-integracoes', '/painel/loja/integracoes', 'Integrações', 'shop.integrations']]],
        'modulos' => ['label' => 'Módulos', 'icon' => 'apps-outline', 'section' => '', 'direct' => true, 'fixed' => true, 'items' => [['modulos', '/painel/modulos', 'Módulos', 'sites.manage']]],
        'configuracoes' => ['label' => 'Configurações', 'icon' => 'settings-outline', 'section' => '', 'fixed' => true, 'items' => [
            ['settings', '/painel/settings', 'Dados da loja', 'settings.manage'],
            ['sites', '/painel/sites', 'Sites deste painel', 'sites.manage'],
            ['users', '/painel/users', 'Usuários', 'users.manage'],
            ['loja-enderecos', '/painel/loja/enderecos', 'Endereços antigos', 'shop.marketing'],
            ['notifications', '/painel/notifications', 'Avisos', 'notifications.manage'],
            ['history', '/painel/historico', 'Histórico', 'audit.view'],
            ['system-logs', '/painel/system-logs', 'Registros', 'logs.view'],
        ]],
        'atendimento' => ['label' => 'Atendimento', 'icon' => 'help-circle-outline', 'section' => '', 'direct' => true, 'fixed' => true, 'items' => [['atendimento', '/painel/atendimento', 'Atendimento', 'studio.access']]],
    ];

    private const PLAIN = ['Visual da loja' => 'Visual', 'Páginas internas' => 'Páginas', 'Dados da loja' => 'Dados do site'];
    private const PLAIN_GROUPS = ['loja-virtual' => ['label' => 'Site', 'icon' => 'globe-outline', 'section' => 'Conteúdo'], 'marketing' => ['label' => 'Marketing']];

    /**
     * Só o que o site aberto tem ligado e a pessoa pode abrir. Grupo sem nenhuma tela fica de fora.
     *
     * @param callable(string):bool $can
     * @return array<string,array{label:string,icon:string,section:string,direct:bool,fixed:bool,open:bool,items:list<array{0:string,1:string,2:string,3:string}>}>
     */
    public static function visible(callable $can, string $current): array
    {
        $menu = [];
        $shop = Modules::on('produtos');
        foreach (self::GROUPS as $key => $group) {
            $items = array_values(array_filter($group['items'], static fn(array $item): bool => $can($item[3]) && Modules::allows($item[1], 'painel')));
            if ($items) {
                if (!$shop) {
                    // Num site sem loja, os nomes não podem falar em loja.
                    $items = array_map(static fn(array $item): array => [$item[0], $item[1], self::PLAIN[$item[2]] ?? $item[2], $item[3]], $items);
                    $group = array_replace($group, array_intersect_key(self::PLAIN_GROUPS[$key] ?? [], $group));
                }
                $menu[$key] = ['items' => $items, 'open' => in_array($current, array_column($items, 0), true)] + $group + ['direct' => false, 'fixed' => false];
            }
        }
        return $menu;
    }
}
