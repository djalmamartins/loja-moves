<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Sites\Contents;
use Source\Services\Sites\Sites;

use Source\Services\Shop\Ai\Attendant;
use Source\Services\Shop\Ai\Providers;
use Source\Services\Shop\Erp\Sync as ErpSync;
use Source\Services\Shop\WhatsApp\Contacts as WhatsAppContacts;
use Source\Services\Shop\WhatsApp\Senders as WhatsAppSenders;

/**
 * Privacidade, cookies, trocas e termos de compra. O texto nasce de um modelo preenchido com os dados da loja e com os serviços ligados nela,
 * e acompanha as mudanças. Quem edita a página passa a ter o próprio texto, que a loja nunca troca sozinha.
 */
final class Policies
{
    /** Modelo => título, endereço da página, nome curto e descrição para buscadores. */
    public const TEMPLATES = [
        'privacidade' => ['Política de privacidade', 'privacidade', 'Privacidade', 'Quais dados a loja usa, para quê, com quem divide e como pedir acesso, correção ou exclusão.'],
        'cookies' => ['Política de cookies', 'cookies', 'Cookies', 'Quais cookies a loja usa, por quanto tempo, e como aceitar, recusar ou mudar a escolha.'],
        'trocas' => ['Trocas e devoluções', 'trocas-e-devolucoes', 'Trocas e devoluções', 'Como desistir da compra, trocar, devolver e receber o dinheiro de volta.'],
        'termos' => ['Termos de compra', 'termos', 'Termos de compra', 'Como funcionam preço, pagamento, entrega e cancelamento nas compras desta loja.'],
    ];

    /** @return array{hygiene:bool,email:string,officer:string} */
    public static function settings(): array
    {
        return [
            'hygiene' => Store::setting('policies.hygiene', Layouts::all()[Layouts::active()]['structure'] === 'praia' ? '1' : '0') === '1',
            'email' => trim((string)Store::setting('policies.email')) ?: trim((string)CONF_MAIL_SUPPORT),
            'officer' => trim((string)Store::setting('policies.officer')),
        ];
    }

    /** O pedido de troca e devolução é feito na página do pedido, quando esse recurso existe na instalação. */
    public static function returnsOnline(): bool
    {
        return class_exists(ReturnRules::class) && !Layouts::quotes();
    }

    /**
     * Prazos e custos das trocas, nos mesmos ajustes que o recurso de trocas usa. A desistência nunca fica abaixo dos 7 dias da lei.
     *
     * @return array{regret:int,defect:int,size:?int,freight:string,credit:int} size: null enquanto ninguém decidiu, 0 quando a loja não troca
     */
    public static function returns(): array
    {
        $number = static fn(string $name, int $default): int => ctype_digit($value = (string)Store::setting("returns.{$name}")) ? (int)$value : $default;
        $size = $number('size_days', -1);
        return [
            'regret' => max(7, $number('regret_days', 7)), 'defect' => max(90, $number('defect_days', 90)), 'size' => $size >= 0 ? $size : (self::returnsOnline() ? 30 : null),
            'freight' => self::returnsOnline() ? ReturnRules::sizeFreight() : (string)Store::setting('returns.size_freight'), 'credit' => max(1, $number('credit_days', 365)),
        ];
    }

    public static function save(bool $hygiene, string $email, string $officer): void
    {
        $email = trim($email);
        if ($email !== '' && !is_email($email)) {
            throw new ShopException('Confira o e-mail de privacidade.');
        }
        foreach (['hygiene' => $hygiene ? '1' : '0', 'email' => $email, 'officer' => mb_substr(trim($officer), 0, 120)] as $name => $value) {
            Store::set("policies.{$name}", $value);
        }
    }

    /** @return list<array{0:string,1:string,2:string}> o que falta para os textos ficarem completos: nome, motivo e onde preencher */
    public static function missing(): array
    {
        $shop = self::shop();
        $checks = [
            [$shop['company'], 'Razão social ou nome completo', 'A lei pede o nome de quem vende.', '/painel/settings#contact'],
            [$shop['document'], 'CNPJ ou CPF', 'Precisa aparecer na loja.', '/painel/loja/entregas'],
            [$shop['address'], 'Endereço', 'Rua, número, cidade e estado de onde a loja funciona.', '/painel/settings#contact'],
            [CONF_MAIL_SUPPORT, 'E-mail de atendimento', 'É por ele que o cliente fala com a loja e que chegam as solicitações.', '/painel/settings#contact'],
        ];
        return array_values(array_map(static fn(array $check): array => array_slice($check, 1), array_filter($checks, static fn(array $check): bool => !$check[0])));
    }

    /** @return array{name:string,company:string,document:string,address:string} vazio quando a loja não preencheu */
    public static function shop(): array
    {
        $document = clean_document(Store::setting('store.document'));
        $address = CONF_SITE_ADDR_STREET && CONF_SITE_ADDR_CITY
            ? implode(', ', array_filter([CONF_SITE_ADDR_STREET, CONF_SITE_ADDR_NUMBER, CONF_SITE_ADDR_COMPLEMENT, CONF_SITE_ADDR_DISTRICT])) . ' - ' . CONF_SITE_ADDR_CITY . '/' . CONF_SITE_ADDR_STATE . (CONF_SITE_ADDR_ZIPCODE ? ', CEP ' . CONF_SITE_ADDR_ZIPCODE : '')
            : '';
        return [
            'name' => (string)CONF_SITE_NAME, 'company' => Site::company()['store_legal_name'], 'address' => $address,
            'document' => match (strlen($document)) {
                14 => 'CNPJ ' . format_document($document),
                11 => 'CPF ' . format_document($document),
                default => '',
            },
        ];
    }

    /** @return ?array{name:string,keeps:string} empresa de IA que recebe as conversas do atendente, só com ele ligado de verdade */
    public static function ai(): ?array
    {
        return Attendant::on() ? Providers::current()->company() : null;
    }

    /** @return array<string,string> empresas que recebem dados de quem compra, só as ligadas: nome e o que fazem */
    public static function partners(): array
    {
        $ai = self::ai();
        return array_filter([
            'Mercado Pago' => Store::enabled('payment.mercadopago.enabled') ? 'processa o pagamento' : '',
            'Asaas' => Store::enabled('payment.asaas.enabled') ? 'processa o pagamento' : '',
            'Melhor Envio' => Store::enabled('shipping.melhorenvio.enabled') ? 'calcula o frete e gera a etiqueta da transportadora' : '',
            'Bling' => ErpSync::active() ? 'emite a nota fiscal e organiza pedidos e estoque' : '',
            'WhatsApp (Meta)' => WhatsAppSenders::current()->real() && WhatsAppContacts::questions() ? 'entrega os avisos que você pediu para receber' : '',
        ]) + ($ai ? [$ai['name'] => 'fornece a inteligência artificial do atendente. Recebe suas mensagens, o CEP que você informar e o resultado das consultas, como produtos, frete, situação, itens e rastreio do pedido. ' . $ai['keeps']] : []);
    }

    public static function html(string $template): string
    {
        if (!isset(self::TEMPLATES[$template])) {
            throw new \InvalidArgumentException("Modelo desconhecido: {$template}");
        }
        $shop = self::shop();
        $rules = self::settings();
        $e = static fn(mixed $value): string => htmlspecialchars((string)$value);
        ob_start();
        try {
            require dirname(__DIR__, 3) . "/config/politicas/{$template}.php";
            return trim((string)preg_replace('/>\s+</', '><', (string)ob_get_contents()));
        } finally {
            ob_end_clean();
        }
    }

    /** O texto de hoje. Grava na página quando mudou, para a data de atualização ser a verdadeira. */
    public static function refresh(object $page): object
    {
        if (!isset(self::TEMPLATES[$page->template ?? ''])) {
            return $page;
        }
        $html = self::html($page->template);
        if ($html !== $page->content) {
            Db::run('UPDATE pages SET content=:c WHERE id=:id', ['c' => $html, 'id' => $page->id]);
            $page = Db::one('SELECT * FROM pages WHERE id=:id', ['id' => $page->id]);
        }
        return $page;
    }

    /** O texto enviado pelo editor é o mesmo do modelo? Espaços e quebras de linha não contam. */
    public static function same(string $left, string $right): bool
    {
        $plain = static fn(string $html): string => (string)preg_replace('/\s+/u', '', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return $plain($left) === $plain($right);
    }

    /** @return array<string,?object> modelo => página da loja, também a de texto próprio, ou null se não existe */
    public static function pages(string $columns = '*'): array
    {
        $pages = array_fill_keys(array_keys(self::TEMPLATES), null);
        $rows = Db::all("SELECT {$columns} FROM pages WHERE " . Contents::where('page', Sites::main()->id));
        foreach (self::TEMPLATES as $key => [, $uri]) {
            foreach ($rows as $row) {
                if ($row->template === $key || ($row->uri === $uri && $row->template === null && !$pages[$key])) {
                    $pages[$key] = $row;
                }
            }
        }
        return $pages;
    }

    /** @return array<string,string> modelo => endereço, só das páginas publicadas */
    public static function addresses(): array
    {
        $site = Sites::context();
        // As políticas prontas são do site principal; outro site só mostra as que tiver publicado.
        $own = $site->id === Sites::main()->id ? null : array_column(Db::all("SELECT uri FROM pages WHERE status='post' AND " . Contents::where('page', $site->id)), 'uri');
        $shown = static fn(?object $page): bool => $page?->status === 'post' && ($own === null || in_array($page->uri, $own, true));
        return array_map(static fn(object $page): string => url("/p/{$page->uri}"), array_filter(self::pages('uri, template, status'), $shown));
    }

    /**
     * Para o pé da página: as políticas que os menus ainda não mostram, para não repetir.
     *
     * @param array<int,array{items:array}> $columns
     * @return array<string,string> endereço => nome
     */
    public static function links(array $columns = []): array
    {
        $shown = [];
        foreach ($columns as $column) {
            array_push($shown, ...array_column(Site::links($column['items']), 'link'));
        }
        $links = [];
        foreach (self::addresses() as $key => $address) {
            if (!in_array($address, $shown, true)) {
                $links[$address] = self::TEMPLATES[$key][2];
            }
        }
        return $links;
    }

    /** Põe o modelo na página. O texto que estava lá fica guardado. */
    public static function adopt(string $template): object
    {
        [$title, $uri, , $description] = self::TEMPLATES[$template] ?? throw new ShopException('Modelo desconhecido.');
        $html = self::html($template);
        $page = self::pages()[$template];
        if (!$page) {
            $id = Db::insert('pages', ['title' => $title, 'uri' => $uri, 'description' => $description, 'template' => $template, 'content' => $html, 'status' => 'post']);
            Contents::save('page', $id, [Sites::main()->id]);
        } else {
            $id = (int)$page->id;
            if ($page->template === null) {
                Db::run("UPDATE pages SET own_content=content, content=:c, template=:t, status='post' WHERE id=:id", ['c' => $html, 't' => $template, 'id' => $id]);
            }
        }
        return Db::one('SELECT * FROM pages WHERE id=:id', ['id' => $id]);
    }

    /** Volta ao texto que a loja tinha antes do modelo. */
    public static function giveBack(string $template): void
    {
        if (Db::run('UPDATE pages SET content=own_content, own_content=NULL, template=NULL WHERE template=:t AND own_content IS NOT NULL', ['t' => $template])->rowCount() !== 1) {
            throw new ShopException('Não há texto anterior guardado.');
        }
    }

    /** Numa loja nova. Não mexe em página que já existe. */
    public static function install(): void
    {
        foreach (self::pages() as $template => $page) {
            $page ?? self::adopt($template);
        }
    }

    /** @return list<string> serviços ligados que um texto próprio de privacidade ou de cookies não cita */
    public static function unmentioned(string $template, object $page): array
    {
        $names = array_map(static fn(string $key): string => Consents::SERVICES[$key][0], Consents::services());
        $names = match ($template) {
            'privacidade' => [...array_keys(self::partners()), ...$names],
            'cookies' => $names,
            default => [],
        };
        $text = mb_strtolower(strip_tags((string)$page->content));
        return array_values(array_filter($names, static fn(string $name): bool => !str_contains($text, mb_strtolower(explode(' (', $name)[0]))));
    }
}
