<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** "Avise-me quando chegar": um e-mail quando a variação volta a ter estoque. */
final class StockAlerts
{
    public static function add(int $variantId, string $email): void
    {
        $variant = Db::one("SELECT v.stock-v.reserved available FROM shop_variants v JOIN shop_products p ON p.id=v.product_id AND p.status='active' WHERE v.id=:v AND v.active=1", ['v' => $variantId]);
        if (!$variant) {
            throw new ShopException('Escolha uma opção do produto.');
        }
        if ($variant->available > 0) {
            throw new ShopException('Esta opção já voltou. Atualize a página para comprar.');
        }
        Db::run('INSERT INTO shop_stock_alerts (variant_id, email) VALUES (:v, :e) ON DUPLICATE KEY UPDATE notified_at=NULL', ['v' => $variantId, 'e' => $email]);
    }

    public static function notify(int $limit = 100): int
    {
        $sent = 0;
        $alerts = Db::all(
            "SELECT a.id, a.email, v.sku, v.options_json, p.name, p.slug FROM shop_stock_alerts a JOIN shop_variants v ON v.id=a.variant_id AND v.active=1 AND v.stock>v.reserved
             JOIN shop_products p ON p.id=v.product_id AND p.status='active' WHERE a.notified_at IS NULL ORDER BY a.id LIMIT " . $limit
        );
        foreach ($alerts as $alert) {
            if (!Db::run('UPDATE shop_stock_alerts SET notified_at=NOW() WHERE id=:id AND notified_at IS NULL', ['id' => $alert->id])->rowCount()) {
                continue;
            }
            $sent += (int)StoreMailer::send($alert->email, '', "{$alert->name} voltou", [
                'title' => 'Chegou de novo', 'text' => 'Você pediu para avisarmos quando este produto voltasse. Não reservamos a peça: ela fica com quem comprar primeiro.',
                'button' => 'Ver produto', 'link' => url("/produto/{$alert->slug}?sku=" . rawurlencode($alert->sku)),
                'items' => [(object)['name' => $alert->name, 'detail' => Catalog::optionsLabel($alert->options_json)]],
            ]);
        }
        Db::run('DELETE FROM shop_stock_alerts WHERE notified_at<DATE_SUB(NOW(), INTERVAL 90 DAY)');
        return $sent;
    }
}
