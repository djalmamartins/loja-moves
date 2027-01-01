<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Peças escolhidas à mão para uma página: um produto (/produto/nome) ou um modelo completo (/kit/nome).
 *
 * Com ?opcao=Lilás, a peça vem nessa cor: a foto, o preço, o estoque e a compra. Quem não está à venda fica de
 * fora e volta sozinho quando for publicado, então dá para escolher uma peça que ainda é rascunho.
 */
final class Picks
{
    /** @return ?array{kind:string,slug:string,option:string} */
    public static function read(string $link): ?array
    {
        if (!preg_match('~^/(produto|kit)/([a-z0-9-]+)(?:\?([^#]*))?$~', $link, $part)) {
            return null;
        }
        parse_str($part[3] ?? '', $query);
        return ['kind' => $part[1], 'slug' => $part[2], 'option' => is_string($query['opcao'] ?? null) ? $query['opcao'] : ''];
    }

    /** O endereço de uma peça já na cor. */
    public static function link(string $kind, string $slug, string $option = ''): string
    {
        return "/{$kind}/{$slug}" . ($option !== '' ? '?opcao=' . rawurlencode($option) : '');
    }

    /** O que dá para escolher no painel, com uma linha por cor. @return array<string,string> endereço => nome */
    public static function choices(): array
    {
        $list = [];
        $add = static function (string $kind, string $slug, string $name, array $values, bool $draft) use (&$list): void {
            $after = $draft ? ' (rascunho)' : '';
            if (count($values) < 2) {
                $list[self::link($kind, $slug)] = $name . $after;
            }
            foreach (count($values) > 1 ? $values : [] as $value) {
                $list[self::link($kind, $slug, $value)] = "{$name}, {$value}{$after}";
            }
        };
        // As cores de um conjunto são as que têm foto própria; as de um produto, as que as fotos dele marcam.
        $photos = static function (string $table, string $key): array {
            $values = [];
            foreach (Db::all("SELECT DISTINCT {$key} owner, option_value FROM {$table} WHERE option_value IS NOT NULL AND option_value<>'' ORDER BY option_value") as $row) {
                $values[(int)$row->owner][] = (string)$row->option_value;
            }
            return $values;
        };
        $colors = $photos('shop_bundle_images', 'bundle_id');
        foreach (Db::all("SELECT b.id, b.name, b.slug, EXISTS (SELECT 1 FROM shop_bundle_items i JOIN shop_products p ON p.id=i.product_id AND p.status NOT IN ('active','set') WHERE i.bundle_id=b.id) draft FROM shop_bundles b WHERE b.active=1 AND b.whole=1 ORDER BY b.name LIMIT 400") as $kit) {
            $add('kit', $kit->slug, $kit->name, $colors[(int)$kit->id] ?? [], (bool)$kit->draft);
        }
        $colors = $photos('shop_product_images', 'product_id');
        foreach (Db::all("SELECT id, name, slug, status FROM shop_products WHERE status IN ('active','draft') ORDER BY name LIMIT 800") as $product) {
            $add('produto', $product->slug, $product->name, $colors[(int)$product->id] ?? [], $product->status === 'draft');
        }
        return $list;
    }

    /** @param list<string> $links @return list<object> cartões na ordem pedida, com os esgotados no fim */
    public static function cards(array $links): array
    {
        $cards = array_values(array_filter(array_map(self::card(...), $links)));
        return [...array_filter($cards, static fn(object $c): bool => (bool)$c->available), ...array_filter($cards, static fn(object $c): bool => !$c->available)];
    }

    /** O cartão da vitrine, na cor do endereço. Null quando a peça não está na loja. */
    public static function card(string $link): ?object
    {
        $pick = self::read($link);
        if (!$pick) {
            return null;
        }
        if ($pick['kind'] === 'kit') {
            $kit = Layouts::quotes() ? null : Bundles::find($pick['slug']);
            if (!$kit || !$kit->whole) {
                return null;
            }
            if (in_array($pick['option'], $kit->values, true)) {
                $kit->open = $pick['option'];
                $kit->out = in_array($pick['option'], $kit->sold, true);
                $kit->full = array_sum(array_map(static fn(object $p): int => Money::cents(Bundles::first($p, $kit->match_option, $kit->open)->price), $kit->products));
                $kit->price = $kit->full - Money::percent($kit->full, $kit->percent);
            } else {
                $pick['option'] = '';
            }
            $card = Bundles::card($kit);
            $card->href = self::link('kit', $kit->slug, $pick['option']);
            return $card;
        }
        $product = Catalog::product($pick['slug']);
        $card = $product && $product->variants ? Catalog::listing(['ids' => [(int)$product->id]], 'novidades', 1)['items'][0] ?? null : null;
        if (!$card) {
            return null;
        }
        $mine = self::inOption($product->variants, $pick['option']);
        if ($pick['option'] === '' || !$mine) {
            $card->href = self::link('produto', $card->slug);
            return $card;
        }
        $prices = array_map(static fn(object $v): int => Money::cents($v->price), $mine);
        $photos = array_column(array_filter($product->images, static fn(object $i): bool => (string)$i->option_value === $pick['option']), 'path');
        $card->href = self::link('produto', $card->slug, $pick['option']);
        $card->image = $photos[0] ?? $card->image;
        $card->image_hover = $photos ? $photos[1] ?? null : $card->image_hover;
        $card->available = (int)(bool)array_filter($mine, static fn(object $v): bool => $v->available > 0);
        $card->price_min = Money::decimal(min($prices));
        $card->price_max = Money::decimal(max($prices));
        $card->compare_at = $mine[0]->compare_at;
        return $card;
    }

    /** A peça está sendo preparada: é um rascunho, ou um conjunto com uma parte em rascunho. */
    public static function soon(string $link): bool
    {
        $pick = self::read($link);
        return $pick !== null && (bool)Db::value($pick['kind'] === 'kit'
            ? "SELECT 1 FROM shop_bundles b JOIN shop_bundle_items i ON i.bundle_id=b.id JOIN shop_products p ON p.id=i.product_id WHERE b.slug=:s AND b.active=1 AND p.status='draft' LIMIT 1"
            : "SELECT 1 FROM shop_products WHERE slug=:s AND status='draft' LIMIT 1", ['s' => $pick['slug']]);
    }

    /** @return list<object> variações que têm o valor em qualquer uma das opções */
    private static function inOption(array $variants, string $value): array
    {
        return $value === '' ? [] : array_values(array_filter($variants, static fn(object $v): bool => in_array($value, array_map('strval', (array)$v->options), true)));
    }

    /** A compra sem sair da página só existe onde a loja vende pelo carrinho e mostra preço. */
    public static function sells(): bool
    {
        return Layouts::sale() === 'cart' && !Wholesale::hidden();
    }

    /**
     * O que a compra rápida precisa: o que já está decidido, o que falta escolher em cada peça e para onde mandar.
     *
     * @return ?array null quando a peça não está à venda agora
     */
    public static function sheet(string $link): ?array
    {
        $pick = self::read($link);
        $card = $pick && self::sells() ? self::card($link) : null;
        if (!$card || !$card->available) {
            return null;
        }
        $base = ['name' => $card->name, 'url' => url($card->href), 'image' => $card->image ? image($card->image, 300) : ''];
        if ($pick['kind'] === 'kit') {
            $kit = Bundles::find($pick['slug']);
            $fixed = in_array($pick['option'], $kit->values, true) ? $pick['option'] : '';
            $asks = $fixed === '' && count($kit->values) > 1;
            return $base + [
                'action' => url('/carrinho/kit'), 'hidden' => ['kit' => (int)$kit->id], 'percent' => (float)$kit->percent, 'note' => $fixed !== '' ? "{$kit->match_option}: {$fixed}" : '',
                'match' => $asks ? ['name' => $kit->match_option, 'values' => array_values(array_diff($kit->values, $kit->sold))] : null,
                'pieces' => array_map(static fn(object $p): array => ['label' => $p->label, 'input' => "variants[{$p->id}]"] + self::piece($p->variants, $fixed === '' ? '' : $kit->match_option, $fixed, $asks ? $kit->match_option : ''), $kit->products),
            ];
        }
        $product = Catalog::product($pick['slug']);
        $mine = self::inOption($product->variants, $pick['option']);
        $name = $mine ? (string)array_search($pick['option'], array_map('strval', (array)$mine[0]->options), true) : '';
        return $base + [
            'action' => url('/carrinho/adicionar'), 'hidden' => ['quantity' => max(1, (int)$product->min_quantity)], 'percent' => 0.0, 'note' => $name !== '' ? "{$name}: {$pick['option']}" : '', 'match' => null,
            'pieces' => [['label' => '', 'input' => 'variant_id'] + self::piece($product->variants, $name, $pick['option'], '')],
        ];
    }

    /** @return array{choices:list<array>,variants:list<array>} sem a opção já decidida nem a que se pergunta uma vez para todas as peças */
    private static function piece(array $variants, string $fixed, string $value, string $shared): array
    {
        $choices = $rows = [];
        foreach ($variants as $variant) {
            $options = array_map('strval', (array)$variant->options);
            if ($fixed !== '' && isset($options[$fixed]) && $options[$fixed] !== $value) {
                continue;
            }
            unset($options[$fixed]);
            $rows[] = (object)['id' => (int)$variant->id, 'options' => (object)$options, 'cents' => Money::cents($variant->price), 'available' => $variant->available];
            foreach ($options as $name => $one) {
                if ($name !== $shared) {
                    $choices[$name][$one] = $one;
                }
            }
        }
        foreach ($choices as $name => $values) {
            $choices[$name] = Catalog::sortOptions((string)$name, array_values($values));
        }
        $choices = ProductPage::offered($choices, $rows);
        return ['choices' => array_map(static fn(string|int $name, array $values): array => ['name' => (string)$name, 'values' => $values], array_keys($choices), $choices), 'variants' => array_map(static fn(object $row): array => (array)$row, $rows)];
    }

    /**
     * Arruma as fotos em fileiras que fecham a largura, sem buraco no fim. Uma foto deitada vale por duas em pé.
     *
     * @param list<array> $items com image
     * @return list<list<array>> cada item ganha wide
     */
    public static function rows(array $items): array
    {
        $left = [];
        foreach ($items as $item) {
            $size = Site::size($item['image']);
            $left[] = $item + ['wide' => $size !== null && $size[0] > $size[1] * 1.15];
        }
        $units = array_sum(array_map(static fn(array $i): int => $i['wide'] ? 2 : 1, $left));
        $rows = [];
        while ($left) {
            // Quatro por fileira; três quando é o que evita uma última fileira quase vazia.
            $room = $units <= 4 ? $units : ($units % 4 === 0 ? 4 : 3);
            $row = [];
            while ($left && $room > 0) {
                // A próxima que cabe no que sobrou: uma deitada não entra onde só cabe uma em pé.
                $key = array_key_first(array_filter($left, static fn(array $i): bool => ($i['wide'] ? 2 : 1) <= $room)) ?? array_key_first($left);
                $row[] = $left[$key];
                $room -= $left[$key]['wide'] ? 2 : 1;
                $units -= $left[$key]['wide'] ? 2 : 1;
                unset($left[$key]);
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
