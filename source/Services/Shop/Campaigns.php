<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Promoções com data e hora para começar e acabar.
 *
 * O preço cadastrado não muda. A vitrine e o carrinho leem as variações por
 * offers(), que devolve o preço da promoção enquanto ela está no ar. Assim ela
 * começa e termina na hora certa, mesmo com o trabalho em segundo plano parado.
 */
final class Campaigns
{
    public const SCOPES = ['all' => 'Loja toda', 'category' => 'Uma categoria', 'products' => 'Produtos escolhidos'];

    private const RUNNING = 'active=1 AND starts_at<=NOW() AND ends_at>NOW()';

    /**
     * Fonte das variações com o preço de agora, para usar no lugar de shop_variants em FROM ou JOIN.
     * O desconto parte do preço cheio e nunca deixa o produto mais caro do que já está.
     */
    public static function offers(): string
    {
        if (Wholesale::hidden()) {
            // Sem preço na origem, nenhuma tela, busca ou catálogo tem o que mostrar por engano.
            return '(SELECT ' . self::columns('0.00', 'NULL') . ' FROM shop_variants b)';
        }
        $source = self::retail();
        if (!Wholesale::active()) {
            return $source;
        }
        $percent = Money::decimal(Money::cents((string)Wholesale::percent()));
        $price = "COALESCE(b.wholesale_price, ROUND(l.price*(100-{$percent})/100,2))";
        return '(SELECT ' . self::columns("LEAST({$price}, b.price)", "IF({$price}<b.price, NULL, b.compare_at)") . " FROM {$source} b JOIN shop_variants l ON l.id=b.id)";
    }

    private static function columns(string $price, string $compare): string
    {
        return "b.id, b.product_id, b.sku, b.gtin, b.options_json, {$price} price, {$compare} compare_at, b.wholesale_price,
                b.cost, b.stock, b.reserved, b.weight_g, b.length_cm, b.width_cm, b.height_cm, b.active, b.position, b.created_at, b.updated_at";
    }

    private static function retail(): string
    {
        $groups = array_map(self::products(...), Db::all('SELECT * FROM shop_campaigns WHERE ' . self::RUNNING));
        if (!$groups) {
            return 'shop_variants';
        }
        $out = implode(',', array_keys(Exclusions::products()));
        $full = 'GREATEST(b.price, COALESCE(b.compare_at,0))';
        $sale = "ROUND({$full}*(100-o.percent)/100,2)";
        return '(SELECT ' . self::columns("IF({$sale}<b.price, {$sale}, b.price)", "IF({$sale}<b.price, {$full}, b.compare_at)") . "
                FROM shop_variants b LEFT JOIN (SELECT product_id, MAX(percent) percent FROM (" . implode(' UNION ALL ', $groups) . ') g' . ($out === '' ? '' : " WHERE product_id NOT IN ({$out})") . ' GROUP BY product_id) o ON o.product_id=b.product_id)';
    }

    /** Os valores vêm do banco e são convertidos em número antes de entrar no SQL. */
    private static function products(object $campaign): string
    {
        $percent = Money::decimal(Money::cents($campaign->percent));
        return match ($campaign->scope) {
            'all' => "SELECT id product_id, {$percent} percent FROM shop_products",
            'category' => "SELECT product_id, {$percent} percent FROM shop_product_categories WHERE category_id IN (" . implode(',', Catalog::branch((int)$campaign->category_id)) . ')',
            'products' => "SELECT product_id, {$percent} percent FROM shop_campaign_products WHERE campaign_id=" . (int)$campaign->id,
        };
    }

    /** Fim da promoção que define o preço deste produto agora. */
    public static function endsAt(int $productId): ?string
    {
        if (Wholesale::active() || Wholesale::hidden() || Exclusions::has($productId)) {
            return null;
        }
        $best = null;
        foreach (Db::all('SELECT * FROM shop_campaigns WHERE ' . self::RUNNING . ' ORDER BY percent DESC, ends_at DESC') as $campaign) {
            if (Db::value('SELECT 1 FROM (' . self::products($campaign) . ') g WHERE product_id=:p LIMIT 1', ['p' => $productId])) {
                $best = $campaign;
                break;
            }
        }
        // Um preço cadastrado menor que o da promoção não tem hora para acabar.
        return $best && Db::value(
            'SELECT 1 FROM shop_variants WHERE product_id=:p AND active=1 AND ROUND(GREATEST(price, COALESCE(compare_at,0))*(100-:percent)/100,2)<price LIMIT 1',
            ['p' => $productId, 'percent' => $best->percent]
        ) ? $best->ends_at : null;
    }

    /** @return 'off'|'waiting'|'running'|'ended' */
    public static function state(object $campaign): string
    {
        $now = date('Y-m-d H:i:s');
        return match (true) {
            !$campaign->active => 'off',
            $campaign->starts_at !== null && $campaign->starts_at > $now => 'waiting',
            $campaign->ends_at !== null && $campaign->ends_at <= $now => 'ended',
            default => 'running',
        };
    }
}
