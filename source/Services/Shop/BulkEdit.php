<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Alteração de vários produtos de uma vez.
 *
 * Uma alteração é uma lista com o antes e o depois de cada campo. A mesma lista
 * serve para a conferência na tela, para aplicar e para desfazer.
 */
final class BulkEdit
{
    public const ACTIONS = [
        'price' => 'Mudar preço', 'sale' => 'Colocar em promoção', 'sale_end' => 'Encerrar promoção', 'stock' => 'Mudar estoque',
        'status' => 'Mudar situação', 'category_add' => 'Colocar numa categoria', 'category_remove' => 'Tirar de uma categoria',
    ];
    public const STATUS = ['active' => 'À venda', 'draft' => 'Rascunho', 'archived' => 'Arquivado', 'set' => 'À venda só no conjunto'];
    public const ROUNDING = ['' => 'Não arredondar', '90' => 'Terminar em ,90', '99' => 'Terminar em ,99', '00' => 'Terminar em ,00'];
    public const LIMIT = 3000;

    /**
     * @param array{q?:string,category?:int,brand?:string,status?:string,min?:?int,max?:?int} $filters
     * @return list<object> variações encontradas, em ordem de produto
     */
    public static function select(array $filters, bool $lock = false): array
    {
        $where = ['v.active=1'];
        $params = [];
        if (($filters['q'] ?? '') !== '') {
            $where[] = '(p.name LIKE :q OR v.sku LIKE :q OR v.gtin LIKE :q)';
            $params['q'] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        }
        if (!empty($filters['category'])) {
            $where[] = 'EXISTS (SELECT 1 FROM shop_product_categories pc WHERE pc.product_id=p.id AND pc.category_id IN (' . implode(',', Catalog::branch((int)$filters['category'])) . '))';
        }
        foreach (['brand' => 'p.brand', 'status' => 'p.status'] as $key => $column) {
            if (($filters[$key] ?? '') !== '') {
                $where[] = "{$column}=:{$key}";
                $params[$key] = $filters[$key];
            }
        }
        foreach (['min' => '>=', 'max' => '<='] as $key => $sign) {
            if (isset($filters[$key])) {
                $where[] = "v.price{$sign}:{$key}";
                $params[$key] = Money::decimal($filters[$key]);
            }
        }
        $rows = Db::all(
            'SELECT v.id, v.product_id, v.sku, v.options_json, v.price, v.compare_at, v.cost, v.stock, v.reserved, p.name, p.status FROM shop_variants v JOIN shop_products p ON p.id=v.product_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY p.name, p.id, v.position, v.id LIMIT ' . (self::LIMIT + 1) . ($lock ? ' FOR UPDATE' : ''),
            $params
        );
        if (count($rows) > self::LIMIT) {
            throw new ShopException('São mais de ' . number_format(self::LIMIT, 0, ',', '.') . ' variações. Use os filtros para mudar por partes.');
        }
        return $rows;
    }

    /**
     * Calcula o que muda, sem gravar nada. Quem já está como pedido fica de fora.
     *
     * @param array<string,mixed> $action campos da regra, com "action" sendo uma chave de ACTIONS
     * @return list<array{type:string,id:int,name:string,detail:string,set:array<string,array{0:?string,1:?string}>}>
     */
    public static function plan(array $rows, array $action): array
    {
        return match ($action['action'] ?? '') {
            'price', 'sale', 'sale_end', 'stock' => self::planVariants($rows, $action),
            'status', 'category_add', 'category_remove' => self::planProducts($rows, $action),
            default => throw new ShopException('Escolha o que mudar.'),
        };
    }

    private static function planVariants(array $rows, array $action): array
    {
        $compute = match ($action['action']) {
            'price' => self::price($action),
            'sale' => self::sale($action),
            'sale_end' => static fn(object $v): array => Money::cents($v->compare_at) > Money::cents($v->price) ? ['price' => $v->compare_at, 'compare_at' => null] : [],
            'stock' => self::stock($action),
        };
        $changes = [];
        foreach ($rows as $row) {
            $set = [];
            foreach ($compute($row) as $field => $value) {
                if (self::differs($field, $row->$field, $value)) {
                    $set[$field] = [self::text($row->$field), self::text($value)];
                }
            }
            if ($set) {
                $changes[] = ['type' => 'variant', 'id' => (int)$row->id, 'name' => $row->name, 'detail' => implode(' · ', array_filter([Catalog::optionsLabel($row->options_json), $row->sku])), 'set' => $set];
            }
        }
        return $changes;
    }

    private static function price(array $action): callable
    {
        $amount = Money::parse($action['amount'] ?? null);
        if (!$amount || $amount < 0) {
            throw new ShopException('Informe quanto o preço muda.');
        }
        $percent = ($action['unit'] ?? 'percent') === 'percent';
        $down = ($action['direction'] ?? 'up') === 'down';
        if ($percent && $down && $amount >= 10000) {
            throw new ShopException('O desconto precisa ser menor que 100%.');
        }
        $fromCost = ($action['base'] ?? 'price') === 'cost';
        $rounding = (string)($action['rounding'] ?? '');
        return static function (object $v) use ($amount, $percent, $down, $fromCost, $rounding): array {
            $base = Money::cents($fromCost ? $v->cost : $v->price);
            if (!$base) {
                return [];
            }
            $step = $percent ? Money::percent($base, $amount / 100) : $amount;
            $price = self::round($base + ($down ? -$step : $step), $rounding);
            if ($price <= 0) {
                throw new ShopException("O preço de {$v->name} ficaria zerado. Mude o valor ou filtre por faixa de preço.");
            }
            // O preço antigo riscado só faz sentido enquanto for maior que o novo.
            return ['price' => Money::decimal($price)] + (Money::cents($v->compare_at) && Money::cents($v->compare_at) <= $price ? ['compare_at' => null] : []);
        };
    }

    /** O desconto parte do preço cheio: repetir a promoção não desconta duas vezes. */
    private static function sale(array $action): callable
    {
        $amount = Money::parse($action['amount'] ?? null);
        if (!$amount || $amount <= 0 || $amount >= 10000) {
            throw new ShopException('Informe um desconto maior que 0 e menor que 100%.');
        }
        $rounding = (string)($action['rounding'] ?? '');
        return static function (object $v) use ($amount, $rounding): array {
            $full = max(Money::cents($v->price), Money::cents($v->compare_at));
            $price = self::round($full - Money::percent($full, $amount / 100), $rounding);
            return $price > 0 && $price < $full ? ['price' => Money::decimal($price), 'compare_at' => Money::decimal($full)] : [];
        };
    }

    private static function stock(array $action): callable
    {
        $typed = trim((string)($action['quantity'] ?? ''));
        if (!ctype_digit($typed) || (int)$typed > 1000000) {
            throw new ShopException('Informe a quantidade em estoque, só com números.');
        }
        $quantity = (int)$typed;
        $mode = $action['mode'] ?? 'set';
        return static fn(object $v): array => ['stock' => (string)match ($mode) {
            'add' => (int)$v->stock + $quantity,
            'remove' => max(0, (int)$v->stock - $quantity),
            default => $quantity,
        }];
    }

    private static function planProducts(array $rows, array $action): array
    {
        $products = [];
        foreach ($rows as $row) {
            $products[(int)$row->product_id] = $row;
        }
        if (!$products) {
            return [];
        }
        if ($action['action'] === 'status') {
            $status = (string)($action['status_to'] ?? '');
            if (!isset(self::STATUS[$status]) || $status === 'set') { // a peça entra num conjunto pelo cadastro dele
                throw new ShopException('Escolha a nova situação.');
            }
            $products = array_filter($products, static fn(object $p): bool => $p->status !== $status);
            if ($status !== 'archived') {
                PlanLimits::products(count(array_filter($products, static fn(object $p): bool => $p->status === 'archived')));
            }
            return array_map(static fn(object $p): array => self::product($p, 'status', $p->status, $status), array_values($products));
        }
        $category = Db::one('SELECT id, name FROM shop_categories WHERE id=:id', ['id' => (int)($action['category_to'] ?? 0)]);
        if (!$category) {
            throw new ShopException('Escolha a categoria.');
        }
        $inside = array_fill_keys(array_map(static fn(object $r): int => (int)$r->product_id, Db::all('SELECT product_id FROM shop_product_categories WHERE category_id=:c', ['c' => $category->id])), true);
        $add = $action['action'] === 'category_add';
        $products = array_filter($products, static fn(object $p): bool => isset($inside[(int)$p->product_id]) !== $add);
        return array_map(static fn(object $p): array => self::product($p, "category:{$category->id}", $add ? '0' : '1', $add ? '1' : '0'), array_values($products));
    }

    private static function product(object $row, string $field, string $before, string $after): array
    {
        return ['type' => 'product', 'id' => (int)$row->product_id, 'name' => $row->name, 'detail' => '', 'set' => [$field => [$before, $after]]];
    }

    /** Identifica a conferência que a pessoa viu, para não aplicar outra coisa se algo mudou no meio. */
    public static function fingerprint(array $changes): string
    {
        return hash('sha256', json_encode($changes, JSON_THROW_ON_ERROR));
    }

    /** @param list<string> $skip itens que a pessoa desmarcou, como "variant:12" */
    public static function apply(array $filters, array $action, array $skip, string $seen, ?int $userId): int
    {
        return Db::transaction(static function () use ($filters, $action, $skip, $seen, $userId): int {
            $changes = self::plan(self::select($filters, true), $action);
            if (!hash_equals(self::fingerprint($changes), $seen)) {
                throw new ShopException('Algum produto mudou depois da conferência. Confira de novo antes de aplicar.');
            }
            $changes = array_values(array_filter($changes, static fn(array $c): bool => !in_array("{$c['type']}:{$c['id']}", $skip, true)));
            return self::save($changes, self::describe($action), $userId);
        });
    }

    /**
     * Grava os campos editados direto na lista. Só entra o que a pessoa mudou.
     *
     * @param array<int|string,array<string,mixed>> $rows variação => valores digitados e valores que estavam na tela
     */
    public static function saveGrid(array $rows, ?int $userId): int
    {
        $ids = array_filter(array_map('intval', array_keys($rows)));
        if (!$ids) {
            throw new ShopException('Nada para salvar.');
        }
        return Db::transaction(static function () use ($rows, $ids, $userId): int {
            $found = Db::all('SELECT v.*, p.name FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.id IN (' . implode(',', $ids) . ') ORDER BY v.id FOR UPDATE');
            $changes = [];
            foreach ($found as $row) {
                $typed = (array)$rows[$row->id];
                $set = [];
                foreach (['price', 'compare_at', 'cost', 'stock'] as $field) {
                    $new = trim((string)($typed[$field] ?? ''));
                    if (!isset($typed[$field]) || $new === trim((string)($typed["{$field}_was"] ?? ''))) {
                        continue;
                    }
                    $label = "{$row->name} ({$row->sku})";
                    if ($field === 'stock') {
                        $value = ctype_digit($new) && (int)$new <= 1000000 ? $new : throw new ShopException("O estoque de {$label} precisa ser um número inteiro.");
                    } else {
                        $cents = $new === '' && $field !== 'price' ? null : Money::parse($new);
                        if (($cents === null && $new !== '') || ($field === 'price' && !$cents) || $cents < 0) {
                            throw new ShopException("Confira os valores de {$label}.");
                        }
                        $value = $cents ? Money::decimal($cents) : null;
                    }
                    if (self::differs($field, $row->$field, $value)) {
                        $set[$field] = [self::text($row->$field), self::text($value)];
                    }
                }
                $price = Money::cents($set['price'][1] ?? $row->price);
                $compare = Money::cents(array_key_exists('compare_at', $set) ? $set['compare_at'][1] : $row->compare_at);
                if ($set && $compare && $compare <= $price) {
                    if (isset($set['compare_at'])) {
                        throw new ShopException("Em {$row->name} ({$row->sku}), o preço antigo precisa ser maior que o atual.");
                    }
                    $set['compare_at'] = [self::text($row->compare_at), null];
                }
                if ($set) {
                    $changes[] = ['type' => 'variant', 'id' => (int)$row->id, 'name' => $row->name, 'detail' => $row->sku, 'set' => $set];
                }
            }
            return self::save($changes, 'Edição na lista', $userId);
        });
    }

    private static function save(array $changes, string $label, ?int $userId): int
    {
        if (!$changes) {
            throw new ShopException('Nada mudou, então nada foi salvo.');
        }
        foreach ($changes as $change) {
            foreach ($change['set'] as $field => [, $after]) {
                self::write($change['type'], $change['id'], $field, $after, $userId);
            }
        }
        Db::insert('shop_batches', ['label' => mb_substr($label, 0, 255), 'items' => count($changes), 'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'user_id' => $userId]);
        return count($changes);
    }

    /**
     * Volta os valores de antes. O que alguém mudou depois do lote fica como está,
     * e o estoque volta pela diferença, para não apagar as vendas do intervalo.
     *
     * @return array{done:int,kept:int}
     */
    public static function undo(int $batchId, ?int $userId): array
    {
        return Db::transaction(static function () use ($batchId, $userId): array {
            $batch = Db::one('SELECT * FROM shop_batches WHERE id=:id FOR UPDATE', ['id' => $batchId]);
            if (!$batch || $batch->undone_at) {
                throw new ShopException('Esta alteração já foi desfeita.');
            }
            $result = ['done' => 0, 'kept' => 0];
            $changes = json_decode($batch->changes, true, 16, JSON_THROW_ON_ERROR);
            PlanLimits::products(count(array_filter($changes, static fn(array $c): bool => ($c['set']['status'][1] ?? '') === 'archived' && self::read($c['type'], $c['id'], 'status') === 'archived')));
            foreach ($changes as $change) {
                $changed = false;
                foreach ($change['set'] as $field => [$before, $after]) {
                    $current = self::read($change['type'], $change['id'], $field);
                    if ($current === false) {
                        continue;
                    }
                    if ($field === 'stock') {
                        self::write($change['type'], $change['id'], $field, (string)max(0, (int)$current + (int)$before - (int)$after), $userId);
                        $changed = true;
                    } elseif (!self::differs($field, $current, $after)) {
                        self::write($change['type'], $change['id'], $field, $before, $userId);
                        $changed = true;
                    }
                }
                $result[$changed ? 'done' : 'kept']++;
            }
            Db::update('shop_batches', $batchId, ['undone_at' => date('Y-m-d H:i:s')]);
            return $result;
        });
    }

    /** @return list<object> */
    public static function history(int $limit = 15): array
    {
        return Db::all("SELECT b.id, b.label, b.items, b.created_at, b.undone_at, CONCAT(u.first_name,' ',u.last_name) author FROM shop_batches b LEFT JOIN users u ON u.id=b.user_id ORDER BY b.id DESC LIMIT " . $limit);
    }

    /** Valor de um campo como aparece na conferência. */
    public static function show(string $field, ?string $value): string
    {
        return match (true) {
            $field === 'status' => self::STATUS[$value] ?? '',
            $field === 'stock' => (string)(int)$value,
            str_starts_with($field, 'category:') => $value === '1' ? 'Na categoria' : 'Fora',
            default => $value === null ? 'sem' : Money::format(Money::cents($value)),
        };
    }

    public static function describe(array $action): string
    {
        $ending = ($action['rounding'] ?? '') !== '' ? ', terminando em ,' . $action['rounding'] : '';
        return match ($action['action'] ?? '') {
            'price' => 'Preço ' . (($action['direction'] ?? 'up') === 'down' ? '-' : '+') . self::amount($action) . (($action['base'] ?? '') === 'cost' ? ' sobre o custo' : '') . $ending,
            'sale' => 'Promoção de ' . self::amount(['unit' => 'percent'] + $action) . $ending,
            'stock' => ['add' => 'Estoque +', 'remove' => 'Estoque -'][$action['mode'] ?? ''] ?? 'Estoque igual a ',
            'status' => 'Situação: ' . (self::STATUS[$action['status_to'] ?? ''] ?? ''),
            'category_add', 'category_remove' => self::ACTIONS[$action['action']] . ': ' . Db::value('SELECT name FROM shop_categories WHERE id=:id', ['id' => (int)($action['category_to'] ?? 0)]),
            default => self::ACTIONS[$action['action'] ?? ''] ?? '',
        } . (($action['action'] ?? '') === 'stock' ? (int)$action['quantity'] : '');
    }

    private static function amount(array $action): string
    {
        $cents = Money::parse($action['amount'] ?? null) ?? 0;
        return ($action['unit'] ?? 'percent') === 'percent' ? Promotions::percentLabel($cents / 100) : Money::format($cents);
    }

    /** O valor mais próximo com o final pedido. */
    public static function round(int $cents, string $ending): int
    {
        if (!isset(self::ROUNDING[$ending]) || $ending === '') {
            return $cents;
        }
        $rounded = (int)round(($cents - (int)$ending) / 100) * 100 + (int)$ending;
        return $rounded > 0 ? $rounded : $cents;
    }

    private static function text(mixed $value): ?string
    {
        return $value === null ? null : (string)$value;
    }

    private static function differs(string $field, mixed $before, mixed $after): bool
    {
        return in_array($field, ['price', 'compare_at', 'cost'], true) ? Money::cents($before) !== Money::cents($after) : (string)$before !== (string)$after;
    }

    /** @return string|null|false false quando o item não existe mais */
    private static function read(string $type, int $id, string $field): string|null|false
    {
        if (str_starts_with($field, 'category:')) {
            $category = (int)substr($field, 9);
            if (!Db::value('SELECT 1 FROM shop_products p JOIN shop_categories c ON c.id=:c WHERE p.id=:p', ['c' => $category, 'p' => $id])) {
                return false;
            }
            return Db::value('SELECT 1 FROM shop_product_categories WHERE product_id=:p AND category_id=:c', ['p' => $id, 'c' => $category]) ? '1' : '0';
        }
        $row = Db::one("SELECT {$field} value FROM " . ($type === 'product' ? 'shop_products' : 'shop_variants') . ' WHERE id=:id FOR UPDATE', ['id' => $id]);
        return $row ? self::text($row->value) : false;
    }

    /** O nome do campo vem de plan() e do histórico gravado por ele, nunca da requisição. */
    private static function write(string $type, int $id, string $field, ?string $value, ?int $userId): void
    {
        if ($field === 'stock') {
            Stock::adjust($id, (int)$value, $userId);
        } elseif (str_starts_with($field, 'category:')) {
            $sql = $value === '1' ? 'INSERT IGNORE INTO shop_product_categories (product_id, category_id) VALUES (:p, :c)' : 'DELETE FROM shop_product_categories WHERE product_id=:p AND category_id=:c';
            Db::run($sql, ['p' => $id, 'c' => (int)substr($field, 9)]);
        } else {
            Db::update($type === 'product' ? 'shop_products' : 'shop_variants', $id, [$field => $value]);
            // Produto que sai de venda também sai dos marketplaces, e o contrário.
            foreach ($field === 'status' ? Db::all('SELECT id FROM shop_variants WHERE product_id=:p', ['p' => $id]) : [] as $variant) {
                Jobs::push('channel.sync', ['variant_id' => (int)$variant->id], "channel.sync:{$variant->id}");
            }
        }
    }
}
