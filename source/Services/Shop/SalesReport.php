<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Vendas de um período. Conta o pedido na data em que foi pago e deixa os reembolsados de fora. */
final class SalesReport
{
    public const PERIODS = ['7' => 'Últimos 7 dias', '30' => 'Últimos 30 dias', '90' => 'Últimos 90 dias', 'mes' => 'Este mês', 'anterior' => 'Mês passado', 'datas' => 'Escolher datas'];

    /** @var array<string,array{0:string,1:string,2:string}> tabela => título, expressão do grupo e texto para vazio */
    private const GROUPS = [
        'pagamentos' => ['Forma de pagamento', OrderSearch::PAYMENT, 'Fora da loja'],
        'canais' => ['Canal', 'o.channel', ''],
        'estados' => ['Estado', 'o.ship_state', 'Sem endereço'],
        'cupons' => ['Cupom', 'o.coupon_code', 'Sem cupom'],
        'clientes' => ['Cliente', 'o.customer_email', 'Sem e-mail'],
    ];
    public const TABLES = ['produtos' => 'Produtos mais vendidos', 'cancelados' => 'Produtos mais cancelados', 'pagamentos' => 'Forma de pagamento', 'canais' => 'Canal', 'estados' => 'Estado', 'cupons' => 'Cupom', 'clientes' => 'Clientes que mais compraram'];

    private function __construct(public readonly string $period, public readonly \DateTimeImmutable $from, public readonly \DateTimeImmutable $to, public readonly string $channel)
    {
    }

    public static function read(array $input, ?\DateTimeImmutable $today = null): self
    {
        $today = ($today ?? new \DateTimeImmutable())->setTime(0, 0);
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $period = isset(self::PERIODS[$text('periodo')]) ? $text('periodo') : '30';
        [$from, $to] = match ($period) {
            'mes' => [$today->modify('first day of this month'), $today],
            'anterior' => [$today->modify('first day of last month'), $today->modify('last day of last month')],
            'datas' => [self::date($text('de')) ?? $today->modify('-29 days'), self::date($text('ate')) ?? $today],
            default => [$today->modify('-' . ((int)$period - 1) . ' days'), $today],
        };
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        // Dois anos bastam para comparar e não travam o banco.
        $from = max($from, $to->modify('-731 days'));
        return new self($period, $from, $to, isset(Channels::LABELS[$text('canal')]) ? $text('canal') : '');
    }

    private static function date(string $typed): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $typed);
        return $date && $date->format('Y-m-d') === $typed ? $date : null;
    }

    public function days(): int
    {
        return $this->from->diff($this->to)->days + 1;
    }

    /** O mesmo número de dias logo antes, para comparar. */
    public function previous(): self
    {
        return new self($this->period, $this->from->modify("-{$this->days()} days"), $this->from->modify('-1 day'), $this->channel);
    }

    /** O mesmo período sem os dias antes de $start, e de um canal só se pedido. Null quando não sobra nenhum dia. */
    public function since(?\DateTimeImmutable $start, ?string $channel = null): ?self
    {
        return $start && $start > $this->to ? null : new self($this->period, $start ? max($this->from, $start) : $this->from, $this->to, $channel ?? $this->channel);
    }

    /** @return array{sales:int,orders:int,average:int,pieces:int,discount:int,shipping:int} valores em centavos */
    public function totals(): array
    {
        [$where, $params] = $this->paid();
        $row = Db::one("SELECT COUNT(*) orders, COALESCE(SUM(o.total),0) total, COALESCE(SUM(o.discount),0) discount, COALESCE(SUM(o.shipping),0) shipping FROM shop_orders o WHERE {$where}", $params);
        $pieces = (int)Db::value("SELECT COALESCE(SUM(i.quantity),0) FROM shop_order_items i JOIN shop_orders o ON o.id=i.order_id WHERE {$where} AND i.gift=0", $params);
        $sales = Money::cents($row->total);
        return ['sales' => $sales, 'orders' => (int)$row->orders, 'average' => $row->orders ? intdiv($sales, (int)$row->orders) : 0, 'pieces' => $pieces, 'discount' => Money::cents($row->discount), 'shipping' => Money::cents($row->shipping)];
    }

    /** Devolvido em dinheiro ou vale no período, de pedidos que continuam valendo. Os reembolsados inteiros já saem das vendas. */
    public function returned(): int
    {
        [$where, $params] = $this->range("o.status IN ('paid','processing','shipped','delivered') AND r.status='done' AND r.resolution<>'exchange'", 'r.done_at');
        $returned = Money::cents(Db::value("SELECT COALESCE(SUM(r.money+r.shipping+r.adjustment),0) FROM shop_returns r JOIN shop_orders o ON o.id=r.order_id WHERE {$where}", $params));
        [$where, $params] = $this->range("o.status='delivered' AND v.closed_paid IS NOT NULL", 'v.closed_at');
        return $returned + Money::cents(Db::value("SELECT COALESCE(SUM(v.closed_amount),0) FROM shop_vouchers v JOIN shop_orders o ON o.id=v.order_id WHERE {$where}", $params));
    }

    /** O que já vendeu, mais o ritmo até ontem nos dias que faltam. Só com três dias completos e alguma venda neles. */
    public function projection(): ?int
    {
        $done = $this->to->format('j') - 1;
        if ($this->period !== 'mes' || $done < 3) {
            return null;
        }
        $before = (new self('datas', $this->from, $this->to->modify('-1 day'), $this->channel))->totals()['sales'];
        if (!$before) {
            return null;
        }
        $pace = $before / $done;
        $today = $this->totals()['sales'] - $before;
        return (int)round($before + max($today, $pace) + $pace * ((int)$this->to->format('t') - $done - 1));
    }

    /** @return array{unit:string,points:array<string,int>} centavos por dia, ou por mês em períodos longos, com os vazios zerados */
    public function series(): array
    {
        $monthly = $this->days() > 92;
        [$where, $params] = $this->paid();
        $format = $monthly ? '%Y-%m' : '%Y-%m-%d';
        $points = [];
        for ($day = $this->from; $day <= $this->to; $day = $day->modify($monthly ? 'first day of next month' : '+1 day')) {
            $points[$day->format($monthly ? 'Y-m' : 'Y-m-d')] = 0;
        }
        foreach (Db::all("SELECT DATE_FORMAT(o.paid_at, '{$format}') slot, SUM(o.total) total FROM shop_orders o WHERE {$where} GROUP BY slot", $params) as $row) {
            $points[$row->slot] = Money::cents($row->total);
        }
        return ['unit' => $monthly ? 'mês' : 'dia', 'points' => $points];
    }

    /** @return list<object{label:string,detail:string,orders:int,quantity:int,total:int}> */
    public function table(string $name, ?int $limit = 10): array
    {
        $cut = $limit ? " LIMIT {$limit}" : '';
        if ($name === 'produtos' || $name === 'cancelados') {
            [$where, $params] = $name === 'produtos' ? $this->paid() : $this->lost();
            $rows = Db::all(
                "SELECT MAX(i.name) label, MIN(i.product_id) product_id, COUNT(DISTINCT o.id) orders, SUM(i.quantity) quantity, SUM(i.total) total FROM shop_order_items i JOIN shop_orders o ON o.id=i.order_id
                 WHERE {$where} AND i.gift=0 GROUP BY COALESCE(CONCAT('p', i.product_id), i.sku) ORDER BY quantity DESC, total DESC{$cut}",
                $params
            );
        } else {
            [, $group, $empty] = self::GROUPS[$name];
            [$where, $params] = $this->paid();
            $skip = $name === 'cupons' ? ' AND o.coupon_code IS NOT NULL' : '';
            $rows = Db::all("SELECT {$group} grouped, MAX(o.customer_name) person, COUNT(*) orders, 0 quantity, SUM(o.total) total FROM shop_orders o WHERE {$where}{$skip} GROUP BY grouped ORDER BY total DESC, orders DESC{$cut}", $params);
            foreach ($rows as $row) {
                $row->label = match ($name) {
                    'pagamentos' => OrderSearch::PAYMENTS[$row->grouped] ?? ($row->grouped ?: $empty),
                    'canais' => Channels::LABELS[$row->grouped] ?? $row->grouped,
                    'clientes' => $row->grouped ? $row->person : $empty,
                    default => $row->grouped ?: $empty,
                };
                $row->detail = $name === 'clientes' ? (string)$row->grouped : '';
            }
        }
        foreach ($rows as $row) {
            $row->detail ??= '';
            $row->orders = (int)$row->orders;
            $row->quantity = (int)$row->quantity;
            $row->total = Money::cents($row->total);
        }
        return $rows;
    }

    /** @return \Generator<list<string>> */
    public function export(string $name): \Generator
    {
        $pieces = in_array($name, ['produtos', 'cancelados'], true);
        yield array_merge([$pieces ? 'Produto' : self::GROUPS[$name][0]], $name === 'clientes' ? ['E-mail'] : [], ['Pedidos'], $pieces ? ['Peças'] : [], [$pieces ? 'Valor dos itens' : 'Vendas']);
        foreach ($this->table($name, null) as $row) {
            yield array_merge([$row->label], $name === 'clientes' ? [$row->detail] : [], [(string)$row->orders], $pieces ? [(string)$row->quantity] : [], [str_replace('.', ',', Money::decimal($row->total))]);
        }
    }

    /** @return array<string,string> para montar links com o mesmo recorte */
    public function query(): array
    {
        return array_filter(['periodo' => $this->period, 'canal' => $this->channel] + ($this->period === 'datas' ? ['de' => $this->from->format('Y-m-d'), 'ate' => $this->to->format('Y-m-d')] : []));
    }

    private function paid(): array
    {
        return $this->range("o.status IN ('paid','processing','shipped','delivered')", 'o.paid_at');
    }

    /** Cancelados e reembolsados, pela data do pedido: quem não pagou não tem data de pagamento. */
    private function lost(): array
    {
        return $this->range("o.status IN ('cancelled','refunded')", 'o.created_at');
    }

    private function range(string $condition, string $date): array
    {
        return [
            "{$condition} AND {$date}>=:from AND {$date}<:until" . ($this->channel ? ' AND o.channel=:channel' : ''),
            ['from' => $this->from->format('Y-m-d'), 'until' => $this->to->modify('+1 day')->format('Y-m-d')] + ($this->channel ? ['channel' => $this->channel] : []),
        ];
    }
}
