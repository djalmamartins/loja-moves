<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Filtros da lista de pedidos, iguais na tela e na planilha. */
final class OrderSearch
{
    public const PAYMENTS = ['pix' => 'Pix', 'vale' => 'Vale', 'card' => 'Cartão ou boleto', 'cash' => 'Dinheiro', 'terminal' => 'Maquininha', 'transfer' => 'Transferência', 'other' => 'Outro meio, por fora', 'manual' => 'Confirmado no painel', 'demo' => 'Demonstração'];

    /** Pagamento que vale para o pedido: o aprovado ou devolvido; sem ele, a última tentativa. */
    public const PAYMENT = "COALESCE((SELECT method FROM shop_payments y WHERE y.order_id=o.id ORDER BY (y.status IN ('approved','refunded')) DESC, y.id DESC LIMIT 1), IF(o.voucher_products+o.voucher_shipping>0,'vale',NULL))";

    /** @return array<string,string> só os filtros conhecidos e válidos */
    public static function clean(array $input): array
    {
        $text = static fn(string $key, int $limit = 80): string => is_string($input[$key] ?? null) ? mb_substr(trim($input[$key]), 0, $limit) : '';
        $filters = ['q' => $text('q'), 'produto' => $text('produto'), 'cupom' => Coupons::normalize($text('cupom', 40)), 'envio' => $text('envio', 160), 'cidade' => $text('cidade')];
        $filters['status'] = isset(Orders::LABELS[$text('status')]) ? $text('status') : '';
        $filters['canal'] = isset(Channels::LABELS[$text('canal')]) ? $text('canal') : '';
        $filters['pagamento'] = isset(self::PAYMENTS[$text('pagamento')]) ? $text('pagamento') : '';
        $filters['uf'] = preg_match('/^[A-Z]{2}$/', $text('uf')) ? $text('uf') : '';
        foreach (['de', 'ate'] as $key) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $text($key));
            $filters[$key] = $date && $date->format('Y-m-d') === $text($key) ? $text($key) : '';
        }
        return array_filter($filters, static fn(string $value): bool => $value !== '');
    }

    /** @return array{0:string,1:array<string,string>} condição sobre a tabela shop_orders com o apelido "o" */
    public static function where(array $filters): array
    {
        $like = static fn(string $value): string => '%' . addcslashes($value, '%_\\') . '%';
        $rules = [
            'q' => ['(o.number LIKE :q OR o.customer_name LIKE :q OR o.customer_email LIKE :q OR o.tracking_code LIKE :q OR o.external_id LIKE :q)', $like],
            'produto' => ['EXISTS (SELECT 1 FROM shop_order_items i WHERE i.order_id=o.id AND (i.name LIKE :produto OR i.sku LIKE :produto))', $like],
            'cidade' => ['o.ship_city LIKE :cidade', $like],
            'status' => ['o.status=:status', null], 'canal' => ['o.channel=:canal', null], 'uf' => ['o.ship_state=:uf', null], 'cupom' => ['o.coupon_code=:cupom', null],
            'envio' => ['o.shipping_label=:envio', null], 'pagamento' => [self::PAYMENT . '=:pagamento', null],
            'de' => ['o.created_at>=:de', null], 'ate' => ['o.created_at<DATE_ADD(:ate, INTERVAL 1 DAY)', null],
        ];
        $where = ['1=1'];
        $params = [];
        foreach ($filters as $key => $value) {
            [$sql, $prepare] = $rules[$key];
            $where[] = $sql;
            $params[$key] = $prepare ? $prepare($value) : $value;
        }
        return [implode(' AND ', $where), $params];
    }

    /** @return \Generator<list<string>> linhas da planilha; uma por pedido ou uma por item */
    public static function export(array $filters, bool $byItem): \Generator
    {
        [$where, $params] = self::where($filters);
        $money = static fn(mixed $value): string => str_replace('.', ',', Money::decimal(Money::cents($value)));
        yield array_merge(
            ['Pedido', 'Data', 'Situação', 'Canal', 'Cliente', 'E-mail', 'CPF ou CNPJ', 'Telefone', 'Cidade', 'UF', 'CEP', 'Pagamento', 'Entrega', 'Rastreio', 'Cupom'],
            $byItem ? ['SKU', 'Produto', 'Opção', 'Quantidade', 'Preço', 'Total do item'] : ['Itens', 'Produtos', 'Desconto', 'Frete', 'Total', 'Pago em']
        );
        for ($last = PHP_INT_MAX; ;) {
            // Em blocos, para uma loja com muitos pedidos não carregar tudo na memória.
            $orders = Db::all('SELECT o.*, ' . self::PAYMENT . " payment, (SELECT COALESCE(SUM(quantity),0) FROM shop_order_items i WHERE i.order_id=o.id) pieces FROM shop_orders o WHERE {$where} AND o.id<:last ORDER BY o.id DESC LIMIT 500", $params + ['last' => $last]);
            if (!$orders) {
                return;
            }
            $items = [];
            if ($byItem) {
                foreach (Db::all('SELECT * FROM shop_order_items WHERE order_id IN (' . implode(',', array_map(static fn(object $o): int => (int)$o->id, $orders)) . ') ORDER BY id') as $item) {
                    $items[(int)$item->order_id][] = $item;
                }
            }
            foreach ($orders as $o) {
                $last = (int)$o->id;
                $base = [
                    $o->number, date('d/m/Y H:i', strtotime($o->created_at)), Orders::LABELS[$o->status], Channels::LABELS[$o->channel] ?? $o->channel, $o->customer_name, $o->customer_email, $o->customer_document, $o->customer_phone,
                    $o->ship_city, $o->ship_state, $o->ship_zipcode, self::PAYMENTS[$o->payment] ?? (string)$o->payment, $o->shipping_label, $o->tracking_code, $o->coupon_code,
                ];
                if (!$byItem) {
                    yield array_merge($base, [$o->pieces, $money($o->subtotal), $money($o->discount), $money($o->shipping), $money($o->total), $o->paid_at ? date('d/m/Y H:i', strtotime($o->paid_at)) : '']);
                }
                foreach ($items[$last] ?? [] as $item) {
                    yield array_merge($base, [$item->sku, $item->name, $item->options_label, $item->quantity, $money($item->unit_price), $money($item->total)]);
                }
            }
        }
    }
}
