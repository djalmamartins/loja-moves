<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Clientes da loja, separados da equipe: quem tem conta e quem comprou sem criar uma.
 *
 * Quem comprou sem conta é reconhecido pelo e-mail do pedido. Pedido de marketplace sem e-mail não
 * identifica ninguém e fica só na lista de pedidos.
 */
final class CustomerList
{
    public const FILTERS = ['compraram' => 'Já compraram', 'sem-compra' => 'Nunca compraram', 'parados' => 'Sem comprar há 90 dias', 'sem-conta' => 'Compraram sem conta', 'atacado' => 'Revendedores aprovados'];
    public const ORDERS = ['recentes' => 'Mais novos', 'gasto' => 'Maior total gasto', 'compras' => 'Mais compras', 'ultima' => 'Última compra', 'nome' => 'Nome'];

    /** Situações em que o pedido foi pago, as mesmas dos relatórios. */
    private const PAID = "'paid','processing','shipped','delivered'";

    /** Quem entra no painel: perfil acima de "Usuário" ou alguma permissão liberada só para a pessoa. A tabela users vem com o apelido "u". */
    public const TEAM = "(EXISTS (SELECT 1 FROM access_user_roles tr JOIN access_roles t ON t.id=tr.role_id WHERE tr.user_id=u.id AND t.slug<>'user')
        OR EXISTS (SELECT 1 FROM access_user_overrides tx WHERE tx.user_id=u.id AND tx.effect='allow')
        OR (u.level>=5 AND NOT EXISTS (SELECT 1 FROM access_user_roles tn WHERE tn.user_id=u.id)))";

    /** Conta de um pedido: a que comprou ou, na compra sem entrar, a que tem o mesmo e-mail. */
    private const PURCHASES = "SELECT COALESCE(o.user_id, m.id) account, IF(COALESCE(o.user_id, m.id) IS NULL, o.customer_email, '') guest, MAX(o.id) last_id, MIN(o.created_at) first_at,
            SUM(o.status IN (" . self::PAID . ")) paid, COALESCE(SUM(IF(o.status IN (" . self::PAID . "), o.total, 0)),0) spent, MAX(IF(o.status IN (" . self::PAID . "), COALESCE(o.paid_at, o.created_at), NULL)) last_paid
        FROM shop_orders o LEFT JOIN users m ON o.user_id IS NULL AND m.email=o.customer_email
        WHERE o.user_id IS NOT NULL OR o.customer_email<>'' GROUP BY account, guest";

    /** @return array{q:string,filtro:string,ordem:string} */
    public static function clean(array $input): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? mb_substr(trim($input[$key]), 0, 100) : '';
        return ['q' => $text('q'), 'filtro' => isset(self::FILTERS[$text('filtro')]) ? $text('filtro') : '', 'ordem' => isset(self::ORDERS[$text('ordem')]) ? $text('ordem') : 'recentes'];
    }

    public static function totals(array $filters): object
    {
        [$from, $params] = self::query($filters);
        return Db::one("SELECT COUNT(*) customers, COALESCE(SUM(c.paid>0),0) buyers, COALESCE(SUM(c.paid),0) paid, COALESCE(SUM(c.spent),0) spent FROM {$from}", $params);
    }

    /** @return list<object> */
    public static function rows(array $filters, int $limit, int $offset): array
    {
        [$from, $params] = self::query($filters);
        $order = ['recentes' => 'c.since DESC', 'gasto' => 'c.spent DESC', 'compras' => 'c.paid DESC', 'ultima' => 'c.last_paid DESC', 'nome' => 'c.name'][$filters['ordem']];
        // O último pedido completa cidade e telefone de quem não preencheu na conta.
        return array_map(self::ready(...), Db::all(
            "SELECT c.*, l.customer_name, l.customer_document, l.customer_phone, l.ship_city, l.ship_state FROM {$from} ORDER BY {$order}, c.ref DESC LIMIT {$limit} OFFSET {$offset}",
            $params
        ));
    }

    /** @param string $ref número da conta ou "v" e o número de um pedido de quem comprou sem conta */
    public static function find(string $ref): ?object
    {
        if (!preg_match('/^(v?)([1-9]\d{0,9})$/', $ref, $part)) {
            return null;
        }
        if ($part[1] === '') {
            $where = 'c.account=:id';
            $params = ['id' => (int)$part[2]];
        } else {
            $order = Db::one('SELECT o.customer_email, COALESCE(o.user_id, u.id) account FROM shop_orders o LEFT JOIN users u ON o.user_id IS NULL AND u.email=o.customer_email WHERE o.id=:id', ['id' => (int)$part[2]]);
            if (!$order || (!$order->account && (string)$order->customer_email === '')) {
                return null;
            }
            // Quem criou a conta depois passa a ter a ficha da conta.
            [$where, $params] = $order->account ? ['c.account=:id', ['id' => $order->account]] : ['c.account IS NULL AND c.email=:id', ['id' => $order->customer_email]];
        }
        $row = Db::one('SELECT c.*, l.customer_name, l.customer_document, l.customer_phone, l.ship_zipcode, l.ship_street, l.ship_number, l.ship_complement, l.ship_district, l.ship_city, l.ship_state FROM ' . self::base() . " WHERE {$where}", $params);
        return $row ? self::ready($row) : null;
    }

    /** @return list<object> */
    public static function purchases(object $customer, int $limit = 100): array
    {
        [$where, $params] = $customer->account
            ? ['o.user_id=:u OR (o.user_id IS NULL AND o.customer_email=:e)', ['u' => $customer->account, 'e' => $customer->email]]
            : ['o.user_id IS NULL AND o.customer_email=:e', ['e' => $customer->email]];
        return Db::all("SELECT o.* FROM shop_orders o WHERE {$where} ORDER BY o.id DESC LIMIT {$limit}", $params);
    }

    /** @return \Generator<list<mixed>> */
    public static function export(array $filters): \Generator
    {
        yield ['Nome', 'E-mail', 'CPF ou CNPJ', 'Telefone', 'Cidade', 'UF', 'Tem conta', 'Compras pagas', 'Total gasto', 'Última compra', 'Cliente desde'];
        for ($offset = 0; $rows = self::rows($filters, 500, $offset); $offset += 500) {
            foreach ($rows as $c) {
                yield [$c->name, $c->email, $c->document, $c->phone, $c->ship_city, $c->ship_state, $c->account ? 'Sim' : 'Não', $c->paid, str_replace('.', ',', Money::decimal(Money::cents($c->spent))),
                    $c->last_paid ? date('d/m/Y', strtotime($c->last_paid)) : '', date('d/m/Y', strtotime($c->since))];
            }
        }
    }

    /** Telefone brasileiro como as pessoas escrevem; outros formatos saem como estão. */
    public static function phone(?string $phone): string
    {
        return preg_match('/^(\d{2})(\d{4,5})(\d{4})$/', (string)$phone, $p) ? "({$p[1]}) {$p[2]}-{$p[3]}" : (string)$phone;
    }

    private static function base(): string
    {
        return "(SELECT u.id account, CAST(u.id AS CHAR) ref, TRIM(CONCAT(u.first_name,' ',u.last_name)) name, u.email, u.document, u.phone_cell phone, u.created_at since,
                    COALESCE(p.paid,0) paid, COALESCE(p.spent,0) spent, p.last_paid, p.last_id, (SELECT r.status FROM shop_resellers r WHERE r.user_id=u.id) reseller
                FROM users u LEFT JOIN (" . self::PURCHASES . ") p ON p.account=u.id WHERE u.status<>'trash' AND NOT " . self::TEAM . "
                UNION ALL
                SELECT NULL, CONCAT('v',g.last_id), n.customer_name, n.customer_email, n.customer_document, n.customer_phone, g.first_at, g.paid, g.spent, g.last_paid, g.last_id, NULL
                FROM (" . self::PURCHASES . ") g JOIN shop_orders n ON n.id=g.last_id WHERE g.account IS NULL) c LEFT JOIN shop_orders l ON l.id=c.last_id";
    }

    /** @return array{0:string,1:array<string,string>} */
    private static function query(array $filters): array
    {
        $where = [match ($filters['filtro']) {
            'compraram' => 'c.paid>0', 'sem-compra' => 'c.paid=0', 'sem-conta' => 'c.account IS NULL', 'atacado' => "c.reseller='approved'",
            'parados' => 'c.last_paid<DATE_SUB(NOW(), INTERVAL 90 DAY)', default => '1=1',
        }];
        $params = [];
        if ($filters['q'] !== '') {
            $like = static fn(string $value): string => '%' . addcslashes($value, '%_\\') . '%';
            $match = 'c.name LIKE :q OR c.email LIKE :q';
            $params['q'] = $like($filters['q']);
            // Documento e telefone são guardados sem pontos. O CNPJ pode ter letras.
            $digits = preg_replace('/\D/', '', $filters['q']);
            if (strlen($digits) >= 4 && preg_match('/^[\d\s().\/+-]+$/', $filters['q'])) {
                $match .= ' OR c.document LIKE :d OR c.phone LIKE :d OR l.customer_phone LIKE :d';
                $params['d'] = $like($digits);
            }
            if (preg_match('/^(?=.*\d)(?=.*[a-z])[\da-z.\/-]{4,18}$/i', $filters['q'])) {
                $match .= ' OR c.document LIKE :cnpj';
                $params['cnpj'] = $like(clean_document($filters['q']));
            }
            $where[] = "({$match})";
        }
        return [self::base() . ' WHERE ' . implode(' AND ', $where), $params];
    }

    private static function ready(object $row): object
    {
        // O cadastro do Organic Code guarda nomes com os acentos e sinais em forma de entidade HTML.
        $row->name = html_entity_decode((string)$row->name, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: (string)$row->customer_name;
        $row->phone = (string)$row->phone !== '' ? $row->phone : $row->customer_phone;
        return $row;
    }
}
