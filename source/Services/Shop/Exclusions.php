<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * O que a loja deixou fora das promoções, numa fonte só.
 *
 * Um produto fica fora quando ele ou qualquer categoria dele está marcada. A marca de uma categoria vale para as
 * que ficam dentro dela. Fora quer dizer: não recebe desconto, cupom, conjunto nem cashback, e o valor dele não conta
 * para atingir meta nenhuma. O preço riscado do próprio cadastro continua valendo.
 */
final class Exclusions
{
    /** Também tira o desconto no Pix, que normalmente vale para todos por ser do meio de pagamento. */
    public const PIX = 'payment.pix.promo_only.enabled';

    /** @var null|array<int,true> só para as telas da vitrine, que perguntam uma vez por cartão */
    private static ?array $shown = null;

    /** @return array<int,true> produtos fora das promoções */
    public static function products(): array
    {
        $ids = array_column(Db::all('SELECT id FROM shop_products WHERE no_promo=1'), 'id');
        $categories = [];
        foreach (Db::all('SELECT id FROM shop_categories WHERE no_promo=1') as $category) {
            array_push($categories, ...Catalog::branch((int)$category->id));
        }
        if ($categories) {
            array_push($ids, ...array_column(Db::all('SELECT DISTINCT product_id FROM shop_product_categories WHERE category_id IN (' . implode(',', array_unique($categories)) . ')'), 'product_id'));
        }
        return array_fill_keys(array_map('intval', $ids), true);
    }

    public static function has(int $productId): bool
    {
        return isset(self::products()[$productId]);
    }

    /** @param list<object> $items itens de Cart::items() @return list<object> os que participam das promoções */
    public static function open(array $items): array
    {
        return array_values(array_filter($items, static fn(object $item): bool => $item->promo ?? true));
    }

    /** O desconto no Pix vale para estes produtos? O número negativo é o de um conjunto, como em Bundles::card(). */
    public static function pix(int ...$ids): bool
    {
        if (!$ids || !Store::enabled(self::PIX)) {
            return true;
        }
        if (self::$shown === null) {
            self::$shown = self::products();
            foreach (self::$shown ? Db::all('SELECT DISTINCT bundle_id FROM shop_bundle_items WHERE product_id IN (' . implode(',', array_keys(self::$shown)) . ')') : [] as $row) {
                self::$shown[-(int)$row->bundle_id] = true;
            }
        }
        return !array_intersect_key(array_flip($ids), self::$shown);
    }

    public static function forget(): void
    {
        self::$shown = null;
    }
}
